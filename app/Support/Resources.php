<?php

namespace App\Support;

use App\Models\AppDevice;
use App\Models\Company;
use App\Models\CompanyProfile;
use App\Models\DailyLog;
use App\Models\Export;
use App\Models\Invitation;
use App\Models\LogItem;
use App\Models\Notification;
use App\Models\Photo;
use App\Models\Project;
use App\Models\Report;
use App\Models\ShareLink;
use App\Models\Signatory;
use App\Models\Upload;
use App\Models\User;
use App\Models\VoiceNote;
use App\Modules\Ai\Allowance;
use App\Modules\Ai\Progress;
use App\Modules\Logs\Sections;
use App\Modules\Records\Kinds;
use App\Modules\Records\Records;
use Carbon\CarbonInterface;

/** Every record as the outside sees it. Pages, the API and the sync feed all use these, so they always agree. */
final class Resources
{
    /** What a full log needs loaded. */
    public const LOG = ['project', 'author:id,name', 'submitter:id,name', 'approver:id,name', 'items', 'photos', 'voiceNotes', 'aiRuns'];

    public const LOG_LINE = ['project', 'author:id,name'];

    public static function time(?CarbonInterface $time): ?string
    {
        return $time?->utc()->toIso8601ZuluString();
    }

    /** @return array<string, mixed> */
    public static function user(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'locale' => $user->locale, 'digits' => $user->digits, 'ai_consent' => app(Allowance::class)->agreed($user), 'delete_requested_at' => self::time($user->delete_requested_at)];
    }

    /** @return array<string, mixed> */
    public static function member(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->pivot->role, 'can_approve' => in_array($user->pivot->role, ['engineer', 'accountant'], true) ? (bool) $user->pivot->can_approve : in_array($user->pivot->role, ['owner', 'manager'], true),
            'can_money' => in_array($user->pivot->role, ['owner', 'accountant'], true) || (bool) $user->pivot->can_money];
    }

    /** @return array<string, mixed> */
    public static function invitation(Invitation $invitation): array
    {
        return ['id' => $invitation->id, 'email' => $invitation->email, 'role' => $invitation->role, 'expires_at' => self::time($invitation->expires_at)];
    }

    /** @return array<string, mixed> */
    public static function company(Company $company, CompanyProfile $profile): array
    {
        $signatories = Signatory::query()->get()->keyBy('slot');

        return [
            'id' => $company->id, 'name' => $company->name,
            ...$profile->only(['name_bn', 'name_en', 'address_bn', 'address_en', 'phone', 'email', 'color', 'report_language', 'report_digits', 'photo_date_stamp', 'footer', 'lock_version']),
            'has_logo' => $profile->logo_path !== null, 'has_seal' => $profile->seal_path !== null,
            'signatories' => array_map(fn (string $slot): array => [
                'slot' => $slot, 'name' => $signatories[$slot]->name ?? null, 'title' => $signatories[$slot]->title ?? null, 'has_signature' => ($signatories[$slot]->signature_path ?? null) !== null,
            ], Signatory::SLOTS),
            'support_until' => $company->support_until?->isFuture() ? self::time($company->support_until) : null,
            'delete_requested_at' => self::time($company->delete_requested_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function device(AppDevice $device): array
    {
        return ['id' => $device->id, 'name' => $device->name, 'platform' => $device->platform, 'app_version' => $device->app_version, 'user' => $device->user->only(['id', 'name']), 'last_seen_at' => self::time($device->last_seen_at)];
    }

    /** @return array<string, mixed> */
    public static function project(Project $project): array
    {
        return [
            'id' => $project->id, ...$project->only(['code', 'name_bn', 'name_en', 'client', 'consultant', 'location']),
            'starts_on' => $project->starts_on?->toDateString(), 'ends_on' => $project->ends_on?->toDateString(), 'status' => $project->status,
            'latitude' => $project->latitude === null ? null : (float) $project->latitude, 'longitude' => $project->longitude === null ? null : (float) $project->longitude,
            'glossary_terms' => $project->glossary_terms ?? [], 'member_ids' => $project->relationLoaded('members') ? $project->members->pluck('id')->all() : [],
            'lock_version' => $project->lock_version, 'updated_at' => self::time($project->updated_at),
        ];
    }

    /** A log in a list. @return array<string, mixed> */
    public static function logLine(DailyLog $log): array
    {
        return [
            'id' => $log->id, 'project' => $log->project->only(['id', 'code', 'name_bn', 'name_en']), 'number' => $log->number, 'date' => $log->log_date->toDateString(),
            ...$log->only(['shift', 'log_type', 'no_work_reason', 'status', 'revision', 'language', 'summary_bn', 'summary_en', 'problem', 'lock_version']),
            'author' => $log->author?->only(['id', 'name']), 'approved_at' => self::time($log->approved_at), 'updated_at' => self::time($log->updated_at),
        ];
    }

    /** The whole log. @return array<string, mixed> */
    public static function log(DailyLog $log): array
    {
        $items = $log->items->groupBy('section');

        return [
            ...self::logLine($log),
            ...$log->only(['weather', 'weather_note', 'hours_lost', 'capture_notes', 'return_note', 'process_count']),
            'open_questions' => $log->open_questions ?? [], 'carried_from' => $log->carried_from,
            'submitted_by' => $log->submitter?->only(['id', 'name']), 'submitted_at' => self::time($log->submitted_at), 'approved_by' => $log->approver?->only(['id', 'name']),
            'items' => (object) array_map(fn (string $section): array => ($items[$section] ?? collect())->map(self::item(...))->values()->all(), array_combine(Sections::names(), Sections::names())),
            'photos' => $log->photos->map(self::photo(...))->values()->all(),
            'voice_notes' => $log->voiceNotes->map(self::voiceNote(...))->values()->all(),
            'progress' => app(Progress::class)->of($log),
        ];
    }

    /** @return array<string, mixed> */
    public static function item(LogItem $item): array
    {
        return [
            'id' => $item->id, 'section' => $item->section, 'position' => $item->position, 'data' => (object) Sections::clean($item->section, $item->data),
            'source' => ['type' => $item->source_type, 'id' => $item->source_id, 'start_ms' => $item->start_ms, 'end_ms' => $item->end_ms],
            'spoken' => $item->spoken, 'confidence' => $item->confidence, 'needs_check' => $item->needs_check, 'lock_version' => $item->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function photo(Photo $photo): array
    {
        return [
            'id' => $photo->id, 'log_id' => $photo->daily_log_id, 'position' => $photo->position, 'caption_bn' => $photo->caption_bn, 'caption_en' => $photo->caption_en,
            'category' => $photo->category, 'related_section' => $photo->related_section, 'include_in_report' => $photo->include_in_report, 'needs_check' => $photo->needs_check, 'confidence' => $photo->confidence,
            'taken_at' => self::time($photo->taken_at), 'taken_from' => $photo->taken_from, 'width' => (int) $photo->width, 'height' => (int) $photo->height, 'bytes' => $photo->bytes, 'marked' => $photo->marked_path !== null, 'lock_version' => $photo->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function voiceNote(VoiceNote $note): array
    {
        return [
            'id' => $note->id, 'log_id' => $note->daily_log_id, 'position' => $note->position, 'duration_ms' => $note->duration_ms, 'bytes' => $note->bytes, 'has_audio' => $note->path !== null,
            'language' => $note->language, 'transcript' => $note->transcript, 'segments' => $note->segments ?? [], 'transcript_edited' => $note->transcript_edited,
            'recorded_at' => self::time($note->recorded_at), 'lock_version' => $note->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function upload(Upload $upload): array
    {
        return [
            'id' => $upload->id, 'log_id' => $upload->daily_log_id, 'kind' => $upload->kind, 'bytes' => $upload->bytes, 'part_bytes' => config('sitelog.upload.part_bytes'), 'parts' => $upload->parts,
            'received' => array_values($upload->received), 'status' => $upload->status, 'media_id' => $upload->media_id, 'expires_at' => self::time($upload->expires_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function report(Report $report): array
    {
        return [
            'id' => $report->id, 'project_id' => $report->project_id, 'log_id' => $report->daily_log_id, 'type' => $report->report_type, 'language' => $report->language, 'revision' => $report->revision,
            'from' => $report->from_date->toDateString(), 'to' => $report->to_date->toDateString(), 'draft' => $report->draft, 'status' => $report->status, 'problem' => $report->problem, 'translated' => $report->translated,
            'file_name' => $report->file_name, 'bytes' => $report->bytes, 'pages' => $report->pages, 'verify_url' => $report->draft ? null : route('verify', $report->verification_hash),
            'revoked_at' => self::time($report->revoked_at), 'created_at' => self::time($report->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function shareLink(ShareLink $link): array
    {
        return [
            'id' => $link->id, 'report_id' => $link->report_id, 'expires_at' => self::time($link->expires_at), 'revoked_at' => self::time($link->revoked_at), 'works' => $link->works(), 'views' => $link->views,
            'created_at' => self::time($link->created_at),
            'acknowledgements' => $link->acknowledgements->map(fn ($a): array => ['id' => $a->id, 'name' => $a->name, 'organisation' => $a->organisation, 'note' => $a->note, 'created_at' => self::time($a->created_at)])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function notification(Notification $notification): array
    {
        $text = function (string $locale) use ($notification): string {
            $data = $notification->data;
            // The names of papers are words of the lists, so they are written in the language of the reader too.
            $before = app()->getLocale();
            app()->setLocale($locale);
            try {
                $data = [...$data, ...isset($data['kind']) ? ['kind' => Kinds::name($data['kind'])] : [], ...isset($data['title']) ? ['title' => Records::shown($data['title'])] : [], ...isset($data['what']) ? ['what' => (string) __("records.alerts.{$data['what']}", $data)] : []];

                return (string) __("notifications.{$notification->type}", $data);
            } finally {
                app()->setLocale($before);
            }
        };

        return ['id' => $notification->id, 'type' => $notification->type, 'text_bn' => $text('bn'), 'text_en' => $text('en'), 'log_id' => $notification->daily_log_id, 'record_id' => $notification->record_id, 'read_at' => self::time($notification->read_at), 'created_at' => self::time($notification->created_at)];
    }

    /** Where a tap on the news leads. */
    public static function linkOf(Notification $notification): string
    {
        return match (true) {
            $notification->record_id !== null => route('records.page', $notification->record_id, false), $notification->daily_log_id !== null => route('logs.page', $notification->daily_log_id, false), default => route('notifications.page', absolute: false),
        };
    }

    /** @return array<string, mixed> */
    public static function export(Export $export): array
    {
        return ['id' => $export->id, 'status' => $export->status, 'files' => array_map(fn (array $file): array => ['name' => $file['name'], 'bytes' => $file['bytes']], $export->files ?? []), 'expires_at' => self::time($export->expires_at), 'created_at' => self::time($export->created_at)];
    }
}
