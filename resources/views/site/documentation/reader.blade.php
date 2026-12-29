{{-- Who reads the documentation, at the right of its header (show «В1», R1; temporary view until the Framework's «вход
     читателя»): a guest gets «Войти» to the site's sign-in and back to this page, a signed-in person their name and
     «Выйти», a POST to the site's sign-out with the session's token. `$reader` comes from the application (Root's
     SiteReaderAccount): signed_in, name, sign_in, sign_out, token; a door the application has none of is left out.
     The name is in the bar at every width: a bar with no room cuts it first and moves what still does not fit into its
     menu (sf-header-site 1.18.0). «Выйти» is its icon there (shrink, as the search's); the button's name says who is
     signed in. --}}
@if (is_array($reader ?? null))
<div class="flex items-cross-center gap-1" data-larena-docs-reader="{{ $reader['signed_in'] ? 'signed-in' : 'guest' }}">
    @if ($reader['signed_in'])
        @if (($reader['name'] ?? null) !== null)<span class="block md:max-w-f2 truncate" title="{{ __('larena-layout::site.documentation.reader.signed_in_as', ['name' => $reader['name']]) }}"><span class="sr-only">{{ __('larena-layout::site.documentation.reader.signed_in_as', ['name' => '']) }}</span>{{ $reader['name'] }}</span>@endif
        @if (($reader['sign_out'] ?? null) !== null)
        <form method="post" action="{{ $reader['sign_out'] }}" data-larena-docs-sign-out>
            @if (($reader['token'] ?? null) !== null)<input type="hidden" name="_token" value="{{ $reader['token'] }}">@endif
            <sf-button native-type="submit" text="{{ __('larena-layout::site.documentation.reader.sign_out') }}"@if (($reader['name'] ?? null) !== null) aria-label="{{ __('larena-layout::site.documentation.reader.sign_out') }}. {{ __('larena-layout::site.documentation.reader.signed_in_as', ['name' => $reader['name']]) }}"@endif icon-start="logout" shrink="icon" appearance="ghost" scheme="on-surface"></sf-button>
        </form>
        @endif
    @elseif (($reader['sign_in'] ?? null) !== null)
        <sf-button href="{{ $reader['sign_in'] }}" text="{{ __('larena-layout::site.documentation.reader.sign_in') }}" appearance="outline" scheme="on-surface" data-larena-docs-sign-in></sf-button>
    @endif
</div>
@endif
