{{-- The header of a documentation as Docara's (owner 2026-12-04, «шаблон как у Docara»): the Framework's site bar
     sf-header-site with the site's brand, its sections, the search, the language, the reading settings and who reads.
     `$docs` comes from the application (Root's SitePageShell, SitePageDocumentation): `header.brand` is the header area's
     text and pictures (the site's logo), `header.menus` its menus (sf-menu, a row of the bar), `languages` the languages
     the page is written in (sf-language, only when more than one), `reader` «Войти» or the reader's name and «Выйти».
     Without a brand of the site the documentation's own title leads to its start. `logo` is the site's logo from its settings
     (`url`, `alt`, `home`): in place of the area's text or the title; a picture the area has of its own is stronger. With no menu the bar draws no navigation, and only its three columns (navigation-align="center") keep the
     tools at the end. --}}
@php($header = $docs['header'] ?? ['brand' => null, 'menus' => []])
@php($languages = $docs['languages'] ?? [])
@php($logo = is_array($docs['logo'] ?? null) && ! str_contains((string) $header['brand'], '<img') ? $docs['logo'] : null)
<sf-header-site collapse="md" fit sticky label="{{ __('larena-layout::site.documentation.navigation') }}" menu-label="{{ __('larena-layout::site.documentation.navigation_open') }}" close-label="{{ __('larena-layout::site.documentation.navigation_close') }}"@if ($header['menus'] === []) navigation-align="center"@endif data-larena-docs-header>
    <div slot="brand" class="flex items-cross-center gap-1">@if ($logo !== null)<a href="{{ $logo['home'] }}"><img src="{{ $logo['url'] }}" alt="{{ $logo['alt'] !== '' ? $logo['alt'] : $docs['title'] }}" class="max-w-full object-contain"></a>@elseif ($header['brand'] !== null){{ $header['brand'] }}@else<a href="{{ $docs['url'] }}"><strong>{{ $docs['title'] }}</strong></a>@endif</div>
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
{{-- The Framework holds one row for the bar until its code arrives. On a phone the brand's text wraps beside the menu button
     and the tools, and the page would jump down when the bar is drawn (T-045): this script measures that row once, before the
     first paint, and tells the Framework its height (--sf-site-header-block-size) until the bar stands in its own style.
     TEMPORARY: it repeats the Framework's own sizes until the Framework holds this place itself; then it goes. Root's
     SiteDocumentationTemplatesTest fails when those sizes change in a delivery. --}}
<script>
(() => {
    const bar = document.currentScript.previousElementSibling;
    if (!matchMedia('(max-width: 43.99rem)').matches || bar.matches(':defined')) { return; }
    const size = 'var(--sf-ui-1--control-height)';
    const make = (style, text = '') => Object.assign(document.createElement('div'), {style: 'box-sizing: border-box; flex: none; ' + style, textContent: text});
    const row = make('display: flex; align-items: center; gap: var(--sf-space-1); padding: var(--sf-space-1); position: absolute; visibility: hidden; inline-size: ' + bar.parentElement.clientWidth + 'px');
    const brand = make('display: flex; align-items: center; min-inline-size: 0; flex: 0 1 auto');
    const name = bar.querySelector('[slot="brand"]').cloneNode(true);
    name.style.minInlineSize = '0';
    for (const link of name.querySelectorAll('a')) { link.style.cssText = 'display: block; overflow: hidden; white-space: nowrap'; }
    for (const picture of name.querySelectorAll('img, svg')) { picture.style.cssText = 'display: block; flex: none; block-size: var(--sf-ui-1\\/2--control-height); inline-size: auto'; }
    brand.append(name);
    const tools = make('display: flex; gap: var(--sf-space-1\\/3); margin-inline-start: auto');
    for (const tool of bar.querySelectorAll('[slot="tools"] :is(sf-button, sf-button-icon, sf-language)')) {
        const words = tool.matches('sf-button:not([shrink])') ? tool.getAttribute('text') : '';
        tools.append(make(words ? 'white-space: nowrap; padding-inline: calc(3 * var(--sf-ui-1--text-space-x))' : 'inline-size: ' + size, words));
    }
    row.append(make('inline-size: ' + size), brand, tools);
    bar.after(row);
    const height = Math.ceil(row.getBoundingClientRect().height) + 1;
    row.remove();
    bar.style.setProperty('--sf-site-header-block-size', 'max(' + height + 'px, calc(' + size + ' + 2 * var(--sf-space-1) + var(--sf-px)))');
    const until = performance.now() + 15000;
    const wait = () => {
        const drawn = bar.querySelector('.sf-site-header-row');
        const ready = drawn && getComputedStyle(drawn).display === 'flex' && [...bar.querySelectorAll('[slot="tools"] :is(sf-button, sf-button-icon)')].every((tool) => tool.childElementCount > 0);
        if (ready || performance.now() > until) { bar.style.removeProperty('--sf-site-header-block-size'); } else { requestAnimationFrame(wait); }
    };
    wait();
})();
</script>
@include('larena-layout::site.documentation.settings')
