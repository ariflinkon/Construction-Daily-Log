{{-- Bangla first, English beside it: the reader may be a consultant from anywhere. --}}
<dl class="mt-6 divide-y divide-line border-y border-line">
    @foreach ($facts as [$bangla, $english, $value])
        @continue(blank($value))
        <div class="grid gap-x-6 gap-y-0.5 py-3 sm:grid-cols-[14rem_1fr]">
            <dt class="text-sm text-soft">{{ $bangla }} / {{ $english }}</dt>
            <dd class="font-medium">{{ $value }}</dd>
        </div>
    @endforeach
</dl>
