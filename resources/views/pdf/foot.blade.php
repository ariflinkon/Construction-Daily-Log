<table class="foot">
    <tr>
        <td>@if ($brand['footer']) {{ $brand['footer'] }}<br> @endif @if ($brand['mark']) {{ $words->say('made_with', ['name' => App\Support\Brand::name()]) }} @endif</td>
        <td style="width: 60mm; text-align: right">{{ $title }}<br>{{ $words->say('page', ['page' => '{PAGENO}', 'pages' => '{nbpg}']) }}</td>
    </tr>
</table>
