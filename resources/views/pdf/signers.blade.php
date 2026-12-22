@php($seal = $image($brand['seal_path']))
<table class="sign">
    <tr>
        @foreach ($brand['signatories'] as $signer)
            @php($signature = $report->draft ? null : $image($signer['signature_path']))
            @if (! $loop->first)<td class="gap"></td>@endif
            <td style="height: 17mm">
                @if ($signature)<img src="{{ $signature }}" style="max-width: 42mm; max-height: 15mm">@endif
                @if ($signer['slot'] === 'approved' && $seal && ! $report->draft)<img src="{{ $seal }}" style="max-width: 20mm; max-height: 17mm">@endif
            </td>
        @endforeach
    </tr>
    <tr>
        @foreach ($brand['signatories'] as $signer)
            @php($person = $signer['name'] ?? $people[$signer['slot']] ?? null)
            @if (! $loop->first)<td class="gap"></td>@endif
            <td class="line">{{ $words->say("signers.{$signer['slot']}") }}@if ($person)<br><b>{{ $person }}</b>@endif @if ($signer['title'])<br><span class="time">{{ $signer['title'] }}</span>@endif</td>
        @endforeach
    </tr>
</table>
