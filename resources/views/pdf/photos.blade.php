@if ($photos !== [])
    {{-- Two in a row. Each row is a table of its own, so a page never cuts a photo from its words or the heading from the photos. --}}
    @foreach (array_chunk($photos, 2, true) as $pair)
        <table class="photos">@if ($loop->first)<tr><td class="heading" colspan="2">{{ $words->say($heading) }}</td></tr>@endif<tr>
            @foreach ($pair as $n => $photo)
                <td>
                    @if ($photo['file'])
                        @php($tall = $photo['height'] > $photo['width'] * 0.75)
                        <img src="{{ $photo['file'] }}" style="{{ $tall ? 'height: 62mm' : 'width: 87mm' }}">
                    @endif
                    <div class="caption"><b>{{ $words->say('photo_n', ['n' => $n + 1]) }}.</b> {{ $photo['caption'] }}</div>
                    @if ($photo['taken_at'])<div class="time">{{ $words->time($photo['taken_at']) }}</div>@endif
                </td>
            @endforeach
            @if (count($pair) === 1)<td></td>@endif
        </tr></table>
    @endforeach
@endif
