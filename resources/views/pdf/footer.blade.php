<table class="foot">
    <tr>
        @if ($verify)
            <td style="width: 15mm"><barcode code="{{ $verify }}" type="QR" error="M" size="0.5" disableborder="1" /></td>
        @endif
        <td>
            @if ($brand['footer']) {{ $brand['footer'] }}<br> @endif
            @if ($verify) {{ $words->say('verify_note') }}<br> @endif
            @if ($brand['mark']) {{ $words->say('made_with', ['name' => App\Support\Brand::name()]) }} @endif
        </td>
        <td style="width: 38mm; text-align: right">{{ $number }} @if ($number) · R{{ $report->revision }}<br> @endif {{ $words->say('page', ['page' => '{PAGENO}', 'pages' => '{nbpg}']) }}</td>
    </tr>
</table>
