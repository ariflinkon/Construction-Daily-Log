<?php

namespace App\Modules\Ai\Drivers;

use App\Modules\Ai\AiFailure;
use App\Modules\Ai\Answer;
use App\Modules\Ai\Contracts\LogExtractor;
use App\Modules\Ai\Contracts\PaperReader;
use App\Modules\Ai\Contracts\PhotoReader;
use App\Modules\Ai\Contracts\ReportTranslator;
use App\Modules\Ai\Contracts\SpeechToText;
use App\Modules\Ai\Material;
use App\Modules\Ai\Schemas;
use App\Modules\Ai\Step;
use App\Modules\Logs\Sections;

/**
 * Answers without a provider, the same way every time. The automated tests use it, and a developer can try the app with it.
 * It never runs in production (Engine refuses it).
 */
final class Fake implements LogExtractor, PaperReader, PhotoReader, ReportTranslator, SpeechToText
{
    /**
     * Tests put failures or whole answers here, per step. They are used up one by one.
     *
     * @var array<string, list<AiFailure|array<string, mixed>>>
     */
    public static array $next = [];

    /** @var list<array{step: string, input: mixed}> */
    public static array $calls = [];

    public const SPEECH = [
        [0, 6000, 'আজকে দ্বিতীয় তলার ছাদ ঢালাই হয়েছে, সাড়ে তিনশ ঘনফুট।'],
        [6000, 11000, 'রাজমিস্ত্রি আটজন আর হেলপার বারোজন ছিল।'],
        [11000, 17000, 'সিমেন্ট এসেছে পঞ্চাশ ব্যাগ, না না, ত্রিশ ব্যাগ।'],
        [17000, 22000, 'দুপুরে বৃষ্টিতে দুই ঘণ্টা কাজ বন্ধ ছিল।'],
        [22000, 26000, 'কালকে কলামের শাটারিং শুরু হবে।'],
    ];

    public function transcribe(Step $step, string $bytes, string $mime, int $milliseconds, array $hints): Answer
    {
        return $this->answer('transcribe', $hints, fn (): array => ['language' => 'bn', 'segments' => array_map(
            fn (array $s): array => ['start_ms' => min($s[0], max(0, $milliseconds - 1)), 'end_ms' => min($s[1], $milliseconds), 'text' => $s[2]], self::SPEECH,
        )], new Answer([], (int) ($milliseconds / 1000 * 32) + 700, 220, $milliseconds / 1000));
    }

    public function read(Step $step, array $photos, array $hints): Answer
    {
        return $this->answer('photos', array_keys($photos), fn (): array => ['photos' => array_map(fn (string $ref): array => [
            'ref' => $ref, 'category' => 'progress', 'caption_bn' => 'ছাদের রডের কাজ দেখা যাচ্ছে', 'caption_en' => 'Rebar work on the slab', 'confidence' => 0.88,
        ], array_keys($photos))], new Answer([], 1200 * count($photos), 60 * count($photos)));
    }

    public function paper(Step $step, string $jpeg): Answer
    {
        return $this->answer('paper', strlen($jpeg), fn (): array => ['supplier' => 'মেসার্স রহমান ট্রেডার্স', 'number' => 'CH-1042', 'date' => '2026-12-20', 'truck' => null, 'total' => 26000, 'confidence' => 0.9, 'items' => [
            ['name' => 'সিমেন্ট', 'qty' => 50, 'unit' => 'ব্যাগ', 'rate' => 520, 'amount' => 26000],
        ]], new Answer([], 1500, 200));
    }

    public function extract(Step $step, Material $material, ?string $wrong): Answer
    {
        return $this->answer('extract', ['material' => $material, 'wrong' => $wrong], fn (): array => $this->log($material), new Answer([], 3000, 900));
    }

