@php($seal = $image($brand['seal_path']))
<table class="sign">
    <tr>
        @foreach ($brand['signatories'] as $one)
            @if (! $loop->first)<td class="gap"></td>@endif
            <td style="height: 17mm">
                @if (! $draft && $signed && $image($one['signature_path']))<img src="{{ $image($one['signature_path']) }}" style="max-width: 42mm; max-height: 15mm">@endif
                @if ($one['slot'] === 'approved' && $seal && ! $draft && $signed)<img src="{{ $seal }}" style="max-width: 20mm; max-height: 17mm">@endif
            </td>
        @endforeach
    </tr>
    <tr>
        @foreach ($brand['signatories'] as $one)
            @if (! $loop->first)<td class="gap"></td>@endif
            <td class="line">{{ $words->say("signers.{$one['slot']}") }}@if ($one['name'])<br><b>{{ $one['name'] }}</b>@endif @if ($one['title'])<br><span class="time">{{ $one['title'] }}</span>@endif</td>
        @endforeach
    </tr>
</table>
