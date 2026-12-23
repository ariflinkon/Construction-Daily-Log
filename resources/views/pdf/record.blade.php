@include('pdf.head')
<h1>{{ $heading }}</h1>
<div class="other">{{ $words->num($number) }} · {{ $status }}@if ($project) · {{ $project }}@endif</div>
<table class="facts" style="margin-top: 6pt">
    @foreach (array_chunk($facts, 2) as $pair)
        <tr>
            @foreach ($pair as [$label, $value])<td class="label">{{ $label }}</td><td class="value">{{ $value }}</td>@endforeach
            @if (count($pair) === 1)<td class="label"></td><td class="value"></td>@endif
        </tr>
    @endforeach
</table>
@foreach ($tables as $table)
    <h2>{{ $table['title'] }}</h2>
    @include('pdf.table', ['table' => $table])
@endforeach
@if ($totals !== [])
    <table style="margin-top: 7pt; page-break-inside: avoid"><tr><td style="width: 45%"></td><td>
        <table class="facts">@foreach ($totals as [$label, $value, $strong])<tr><td>@if ($strong)<b>{{ $label }}</b>@else{{ $label }}@endif</td><td style="text-align: right">@if ($strong)<b>{{ $value }}</b>@else{{ $value }}@endif</td></tr>@endforeach</table>
    </td></tr></table>
@endif
@if ($inWords)<p style="margin-top: 5pt"><b>{{ __('records.pdf.in_words') }}:</b> {{ $inWords }}</p>@endif
@foreach ($texts as [$label, $value])
    <h2>{{ $label }}</h2>
    <p>{!! nl2br(e($value)) !!}</p>
@endforeach
@include('pdf.photos', ['heading' => 'photos'])
@if ($signature)
    <table class="sign"><tr><td style="height: 20mm; text-align: left"><img src="{{ $signature }}" style="max-width: 60mm; max-height: 19mm"></td><td class="gap"></td><td></td></tr>
        <tr><td class="line">{{ $signer }}</td><td class="gap"></td><td></td></tr></table>
@endif
@include('pdf.approvals')
