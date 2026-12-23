<?php

namespace App\Modules\Ai;

use App\Models\DailyLog;
use App\Models\Photo;
use App\Models\VoiceNote;

/**
 * Everything a log was told: spoken, typed and seen. Sources get short names (V1, P2, N) for the AI,
 * and only these names are accepted back.
 */
final readonly class Material
{
    /**
     * @param  array<string, array{id: string, segments: list<array{start_ms: int, end_ms: int, text: string}>, text: string, milliseconds: int}>  $voices
     * @param  array<string, array{id: string, caption: string|null, category: string|null}>  $photos
     * @param  list<string>  $terms
     */
    public function __construct(public string $language, public string $date, public array $voices, public ?string $note, public array $photos, public array $terms) {}

    /** @param bool $noteOnly leaves out everything but the typed note, for a provider that may keep what it reads */
    public static function of(DailyLog $log, bool $noteOnly = false): self
    {
        $voices = $photos = [];
        $typed = blank($log->capture_notes) ? null : trim($log->capture_notes);
        if ($noteOnly) {
            return new self($log->language, $log->log_date->toDateString(), [], $typed, [], []);
        }
        foreach ($log->voiceNotes()->get()->values() as $n => $note) {
            /** @var VoiceNote $note */
            if (filled($note->transcript)) {
                $voices['V'.($n + 1)] = ['id' => $note->id, 'segments' => $note->transcript_edited ? [] : $note->segments ?? [], 'text' => $note->transcript, 'milliseconds' => $note->duration_ms];
            }
        }
        foreach ($log->photos()->get()->values() as $n => $photo) {
            /** @var Photo $photo */
            $photos['P'.($n + 1)] = ['id' => $photo->id, 'caption' => ($log->language === 'bn' ? $photo->caption_bn : $photo->caption_en) ?? $photo->caption_bn ?? $photo->caption_en, 'category' => $photo->category];
        }

        return new self($log->language, $log->log_date->toDateString(), $voices, $typed, $photos, $log->project->glossary_terms ?? []);
    }

    /** Every source with a print of its words, so a later round knows what is new. @return array<string, string> */
    public function prints(): array
    {
        $print = fn (string $words): string => substr(hash('sha256', $words), 0, 16);

        return [...array_column(array_map(fn (array $voice): array => [$voice['id'], $print($voice['text'])], $this->voices), 1, 0), ...array_column(array_map(fn (array $photo): array => [$photo['id'], $print((string) $photo['caption'])], $this->photos), 1, 0), ...$this->note === null ? [] : ['note' => $print($this->note)]];
    }

    /**
     * Only what came after the last draft. Null when the draft has to be made from everything again: nothing was read before,
     * something that was read has changed, or nothing is new.
     *
     * @param  array<string, string>  $read  the prints of what earlier drafts were made from
     */
    public function newSince(array $read): ?self
    {
        $now = $this->prints();
        $fresh = array_diff_key($now, $read);
        if ($read === [] || $fresh === [] || array_diff_assoc(array_intersect_key($read, $now), $now) !== [] || array_diff_key($read, $now) !== []) {
            return null;
        }

        return new self($this->language, $this->date, array_filter($this->voices, fn (array $voice): bool => isset($fresh[$voice['id']])), isset($fresh['note']) ? $this->note : null, array_filter($this->photos, fn (array $photo): bool => isset($fresh[$photo['id']])), $this->terms);
    }

    public function empty(): bool
    {
        return $this->voices === [] && $this->note === null && array_filter(array_column($this->photos, 'caption')) === [];
    }

    /** The same material always has the same digest, so the same work is not paid for twice. */
    public function digest(): string
    {
        return hash('sha256', json_encode($this, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** As the AI reads it: JSON, so nothing inside can pass for the frame around it. */
    public function toPrompt(): string
    {
        return json_encode([
            'write_in' => $this->language === 'bn' ? 'Bangla' : 'English', 'date' => $this->date, 'site_words' => $this->terms,
            'voice_notes' => array_map(fn (string $ref, array $voice): array => ['source' => $ref, ...($voice['segments'] === [] ? ['text' => $voice['text']] : ['segments' => $voice['segments']])], array_keys($this->voices), $this->voices),
            'typed_note' => $this->note === null ? null : ['source' => 'N', 'text' => $this->note],
            'photos' => array_map(fn (string $ref, array $photo): array => ['source' => $ref, 'seen' => $photo['caption'], 'category' => $photo['category']], array_keys($this->photos), $this->photos),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /** @return array{type: string, id: string|null}|null */
    public function source(string $ref): ?array
    {
        return match (true) {
            isset($this->voices[$ref]) => ['type' => 'voice', 'id' => $this->voices[$ref]['id']],
            isset($this->photos[$ref]) => ['type' => 'photo', 'id' => $this->photos[$ref]['id']],
            $ref === 'N' && $this->note !== null => ['type' => 'note', 'id' => null],
            default => null,
        };
    }

    /** All the words, to look up a number in. */
    public function words(): string
    {
        return implode("\n", [...array_column($this->voices, 'text'), $this->note ?? '', ...array_filter(array_column($this->photos, 'caption'))]);
    }
}
