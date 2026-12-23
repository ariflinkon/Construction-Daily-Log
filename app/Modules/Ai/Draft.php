<?php

namespace App\Modules\Ai;

use App\Models\DailyLog;
use App\Models\LogItem;
use App\Models\Photo;
use App\Modules\Logs\Sections;

/**
 * Turns the AI's answer into rows of the log, and keeps the promises of the product: nothing is invented,
 * every row names its source, and what is doubtful is marked. These rules do not depend on the provider.
 */
final class Draft
{
    /** Below this a person has to look. */
    private const SURE = 0.7;

    /** Nobody but an engineer may say these about a building. */
    private const CLAIMS = '/নিরাপদ|ঝুঁকিমুক্ত|মজবুত|মানসম্মত|কোড অনুযায়ী|বিএনবিসি|\bsafe\b|\bsafely\b|\bsound\b|\bcompli(?:es|ant|ance)\b|\bBNBC\b|\bACI\b|per code|up to code/iu';

    /**
     * @param  array<string, mixed>  $answer
     * @param  bool  $add  the answer is about something said later, so what is there stays
     */
    public function apply(DailyLog $log, Material $material, array $answer, bool $add = false): void
    {
        $words = $material->words();
        $rows = [];
        foreach (Sections::names() as $section) {
            foreach (array_slice($answer[$section] ?? [], 0, Sections::MAX_ROWS) as $raw) {
                $row = $this->row($section, $raw, $material, $words);
                if ($row !== null) {
                    $rows[$section][] = $row;
                }
            }
        }
        // Rows a person wrote or changed stay. Yesterday's copied rows give way where today's words say something.
        if (! $add) {
            $log->items()->where('edited', false)->where('source_type', '!=', 'user')->delete();
        }
        $log->items()->where('edited', false)->where('source_type', 'user')->whereIn('section', array_keys($rows))->delete();
        foreach ($rows as $section => $list) {
            $place = (int) $log->items()->where('section', $section)->max('position');
            foreach ($list as $row) {
                LogItem::query()->create(['daily_log_id' => $log->id, 'section' => $section, 'position' => ++$place] + $row);
            }
        }
        $this->facts($log, $answer, $words, $add);
        foreach ($answer['photos'] ?? [] as $photo) {
            $id = $material->photos[$photo['ref']]['id'] ?? null;
            if ($id !== null && $photo['related_section'] !== Schemas::UNKNOWN) {
                Photo::query()->whereKey($id)->update(['related_section' => $photo['related_section']]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private function row(string $section, array $raw, Material $material, string $words): ?array
    {
        foreach (Sections::FIELDS[$section] as $name => [$type]) {
            if ($type === 'enum' && ($raw[$name] ?? null) === Schemas::UNKNOWN) {
                $raw[$name] = null;
            }
        }
        if (is_string($raw['unit'] ?? null)) {
            $raw['unit'] = Vocabulary::unit($raw['unit']);
        }
        $data = Sections::salvage($section, $raw);
        if ($data === null) {
            return null;
        }
        $source = $material->source((string) ($raw['source'] ?? ''));
        $confidence = max(0, min(1, (float) ($raw['confidence'] ?? 0)));
        $check = $source === null || $confidence < self::SURE || ($raw['needs_check'] ?? false) || ($data['type'] ?? null) === 'incident';
        foreach (Sections::FIELDS[$section] as $name => [$type]) {
            if (! in_array($type, ['int', 'number'], true) || $data[$name] === null) {
                continue;
            }
            if (($source['type'] ?? null) === 'photo') {
                // Nobody counts bags or people from a picture.
                $data[$name] = null;
            } elseif (! Numbers::mentioned($data[$name], $words)) {
                $check = true;
            }
        }
        $text = implode(' ', array_filter($data, 'is_string'));
        if (preg_match(self::CLAIMS, $text) && ! $this->said($text, $words)) {
            return null;
        }
        $check = $check || preg_match(self::CLAIMS, $text);
        $spoken = trim((string) ($raw['spoken'] ?? ''));
        // The words must really be in the source. A paraphrase is not a quote.
        $quoted = $spoken !== '' && str_contains(self::plain($words), self::plain($spoken));
        [$start, $end] = [$raw['start_ms'] ?? null, $raw['end_ms'] ?? null];
        $timed = ($source['type'] ?? null) === 'voice' && is_int($start) && is_int($end) && $start >= 0 && $end >= $start
            && $start <= (array_column($material->voices, 'milliseconds', 'id')[$source['id']] ?? 0);

        return [
            'data' => $data, 'source_type' => $source['type'] ?? 'note', 'source_id' => $source['id'] ?? null, 'start_ms' => $timed ? $start : null, 'end_ms' => $timed ? $end : null,
            'spoken' => $quoted ? mb_substr($spoken, 0, 500) : null, 'confidence' => round($confidence, 2), 'needs_check' => (bool) $check, 'edited' => false,
        ];
    }

    /** @param array<string, mixed> $answer */
    private function facts(DailyLog $log, array $answer, string $words, bool $add): void
    {
        $summary = trim((string) ($answer['summary'] ?? ''));
        $field = "summary_{$log->language}";
        // Each sentence that claims what nobody said is left out.
        $summary = implode(' ', array_filter(preg_split('/(?<=[।.!?])\s+/u', $summary) ?: [], fn (string $sentence): bool => ! preg_match(self::CLAIMS, $sentence) || $this->said($sentence, $words)));
        if ($add && $summary !== '' && $log->$field !== null) {
            $log->$field = mb_substr(str_contains($log->$field, $summary) ? $log->$field : "{$log->$field} $summary", 0, 3000);
        } elseif ($summary !== '' && ($log->$field === null || $log->process_count > 1)) {
            $log->$field = mb_substr($summary, 0, 3000);
        }
        $weather = $answer['weather'] ?? [];
        if ($log->weather === null && in_array($weather['condition'] ?? null, DailyLog::WEATHER, true)) {
            $log->fill(['weather' => $weather['condition'], 'weather_note' => ($weather['note'] ?? null) === null ? null : mb_substr($weather['note'], 0, 300)]);
        }
        $lost = $weather['hours_lost'] ?? null;
        if ($log->hours_lost === null && $lost !== null && $lost >= 0 && $lost <= 24 && Numbers::mentioned($lost, $words)) {
            $log->hours_lost = $lost;
        }
        $questions = array_filter(array_map(fn ($question): string => mb_substr(trim((string) $question), 0, 300), $answer['open_questions'] ?? []));
        $log->open_questions = array_slice(array_values(array_unique([...$add ? $log->open_questions ?? [] : [], ...$questions])), 0, 5);
        if (($answer['log_type'] ?? 'normal') === 'no_work' && $log->items()->where('section', 'work_done')->doesntExist()) {
            $reason = $answer['no_work_reason'] ?? Schemas::UNKNOWN;
            $log->fill(['log_type' => 'no_work', 'no_work_reason' => in_array($reason, DailyLog::NO_WORK_REASONS, true) ? $reason : 'other']);
        }
    }

    /**
     * Segments in order, inside the sound, without empty ones.
     *
     * @param  list<array<string, mixed>>  $segments
     * @return list<array{start_ms: int, end_ms: int, text: string}>
     */
    public static function segments(array $segments, int $milliseconds): array
    {
        $clean = [];
        foreach ($segments as $segment) {
            $text = trim((string) $segment['text']);
            if ($text !== '') {
                $start = max(0, min((int) $segment['start_ms'], $milliseconds));
                $clean[] = ['start_ms' => $start, 'end_ms' => max($start, min((int) $segment['end_ms'], $milliseconds)), 'text' => mb_substr($text, 0, 2000)];
            }
        }
        usort($clean, fn (array $a, array $b): int => $a['start_ms'] <=> $b['start_ms']);

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $seen
     * @return array<string, mixed>
     */
    public static function caption(array $seen): array
    {
        $confidence = max(0, min(1, (float) $seen['confidence']));
        $claim = preg_match(self::CLAIMS, $seen['caption_bn'].' '.$seen['caption_en']) === 1;
        $text = fn (string $caption): ?string => $claim || trim($caption) === '' ? null : mb_substr(trim($caption), 0, 500);

        return ['caption_bn' => $text($seen['caption_bn']), 'caption_en' => $text($seen['caption_en']), 'category' => $seen['category'], 'confidence' => round($confidence, 2), 'needs_check' => $claim || $confidence < self::SURE];
    }

    /** Did somebody on the site say the claim themselves? Then it is their sentence, and it is marked. */
    private function said(string $text, string $words): bool
    {
        preg_match_all(self::CLAIMS, $text, $claims);

        return array_filter($claims[0], fn (string $claim): bool => ! str_contains(mb_strtolower($words), mb_strtolower($claim))) === [];
    }

    private static function plain(string $text): string
    {
        return (string) preg_replace('/[\s\p{P}]+/u', '', mb_strtolower($text));
    }
}