    public function translate(Step $step, array $texts, string $to, array $hints): Answer
    {
        return $this->answer('translate', $texts, fn (): array => ['texts' => array_map(
            fn (string $id, string $text): array => ['id' => $id, 'text' => $to === 'en' ? 'English: '.strtr($text, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9))) : 'বাংলা: '.$text], array_keys($texts), $texts,
        )], new Answer([], 800, 500));
    }

    /** @return array<string, mixed> */
    private function log(Material $material): array
    {
        $bangla = $material->language === 'bn';
        $text = fn (string $bn, string $en): string => $bangla ? $bn : $en;
        $log = [
            'log_type' => 'normal', 'no_work_reason' => Schemas::UNKNOWN, 'summary' => null, 'weather' => ['condition' => Schemas::UNKNOWN, 'note' => null, 'hours_lost' => null],
            ...array_fill_keys(Sections::names(), []), 'photos' => array_map(fn (string $ref): array => ['ref' => $ref, 'related_section' => 'work_done'], array_keys($material->photos)), 'open_questions' => [],
        ];
        $row = fn (array $data, string $source, ?int $segment, string $spoken, float $confidence = 0.92): array => $data + [
            'source' => $source, 'start_ms' => $segment === null ? null : self::SPEECH[$segment][0], 'end_ms' => $segment === null ? null : self::SPEECH[$segment][1], 'spoken' => $spoken, 'confidence' => $confidence, 'needs_check' => false,
        ];
        $voice = array_key_first($material->voices);
        if ($voice !== null) {
            $log['summary'] = $text('দ্বিতীয় তলার ছাদ ঢালাই হয়েছে। দুপুরে বৃষ্টিতে দুই ঘণ্টা কাজ বন্ধ ছিল।', 'The second floor slab was cast. Rain stopped work for two hours at noon.');
            $log['weather'] = ['condition' => 'rain', 'note' => $text('দুপুরে বৃষ্টি', 'Rain at noon'), 'hours_lost' => 2];
            $log['work_done'][] = $row(['activity' => $text('ছাদ ঢালাই', 'Slab casting'), 'location' => $text('দ্বিতীয় তলা', 'Second floor'), 'quantity' => 350, 'unit' => 'cft', 'progress_percent' => null, 'status' => 'done'], $voice, 0, 'সাড়ে তিনশ ঘনফুট');
            $log['manpower'][] = $row(['trade' => $text('রাজমিস্ত্রি', 'Mason'), 'count' => 8, 'hours' => null, 'contractor' => null], $voice, 1, 'রাজমিস্ত্রি আটজন');
            $log['manpower'][] = $row(['trade' => $text('হেলপার', 'Helper'), 'count' => 12, 'hours' => null, 'contractor' => null], $voice, 1, 'হেলপার বারোজন');
            $log['materials'][] = $row(['name' => $text('সিমেন্ট', 'Cement'), 'received' => 30, 'used' => null, 'unit' => 'bag', 'supplier' => null, 'note' => null], $voice, 2, 'না না, ত্রিশ ব্যাগ', 0.61);
            $log['issues'][] = $row(['type' => 'delay', 'description' => $text('বৃষ্টিতে কাজ বন্ধ ছিল', 'Rain stopped the work'), 'impact' => $text('দুই ঘণ্টা দেরি', 'Two hours lost'), 'action' => null, 'owner' => null], $voice, 3, 'বৃষ্টিতে দুই ঘণ্টা কাজ বন্ধ ছিল');
            $log['next_day'][] = $row(['plan' => $text('কলামের শাটারিং শুরু', 'Start column formwork'), 'needs' => null], $voice, 4, 'কালকে কলামের শাটারিং শুরু হবে');
            $log['open_questions'][] = $text('সিমেন্ট কত ব্যাগ খরচ হয়েছে?', 'How many bags of cement were used?');
        } elseif ($material->note !== null) {
            $log['summary'] = $material->note;
            $log['work_done'][] = $row(['activity' => mb_substr($material->note, 0, 300), 'location' => null, 'quantity' => null, 'unit' => null, 'progress_percent' => null, 'status' => 'in_progress'], 'N', null, mb_substr($material->note, 0, 400), 0.8);
        } elseif ($material->photos !== []) {
            $log['summary'] = $text('ছবিতে রডের কাজ দেখা যাচ্ছে।', 'The photos show rebar work.');
            $log['work_done'][] = $row(['activity' => $text('রডের কাজ', 'Rebar work'), 'location' => null, 'quantity' => null, 'unit' => null, 'progress_percent' => null, 'status' => 'in_progress'], (string) array_key_first($material->photos), null, '', 0.6);
        }

        return $log;
    }

    private function answer(string $step, mixed $input, callable $data, Answer $usage): Answer
    {
        self::$calls[] = ['step' => $step, 'input' => $input];
        $next = isset(self::$next[$step]) ? array_shift(self::$next[$step]) : null;
        if ($next instanceof AiFailure) {
            throw $next;
        }

        return new Answer($next ?? $data(), $usage->inputTokens, $usage->outputTokens, $usage->audioSeconds);
    }
}
