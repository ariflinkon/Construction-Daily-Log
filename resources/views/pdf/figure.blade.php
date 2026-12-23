@include('pdf.head')
<h1>{{ $figure['title'] }}</h1>
@if ($figure['subtitle'] ?? null)<div class="other">{{ $words->num($figure['subtitle']) }}</div>@endif
@if ($figure['cards'] !== [])
    <table class="facts" style="margin-top: 6pt">
        @foreach (array_chunk($figure['cards'], 2) as $pair)
            <tr>
                @foreach ($pair as $card)<td class="label" style="width: 27%">{{ $card['label'] }}</td><td class="value" style="width: 23%"><b>{{ $format($card['type'], $card['value']) }}</b></td>@endforeach
                @if (count($pair) === 1)<td class="label"></td><td class="value"></td>@endif
            </tr>
        @endforeach
    </table>
@endif
@foreach ($figure['tables'] as $table)
    @if ($table['title'])<h2>{{ $table['title'] }}</h2>@endif
    @if ($table['rows'] === [])<p class="time">{{ __('records.pdf.nothing') }}</p>@else @include('pdf.table', ['table' => $table])@endif
@endforeach
@if ($figure['note'] ?? null)<p class="time" style="margin-top: 8pt">{{ $figure['note'] }}</p>@endif
@if ($photos !== [])@include('pdf.photos', ['heading' => 'key_photos'])@endif
@if ($signers)@include('pdf.approvals', ['signed' => false])@endif
