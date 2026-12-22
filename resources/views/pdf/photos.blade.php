@if ($photos !== [])
    <h2>{{ $words->say($heading) }}</h2>
    {{-- Two in a row. Each row is a table of its own, so a page never cuts a photo from its words. --}}
    @foreach (array_chunk($photos, 2, true) as $pair)
        <table class="photos"><tr>
            @foreach ($pair as $n => $photo)
                <td>
                    @if ($photo['file'])
                        @php($tall = $photo['height'] > $photo['width'] * 0.75)
                        <img src="{{ $photo['file'] }}" style="{{ $tall ? 'height: 62mm' : 'width: 88mm' }}">
                    @endif
                    <div class="caption"><b>{{ $words->say('photo_n', ['n' => $n + 1]) }}.</b> {{ $photo['caption'] }}</div>
                    @if ($photo['taken_at'])<div class="time">{{ $words->time($photo['taken_at']) }}</div>@endif
                </td>
            @endforeach
            @if (count($pair) === 1)<td></td>@endif
        </tr></table>
    @endforeach
@endif
