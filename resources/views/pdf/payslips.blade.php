@foreach ($slips as $slip)
    <div style="page-break-inside: avoid; @if (! $loop->last) border-bottom: 0.4pt dashed #999; padding-bottom: 12pt; margin-bottom: 14pt; @endif">
        @include('pdf.head')
        <h1>{{ __('records.pdf.payslip') }}</h1>
        <div class="other">{{ $month }} · {{ $words->num($number) }}</div>
        <table class="facts" style="margin-top: 6pt">
            @foreach ($slip['facts'] as [$label, $value])<tr><td class="label" style="width: 50%">{{ $label }}</td><td class="value" style="text-align: right">{{ $value }}</td></tr>@endforeach
        </table>
        <p style="margin-top: 5pt"><b>{{ __('records.pdf.in_words') }}:</b> {{ $slip['words'] }}</p>
        <table class="sign" style="margin-top: 30pt"><tr><td class="line">{{ __('records.pdf.receiver') }}</td><td class="gap"></td><td class="line">{{ $words->say('signers.approved') }}</td></tr></table>
    </div>
@endforeach
