<?php

namespace App\Modules\Logs;

use App\Models\DailyLog;
use App\Support\Resources;
use Illuminate\Database\Eloquent\Builder;

/** The history, filtered by project, dates, person and state. The list, the calendar and the CSV file use the same query. */
final class LogSearch
{
    public const RULES = [
        'project_id' => 'nullable|uuid', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'author_id' => 'nullable|uuid',
        'status' => 'nullable|in:draft,processing,review,pending_approval,approved', 'cursor' => 'nullable|string|max:500',
    ];

    /**
     * @param  array<string, string|null>  $filters
     * @return Builder<DailyLog>
     */
    public function query(array $filters): Builder
    {
        return DailyLog::query()->visible()->with(Resources::LOG_LINE)
            ->when($filters['project_id'] ?? null, fn ($query, $id) => $query->where('project_id', $id))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('log_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('log_date', '<=', $to))
            ->when($filters['author_id'] ?? null, fn ($query, $id) => $query->where('created_by', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('log_date')->orderByDesc('id');
    }
}
