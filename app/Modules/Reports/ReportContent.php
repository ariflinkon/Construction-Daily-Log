<?php

namespace App\Modules\Reports;

use App\Models\Company;
use App\Models\CompanyProfile;
use App\Models\DailyLog;
use App\Models\LogItem;
use App\Models\Photo;
use App\Models\Project;
use App\Models\Signatory;
use App\Modules\Billing\Access;
use App\Modules\Logs\Sections;
use App\Support\Resources;

/** What a report says, frozen as data. An approved revision keeps its own copy, so it can never change later. */
final class ReportContent
{
    public function __construct(private Access $access) {}

    /** @return array<string, mixed> */
    public function ofLog(DailyLog $log): array
    {
        return [
            'log' => [
                'id' => $log->id, 'number' => $log->number, 'date' => $log->log_date->toDateString(), 'shift' => $log->shift, 'log_type' => $log->log_type, 'no_work_reason' => $log->no_work_reason, 'language' => $log->language,
                'summary_bn' => $log->summary_bn, 'summary_en' => $log->summary_en, 'weather' => $log->weather, 'weather_note' => $log->weather_note, 'hours_lost' => $log->hours_lost,
                'prepared_by' => ($log->submitter ?? $log->author)?->name, 'approved_by' => $log->approver?->name, 'approved_at' => Resources::time($log->approved_at),
            ],
            'project' => $this->project($log->project),
            'items' => array_map(fn (string $section): array => $log->items->where('section', $section)->map(fn (LogItem $item): array => Sections::clean($section, $item->data))->values()->all(), array_combine(Sections::names(), Sections::names())),
            'photos' => $log->photos->where('include_in_report', true)->map(fn (Photo $photo): array => [
                'id' => $photo->id, 'path' => $photo->path, 'width' => (int) $photo->width, 'height' => (int) $photo->height, 'caption_bn' => $photo->caption_bn, 'caption_en' => $photo->caption_en, 'taken_at' => Resources::time($photo->taken_at),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function project(Project $project): array
    {
        return ['id' => $project->id, ...$project->only(['code', 'name_bn', 'name_en', 'client', 'consultant', 'location'])];
    }

    /** The letterhead. @return array<string, mixed> */
    public function brand(Company $company): array
    {
        $profile = CompanyProfile::query()->find($company->id) ?? new CompanyProfile;
        $signatories = Signatory::query()->get()->keyBy('slot');

        return [
            'name' => $company->name, ...$profile->only(['name_bn', 'name_en', 'address_bn', 'address_en', 'phone', 'email', 'color', 'report_digits', 'photo_date_stamp', 'footer', 'logo_path', 'seal_path']),
            'mark' => ! $this->access->flag($company, 'hide_geckox_mark'),
            'signatories' => array_map(fn (string $slot): array => ['slot' => $slot, 'name' => $signatories[$slot]->name ?? null, 'title' => $signatories[$slot]->title ?? null, 'signature_path' => $signatories[$slot]->signature_path ?? null], Signatory::SLOTS),
        ];
    }
}
