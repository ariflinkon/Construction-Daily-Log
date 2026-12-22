<table class="head">
    <tr>
        @if ($logo)
            <td style="width: 30mm"><img src="{{ $logo }}" style="max-width: 27mm; max-height: 18mm"></td>
        @endif
        <td>
            <div class="company">{{ $company }}</div>
            <div class="contact">{{ $address }}@if ($brand['phone'] || $brand['email'])<br>{{ $words->num(implode(' · ', array_filter([$brand['phone'], $brand['email']]))) }}@endif</div>
        </td>
    </tr>
</table>
<div class="rule"></div>
