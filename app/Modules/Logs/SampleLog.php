<?php

namespace App\Modules\Logs;

/** A finished log to look at. It is an example, says so on the page, and is never saved or counted. */
final class SampleLog
{
    /** @return array<string, mixed> the same shape as App\Support\Resources::log() */
    public static function data(): array
    {
        $time = now('Asia/Dhaka')->subDay()->setTime(18, 10)->utc()->toIso8601ZuluString();
        $words = [
            [0, 6200, 'আজকে তৃতীয় তলার কলাম ঢালাই হয়েছে, বারোটা কলাম।'], [6200, 10800, 'রাজমিস্ত্রি নয়জন, রডমিস্ত্রি চারজন, হেলপার চৌদ্দজন ছিল।'],
            [10800, 15900, 'সিমেন্ট এসেছে একশ বিশ ব্যাগ, খরচ হয়েছে পঁচাশি ব্যাগ।'], [15900, 21000, 'মিক্সার মেশিন এক ঘণ্টা নষ্ট ছিল।'], [21000, 25000, 'কালকে বিমের শাটারিং ধরব।'],
        ];
        $n = 0;
        $row = function (string $section, array $data, ?int $segment, bool $check = false) use (&$n, $words): array {
            $n++;

            return [
                'id' => "sample-$n", 'section' => $section, 'position' => $n, 'data' => Sections::clean($section, $data), 'source' => ['type' => $segment === null ? 'user' : 'voice', 'id' => $segment === null ? null : 'sample-voice', 'start_ms' => $words[$segment][0] ?? null, 'end_ms' => $words[$segment][1] ?? null],
                'spoken' => $words[$segment][2] ?? null, 'confidence' => $segment === null ? null : 0.93, 'needs_check' => $check, 'lock_version' => 1,
            ];
        };

        return [
            'id' => 'sample', 'project' => ['id' => 'sample', 'code' => 'DEMO', 'name_bn' => 'উদাহরণ: ছয়তলা আবাসিক ভবন', 'name_en' => 'Example: six-storey residential building'], 'number' => 1, 'date' => now('Asia/Dhaka')->subDay()->toDateString(),
            'shift' => 'full_day', 'log_type' => 'normal', 'no_work_reason' => null, 'status' => 'review', 'revision' => 1, 'language' => 'bn',
            'summary_bn' => 'তৃতীয় তলার ১২টি কলাম ঢালাই হয়েছে। মিক্সার মেশিন এক ঘণ্টা নষ্ট ছিল।', 'summary_en' => null, 'problem' => null, 'lock_version' => 1, 'author' => ['id' => 'sample', 'name' => 'উদাহরণ'], 'approved_at' => null, 'updated_at' => $time,
            'weather' => 'sunny', 'weather_note' => null, 'hours_lost' => 1, 'capture_notes' => null, 'return_note' => null, 'process_count' => 1, 'open_questions' => ['মিক্সার মেশিন কে ঠিক করেছে?'], 'carried_from' => null,
            'submitted_by' => null, 'submitted_at' => null, 'approved_by' => null,
            'items' => [
                'work_done' => [$row('work_done', ['activity' => 'কলাম ঢালাই', 'location' => 'তৃতীয় তলা', 'quantity' => 12, 'unit' => 'pcs', 'status' => 'done'], 0)],
                'manpower' => [$row('manpower', ['trade' => 'রাজমিস্ত্রি', 'count' => 9], 1), $row('manpower', ['trade' => 'রডমিস্ত্রি', 'count' => 4], 1), $row('manpower', ['trade' => 'হেলপার', 'count' => 14], 1)],
                'equipment' => [$row('equipment', ['name' => 'মিক্সার মেশিন', 'count' => 1, 'condition' => 'working'], 3)],
                'materials' => [$row('materials', ['name' => 'সিমেন্ট', 'received' => 120, 'used' => 85, 'unit' => 'bag'], 2, true)],
                'issues' => [$row('issues', ['type' => 'delay', 'description' => 'মিক্সার মেশিন নষ্ট ছিল', 'impact' => 'এক ঘণ্টা দেরি'], 3)],
                'safety' => [], 'visitors' => [], 'next_day' => [$row('next_day', ['plan' => 'বিমের শাটারিং শুরু'], 4)],
            ],
            'photos' => [],
            'voice_notes' => [[
                'id' => 'sample-voice', 'log_id' => 'sample', 'position' => 1, 'duration_ms' => 25000, 'bytes' => 0, 'has_audio' => false, 'language' => 'bn', 'transcript' => implode(' ', array_column($words, 2)),
                'segments' => array_map(fn (array $w): array => ['start_ms' => $w[0], 'end_ms' => $w[1], 'text' => $w[2]], $words), 'transcript_edited' => false, 'recorded_at' => $time, 'lock_version' => 1,
            ]],
            'progress' => null,
        ];
    }
}
