<?php

namespace App\Modules\Reports;

use App\Models\DailyLog;
use App\Modules\Companies\Tenant;
use App\Support\Resources;

/** The day in one message. Only facts of the log, nothing written by AI at this moment. */
final class WhatsApp
{
    private const MOST_WORK = 5;

    public function __construct(private Tenant $tenant, private ReportContent $content, private Translations $translations) {}

    public function text(DailyLog $log, string $language, ?string $link): string
    {
        $company = $this->tenant->company();
        $words = new Words($language, $company->profile->report_digits ?? 'bn');
        [$content] = $this->translations->apply($log, $this->content->ofLog($log->loadMissing(Resources::LOG)), $language);
        $day = $content['log'];
        $items = $content['items'];
        $project = $language === 'en' ? $content['project']['name_en'] ?? $content['project']['name_bn'] : $content['project']['name_bn'];
        $lines = [
            '*'.$words->say('title').'*'.($log->status === 'approved' ? '' : ' ('.$words->say('draft').')'),
            $words->say('project').": $project",
            $words->say('date').': '.$words->date($day['date']).($day['shift'] === 'full_day' ? '' : ' ('.$words->say("shifts.{$day['shift']}").')'),
        ];
        if ($day['weather'] !== null) {
            $lines[] = $words->say('weather').': '.$words->say("weathers.{$day['weather']}").($day['hours_lost'] > 0 ? ' ('.$words->say('hours_lost_short', ['hours' => $words->amount($day['hours_lost'])]).')' : '');
        }
        if ($day['log_type'] === 'no_work') {
            $lines[] = $words->say('no_work').': '.$words->say("no_work_reasons.{$day['no_work_reason']}");
        }
        $people = array_sum(array_column($items['manpower'], 'count'));
        if ($people > 0) {
            $lines[] = $words->say('people_total').': '.$words->amount($people);
        }
        if ($items['work_done'] !== []) {
            array_push($lines, '', '*'.$words->say('sections.work_done').'*');
            foreach (array_slice($items['work_done'], 0, self::MOST_WORK) as $row) {
                $lines[] = '• '.implode(', ', array_filter([$row['activity'], $row['location'], $row['quantity'] === null ? null : $words->amount($row['quantity']).' '.$words->unit($row['unit'])]));
            }
            if (count($items['work_done']) > self::MOST_WORK) {
                $lines[] = $words->say('and_more', ['count' => count($items['work_done']) - self::MOST_WORK]);
            }
        }
        $open = count(array_filter($items['issues'], fn (array $row): bool => ! $row['resolved']));
        array_push($lines, '', $words->say('issues_count').': '.$words->num($open));
        if ($link !== null) {
            array_push($lines, '', $words->say('full_report').":\n$link");
        }

        return implode("\n", $lines);
    }
}
