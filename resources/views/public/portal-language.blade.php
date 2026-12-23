<form class="mt-10" method="post" action="{{ route('language') }}">
    @csrf
    <button class="link" name="locale" value="{{ app()->getLocale() === 'bn' ? 'en' : 'bn' }}" type="submit">{{ app()->getLocale() === 'bn' ? 'English' : 'বাংলা' }}</button>
</form>
