@include('pdf.head')
<table><tr><td>{{ __('records.pdf.ref') }}: {{ $words->num($number) }}</td><td style="text-align: right">{{ __('records.fields.date') }}: {{ $date }}</td></tr></table>
<p style="margin-top: 12pt">{!! nl2br(e($to)) !!}</p>
<p style="margin-top: 10pt"><b>{{ __('records.fields.subject') }}: {{ $subject }}</b></p>
<p style="margin-top: 8pt; line-height: 1.7">{!! nl2br(e($body)) !!}</p>
<div style="margin-top: 34pt; page-break-inside: avoid">@if ($signer)<b>{!! nl2br(e($signer)) !!}</b><br>@endif{{ $company }}</div>
