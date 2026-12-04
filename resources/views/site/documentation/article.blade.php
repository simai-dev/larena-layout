{{-- A page of a documentation (Docara on Larena): Docara's docs layout drawn with the same SIMAI Framework components
     (owner 2026-12-04, «шаблон как у Docara»), its data from Larena. The site bar sf-header-site above (header.blade);
     the documentation's tree (sf-menu, documentation-tree) in a column of 18rem at the start; the article in the middle,
     the widest column, with the crumbs, its text and «Предыдущая / Следующая» (sf-pager, cards); «На этой странице»
     (sf-contents) a column of 12rem at the end from xl up, a button over the article below it; the reading settings
     (settings.blade). What stands in the areas stays as the settings say: the header's text and menus in the bar, the side
     column under the tree, the footer below. `$documentation` comes from the application (Root's SitePageDocumentation and
     SitePageShell): its title and address, the crumbs, the tree, the previous and the next page, where its search answers,
     its header, its languages, who reads it and the page's own sections (`contents`, [{id, text, level}] of its h2/h3).
     Without it the template is the side-column one. Without the script the tree, the contents and the neighbours are
     plain links. --}}
@php($docs = is_array($documentation ?? null) ? $documentation : null)
@php($contents = $docs !== null && count($docs['contents'] ?? []) > 1 ? $docs['contents'] : [])
<div class="sf-composition-regions" data-sf-composition-id="regions" data-larena-docs="article"><div class="sf-composition-regions-grid"@if ($docs !== null) style="--sf-composition-region-side: minmax(0, var(--sf-f8))"@endif>
@if ($docs !== null)
<header class="sf-composition-region" data-sf-composition-id="header" data-sf-region="header" data-sf-region-placement="block">@include('larena-layout::site.documentation.header', ['docs' => $docs, 'area' => $docs['area']])</header>
<nav class="sf-composition-region" data-sf-composition-id="docs-menu" data-sf-region="sidebar" data-sf-region-placement="start" data-sf-region-sticky data-larena-docs-side="region" aria-label="{{ $docs['title'] }}">
    <p><a href="{{ $docs['url'] }}"@if ($docs['crumbs'] === []) aria-current="page"@endif><strong>{{ $docs['title'] }}</strong></a></p>
    <sf-menu orientation="vertical" appearance="documentation-tree" branches="inline" label="{{ __('larena-layout::site.documentation.sections') }}">@include('larena-layout::site.documentation.tree', ['items' => $docs['tree']])</sf-menu>
    @isset($areas['sidebar']){{ $areas['sidebar'] }}@endisset
</nav>
@else
@isset($areas['header'])<header class="sf-composition-region" data-sf-composition-id="header" data-sf-region="header" data-sf-region-placement="block">{{ $areas['header'] }}</header>@endisset
@endif
<main class="sf-composition-region" data-sf-composition-id="main" data-sf-region="main" data-sf-region-placement="center">
    @if ($docs !== null)
    <div class="flex gap-3">
        <div class="flex-1 min-w-0 flex flex-col gap-2">
            <div class="flex items-cross-center justify-between gap-1">
                @if ($docs['crumbs'] !== [])
                <sf-breadcrumbs aria-label="{{ __('larena-layout::site.documentation.crumbs') }}">@foreach ($docs['crumbs'] as $crumb)<sf-breadcrumbs-item href="{{ $crumb['url'] }}">{{ $crumb['title'] }}</sf-breadcrumbs-item>@endforeach</sf-breadcrumbs>
                @else<span></span>@endif
                @if ($contents !== [])<div class="xl:hidden" data-larena-docs-side="sheet"><sf-contents layout="sheet" label="{{ __('larena-layout::site.documentation.contents') }}" items="{{ json_encode(array_map(static fn (array $section): array => ['id' => $section['id'], 'text' => $section['text'], 'level' => (int) ($section['level'] ?? 2)], $contents), JSON_UNESCAPED_UNICODE) }}"></sf-contents></div>@endif
            </div>
            <div>{{ $main }}</div>
            @if ($docs['prev'] !== null || $docs['next'] !== null)
            <sf-pager appearance="cards" label="{{ __('larena-layout::site.documentation.pager') }}" prev-label="{{ __('larena-layout::site.documentation.previous') }}" next-label="{{ __('larena-layout::site.documentation.next') }}"@if ($docs['prev'] !== null) prev-href="{{ $docs['prev']['url'] }}" prev-title="{{ $docs['prev']['title'] }}"@endif @if ($docs['next'] !== null) next-href="{{ $docs['next']['url'] }}" next-title="{{ $docs['next']['title'] }}"@endif></sf-pager>
            <noscript><nav class="flex flex-wrap justify-between gap-1" aria-label="{{ __('larena-layout::site.documentation.pager') }}">@if ($docs['prev'] !== null)<a rel="prev" href="{{ $docs['prev']['url'] }}">← {{ $docs['prev']['title'] }}</a>@else<span></span>@endif @if ($docs['next'] !== null)<a rel="next" href="{{ $docs['next']['url'] }}">{{ $docs['next']['title'] }} →</a>@endif</nav></noscript>
            @endif
        </div>
        @if ($contents !== [])
        <aside class="hidden xl:block flex-none w-f2" data-sf-composition-id="docs-contents" data-larena-docs-side="column" aria-label="{{ __('larena-layout::site.documentation.contents') }}">
            <sf-contents layout="column" sticky>@foreach ($contents as $section)<a href="#{{ $section['id'] }}" data-level="{{ (int) ($section['level'] ?? 2) }}">{{ $section['text'] }}</a>@endforeach</sf-contents>
        </aside>
        @endif
    </div>
    @else
    {{ $main }}
    @endif
</main>
@if ($docs === null)
@isset($areas['sidebar'])<aside class="sf-composition-region" data-sf-composition-id="sidebar" data-sf-region="sidebar" data-sf-region-placement="end">{{ $areas['sidebar'] }}</aside>@endisset
@endif
@isset($areas['footer'])<footer class="sf-composition-region" data-sf-composition-id="footer" data-sf-region="footer" data-sf-region-placement="block">{{ $areas['footer'] }}</footer>@endisset
</div></div>
