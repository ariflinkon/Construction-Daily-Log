<?php

namespace App\Modules\Records;

use App\Models\Project;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Support\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Ready plans for a new project, and ready checklists. */
final class Templates
{
    public function __construct(private Tenant $tenant, private Plans $plans, private Records $records) {}

    /** @return array<string, list<array{value: string, label: string}>> */
    public static function names(): array
    {
        $en = (int) (app()->getLocale() === 'en');
        $list = fn (array $all, callable $label): array => array_map(fn (string $name): array => ['value' => $name, 'label' => $label($all[$name])], array_keys($all));

        return ['projects' => $list(self::file('projects'), fn (array $one): string => $one['label'][$en]), 'checklists' => $list(self::file('checklists'), fn (array $one): string => $one[$en])];
    }

    /** @return array{name: string, points: list<string>} */
    public static function checklist(string $name): array
    {
        $form = self::file('checklists')[$name] ?? throw new ApiException('NOT_FOUND');
        $en = (int) (app()->getLocale() === 'en');

        return ['name' => $form[$en], 'points' => array_column($form[2], $en)];
    }

    /** Fills an empty schedule. Everything it makes can be changed or taken away afterwards. @return int how many records it made */
    public function apply(Project $project, string $name, string $starts): int
    {
        $this->plans->require($this->tenant->company(), 'templates');
        $this->tenant->authorize('plan.write');
        $it = self::file('projects')[$name] ?? throw new ApiException('NOT_FOUND');
        if ($this->records->query('activity')->where('project_id', $project->id)->exists()) {
            throw new ApiException('CONFLICT', ['reason' => 'not_empty']);
        }
        $en = (int) (app()->getLocale() === 'en');

        return DB::transaction(function () use ($project, $it, $starts, $en): int {
            $phases = $made = [];
            foreach ($it['phases'] as $n => $phase) {
                $phases[] = $this->records->create('phase', $project->id, ['name' => $phase[$en], 'type' => $phase[2], 'place' => $n + 1], [])->id;
            }
            foreach ($it['activities'] as [$phase, $bn, $english, $days, $after]) {
                $start = CarbonImmutable::parse($starts);
                foreach ($after as $before) {
                    $start = $start->max(CarbonImmutable::parse($made[$before]->data['ends'])->addDay());
                }
                $made[] = $this->records->create('activity', $project->id, ['name' => $en === 1 ? $english : $bn, 'phase' => $phase === null ? null : $phases[$phase], 'starts' => $start->toDateString(), 'days' => $days, 'after' => array_map(fn (int $before): string => $made[$before]->id, $after)], []);
            }
            foreach ($it['milestones'] as [$bn, $english, $after]) {
                $this->records->create('milestone', $project->id, ['name' => $en === 1 ? $english : $bn, 'date' => $made[$after]->data['ends']], []);
            }

            return count($phases) + count($made) + count($it['milestones']);
        }, 3);
    }

    /** @return array<string, mixed> */
    private static function file(string $name): array
    {
        return require __DIR__."/templates/$name.php";
    }
}
