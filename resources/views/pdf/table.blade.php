@php($right = ['money', 'signedmoney', 'rate', 'qty', 'signed', 'number', 'int', 'percent'])
<table class="rows" repeat_header="1">
    <thead><tr>@foreach ($table['columns'] as $column)<th class="{{ in_array($column['type'], $right, true) ? 'n' : '' }}">{{ $column['label'] }}</th>@endforeach</tr></thead>
    <tbody>
        @foreach ($table['rows'] as $row)
            <tr>@foreach ($table['columns'] as $column)<td class="{{ in_array($column['type'], $right, true) ? 'n' : '' }}"@if ($column['type'] === 'sign') style="width: 26mm; height: 8mm"@endif>{{ $format($column['type'], $row[$column['key']] ?? null) }}</td>@endforeach</tr>
        @endforeach
        @if ($table['total'] ?? null)
            <tr class="sum">@foreach ($table['columns'] as $n => $column)<td class="{{ in_array($column['type'], $right, true) ? 'n' : '' }}">{{ array_key_exists($column['key'], $table['total']) && $table['total'][$column['key']] !== null ? $format($column['type'], $table['total'][$column['key']]) : ($n === 0 ? $words->say('total') : '') }}</td>@endforeach</tr>
        @endif
    </tbody>
</table>
