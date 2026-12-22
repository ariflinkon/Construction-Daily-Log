@php
    $log = $content['log'];
    $project = $content['project'];
    $items = $content['items'];
    $facts = array_filter([
        'project' => $report->language === 'en' ? $project['name_en'] ?? $project['name_bn'] : $project['name_bn'], 'number' => $words->num($number),
        'location' => $project['location'], 'date' => $words->date($log['date'], true), 'client' => $project['client'], 'shift' => $words->say("shifts.{$log['shift']}"),
        'consultant' => $project['consultant'], 'revision' => 'R'.$report->revision,
        'weather' => $log['weather'] === null ? $log['weather_note'] : $words->say("weathers.{$log['weather']}").($log['weather_note'] === null ? '' : ' ('.$words->num($log['weather_note']).')'),
        'hours_lost' => $log['hours_lost'] > 0 ? $words->say('hours_n', ['hours' => $words->amount($log['hours_lost'])]) : null,
    ], fn ($value) => filled($value));
    // A column nobody filled is left out, so the others have room.
    $columns = [
        'work_done' => ['activity' => 34, 'location' => 22, 'quantity' => 18, 'progress_percent' => 10, 'status' => 16],
        'manpower' => ['trade' => 45, 'count' => 15, 'hours' => 12, 'contractor' => 28],
        'equipment' => ['name' => 45, 'count' => 15, 'hours' => 15, 'condition' => 25],
        'materials' => ['name' => 24, 'received' => 13, 'used' => 13, 'unit' => 12, 'supplier' => 18, 'note' => 20],
        'issues' => ['type' => 11, 'description' => 35, 'impact' => 18, 'action' => 20, 'owner' => 16],
        'safety' => ['type' => 18, 'description' => 52, 'action' => 30],
        'visitors' => ['name' => 20, 'organisation' => 20, 'purpose' => 22, 'instruction' => 38],
        'next_day' => ['plan' => 64, 'needs' => 36],
    ];
    $enums = ['work_done' => ['status' => 'work_status'], 'equipment' => ['condition' => 'condition'], 'issues' => ['type' => 'issue_type'], 'safety' => ['type' => 'safety_type']];
    $numbers = ['count', 'hours', 'received', 'used', 'quantity', 'progress_percent'];
    $cell = fn (string $section, string $field, array $row): string => match (true) {
        $row[$field] === null => '—',
        isset($enums[$section][$field]) => $words->say($enums[$section][$field].'.'.$row[$field]),
        $field === 'quantity' => trim($words->amount($row['quantity']).' '.$words->unit($row['unit'])),
        $field === 'progress_percent' => $words->amount($row[$field]).'%',
        $field === 'unit' => $words->unit($row['unit']),
        in_array($field, $numbers, true) => $words->amount($row[$field]),
        default => $words->num($row[$field]),
    };
@endphp
@include('pdf.head')
<h1>{{ $words->say('title') }}</h1>
<div class="other">{{ __('report.title', [], $report->language === 'bn' ? 'en' : 'bn') }}</div>
<table class="facts" style="margin-top: 5pt">
    @foreach (array_chunk($facts, 2, true) as $pair)
        <tr>
            @foreach ($pair as $label => $value)<td class="label">{{ $words->say($label) }}</td><td class="value">{{ $value }}</td>@endforeach
            @if (count($pair) === 1)<td class="label"></td><td class="value"></td>@endif
        </tr>
    @endforeach
</table>
@if ($log['log_type'] === 'no_work')
    <div class="stop">{{ $words->say('no_work') }}<div class="why">{{ $words->say('reason') }}: {{ $words->say("no_work_reasons.{$log['no_work_reason']}") }}</div></div>
@endif
@if (filled($log['summary']))
    <h2>{{ $words->say('summary') }}</h2>
    <p>{!! nl2br(e($words->num($log['summary']))) !!}</p>
@endif
@foreach ($columns as $section => $widths)
    @php($rows = $items[$section])
    @continue($rows === [])
    @php($shown = array_filter($widths, fn ($width, $field) => array_filter(array_column($rows, $field), fn ($value) => $value !== null) !== [], ARRAY_FILTER_USE_BOTH))
    <h2>{{ $words->say("sections.$section") }}</h2>
    <table class="rows" repeat_header="1">
        <thead><tr>
            @foreach ($shown as $field => $width)<th style="width: {{ round($width * 100 / array_sum($shown)) }}%" @class(['n' => in_array($field, $numbers, true)])>{{ $words->say("fields.$field") }}</th>@endforeach
        </tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>@foreach ($shown as $field => $width)<td @class(['n' => in_array($field, $numbers, true)])>{{ $cell($section, $field, $row) }}</td>@endforeach</tr>
            @endforeach
            @if ($section === 'manpower' && count($rows) > 1 && isset($shown['count']))
                <tr class="sum"><td>{{ $words->say('total') }}</td><td class="n">{{ $words->amount(array_sum(array_column($rows, 'count'))) }}</td>@if (count($shown) > 2)<td colspan="{{ count($shown) - 2 }}"></td>@endif</tr>
            @endif
        </tbody>
    </table>
@endforeach
@include('pdf.photos', ['heading' => 'photos'])
@include('pdf.signers', ['people' => ['prepared' => $log['prepared_by'], 'approved' => $log['approved_by']]])
@if ($log['approved_at'])<p class="time" style="text-align: right; margin-top: 6pt">{{ $words->say('approved_on', ['time' => $words->time($log['approved_at'])]) }}</p>@endif
