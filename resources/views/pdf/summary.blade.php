@php
    $project = $content['project'];
    $days = $content['days'];
    $facts = array_filter([
        'project' => $report->language === 'en' ? $project['name_en'] ?? $project['name_bn'] : $project['name_bn'], 'period' => $words->date($content['from']).' – '.$words->date($content['to']),
        'location' => $project['location'], 'code' => $project['code'], 'client' => $project['client'], 'consultant' => $project['consultant'],
    ], fn ($value) => filled($value));
    $count = fn (int $n): string => $words->say('days_n', ['count' => $n]);
    $glance = ['logs_n' => $words->num($days['logs']), 'days_worked' => $count($days['worked']), 'days_no_work' => $count($days['no_work']), 'days_weather' => $count($days['weather']),
        'hours_lost' => $words->say('hours_n', ['hours' => $words->amount($days['hours_lost'])]), 'days_missing' => $count(max(0, $days['calendar'] - $days['worked'] - $days['no_work']))];
@endphp
@include('pdf.head')
<h1>{{ $words->say("title_{$report->report_type}") }}</h1>
<div class="other">{{ __("report.title_{$report->report_type}", [], $report->language === 'bn' ? 'en' : 'bn') }}</div>
@foreach ([null => $facts, 'overview' => $glance] as $heading => $list)
    @if ($heading)<h2>{{ $words->say($heading) }}</h2>@endif
    <table class="facts" style="margin-top: 5pt">
        @foreach (array_chunk($list, 2, true) as $pair)
            <tr>
                @foreach ($pair as $label => $value)<td class="label" style="width: 22%">{{ $words->say($label) }}</td><td class="value" style="width: 28%">{{ $value }}</td>@endforeach
                @if (count($pair) === 1)<td class="label"></td><td class="value"></td>@endif
            </tr>
        @endforeach
    </table>
@endforeach
@if ($content['work'] !== [])
    <h2>{{ $words->say('progress') }}</h2>
    <table class="rows" repeat_header="1">
        <thead><tr><th style="width: 22%">{{ $words->say('date') }}</th><th>{{ $words->say('sections.work_done') }}</th></tr></thead>
        <tbody>
            @foreach ($content['work'] as $day)
                <tr>
                    <td>{{ $words->date($day['date']) }}@if ($day['shift'] !== 'full_day')<br>{{ $words->say("shifts.{$day['shift']}") }}@endif</td>
                    <td>
                        @forelse ($day['done'] as $row)
                            {{ $words->num(implode(', ', array_filter([$row['activity'], $row['location'], $row['quantity'] === null ? null : trim($words->amount($row['quantity']).' '.$words->unit($row['unit']))]))) }}<br>
                        @empty
                            {{ $words->num($day['summary']) ?: '—' }}
                        @endforelse
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
@if ($content['stops'] !== [])
    <h2>{{ $words->say('no_work_days') }}</h2>
    <table class="rows"><tbody>
        @foreach ($content['stops'] as $stop)<tr><td style="width: 22%">{{ $words->date($stop['date']) }}</td><td>{{ $words->say("no_work_reasons.{$stop['reason']}") }}</td></tr>@endforeach
    </tbody></table>
@endif
@if ($content['people'] !== [])
    <h2>{{ $words->say('people_days') }}</h2>
    <table class="rows" repeat_header="1">
        <thead><tr><th style="width: 70%">{{ $words->say('fields.trade') }}</th><th class="n">{{ $words->say('person_days') }}</th></tr></thead>
        <tbody>
            @foreach ($content['people'] as $row)<tr><td>{{ $words->num($row['trade']) }}</td><td class="n">{{ $words->amount($row['days']) }}</td></tr>@endforeach
            <tr class="sum"><td>{{ $words->say('total') }}</td><td class="n">{{ $words->amount(array_sum(array_column($content['people'], 'days'))) }}</td></tr>
        </tbody>
    </table>
@endif
@if ($content['materials'] !== [])
    <h2>{{ $words->say('ledger') }}</h2>
    <table class="rows" repeat_header="1">
        <thead><tr><th style="width: 40%">{{ $words->say('fields.name') }}</th><th>{{ $words->say('fields.unit') }}</th><th class="n">{{ $words->say('fields.received') }}</th><th class="n">{{ $words->say('fields.used') }}</th><th class="n">{{ $words->say('balance') }}</th></tr></thead>
        <tbody>@foreach ($content['materials'] as $row)<tr><td>{{ $words->num($row['name']) }}</td><td>{{ $words->unit($row['unit']) ?: '—' }}</td><td class="n">{{ $words->amount($row['received']) }}</td><td class="n">{{ $words->amount($row['used']) }}</td><td class="n">{{ $words->amount($row['balance']) }}</td></tr>@endforeach</tbody>
    </table>
@endif
@foreach (['issues_open' => false, 'issues_closed' => true] as $heading => $closed)
    @php($list = array_filter($content['issues'], fn ($row) => $row['resolved'] === $closed))
    @continue($list === [])
    <h2>{{ $words->say($heading) }}</h2>
    <table class="rows" repeat_header="1">
        <thead><tr><th style="width: 17%">{{ $words->say('since') }}</th><th style="width: 45%">{{ $words->say('fields.description') }}</th><th>{{ $words->say('fields.action') }}</th></tr></thead>
        <tbody>@foreach ($list as $row)<tr><td>{{ $words->date($row['since']) }}</td><td>{{ $words->num($row['description']) }}</td><td>{{ $words->num($row['action']) ?: '—' }}</td></tr>@endforeach</tbody>
    </table>
@endforeach
@php($format = fn (string $type, mixed $value): string => \App\Modules\Reports\Sheets::in($report->language, fn (): string => \App\Modules\Reports\Sheets::format($words, $type, $value)))
@foreach (['schedule' => ['about' => 'text', 'starts' => 'date', 'ends' => 'date', 'planned' => 'percent', 'done' => 'percent'], 'milestones' => ['about' => 'text', 'date' => 'date', 'reached_on' => 'date', 'status' => 'status'], 'boq' => ['item_no' => 'text', 'about' => 'text', 'unit' => 'unit', 'qty' => 'qty', 'month' => 'qty', 'done' => 'qty', 'percent' => 'percent'], 'bills' => ['paper' => 'text', 'date' => 'date', 'amount' => 'money', 'left' => 'money']] as $part => $columns)
    @continue(($content[$part] ?? []) === [])
    <h2>{{ __("figures.monthly.$part", [], $report->language) }}</h2>
    @if ($part === 'schedule' && $content['progress']['done'] !== null)<p>{{ __('figures.columns.planned', [], $report->language) }} {{ $format('percent', $content['progress']['planned']) }}, {{ __('figures.columns.done', [], $report->language) }} {{ $format('percent', $content['progress']['done']) }}</p>@endif
    @include('pdf.table', ['table' => ['columns' => array_map(fn ($key) => ['key' => $key, 'type' => $columns[$key], 'label' => __("figures.columns.$key", [], $report->language)], array_keys($columns)), 'rows' => $content[$part]]])
@endforeach
@include('pdf.photos', ['heading' => 'key_photos'])
@include('pdf.signers', ['people' => []])
