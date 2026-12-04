{{-- The header of a documentation as Docara's (owner 2026-12-04, «шаблон как у Docara»): the Framework's site bar
     sf-header-site with the site's brand, its sections, the search, the language, the reading settings and who reads.
     `$docs` comes from the application (Root's SitePageShell, SitePageDocumentation): `header.brand` is the header area's
     text and pictures (the site's logo), `header.menus` its menus (sf-menu, a row of the bar), `languages` the languages
     the page is written in (sf-language, only when more than one), `reader` «Войти» or the reader's name and «Выйти».
     Without a brand of the site the documentation's own title leads to its start. --}}
@php($header = $docs['header'] ?? ['brand' => null, 'menus' => []])
@php($languages = $docs['languages'] ?? [])
<sf-header-site collapse="md" fit sticky label="{{ __('larena-layout::site.documentation.navigation') }}" menu-label="{{ __('larena-layout::site.documentation.navigation_open') }}" close-label="{{ __('larena-layout::site.documentation.navigation_close') }}" data-larena-docs-header>
    <div slot="brand" class="flex items-cross-center gap-1">@if ($header['brand'] !== null){{ $header['brand'] }}@else<a href="{{ $docs['url'] }}"><strong>{{ $docs['title'] }}</strong></a>@endif</div>
    @foreach ($header['menus'] as $menu)
    <sf-menu orientation="horizontal" appearance="navigation" overflow="more" collapse="none"@if (($menu['title'] ?? null) !== null) label="{{ $menu['title'] }}"@endif>@include('larena-layout::site.documentation.tree', ['items' => $menu['items'] ?? []])</sf-menu>
    @endforeach
    <div slot="tools" class="flex items-cross-center gap-1/3">
        @include('larena-layout::site.documentation.search', ['docs' => $docs, 'area' => $area])
        @if (count($languages) > 1)
        <sf-language mode="menu" size="1" shrink="code" value="{{ $docs['locale'] }}" label="{{ __('larena-layout::site.documentation.language') }}" items="{{ json_encode(array_map(static fn (array $language): array => ['code' => $language['locale'], 'label' => $language['label'], 'href' => $language['url']], $languages), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" data-larena-docs-language></sf-language>
        <noscript>@foreach ($languages as $language)@if (! $language['current'])<a href="{{ $language['url'] }}" hreflang="{{ $language['locale'] }}" lang="{{ $language['locale'] }}">{{ $language['label'] }}</a>@endif @endforeach</noscript>
        @endif
        <sf-button-icon id="larena-docs-settings" icon="tune" appearance="ghost" scheme="on-surface" size="1" aria-label="{{ __('larena-layout::site.documentation.settings.label') }}"></sf-button-icon>
        @if (is_array($docs['reader'] ?? null))@include('larena-layout::site.documentation.reader', ['reader' => $docs['reader']])@endif
    </div>
</sf-header-site>
@include('larena-layout::site.documentation.settings')
