{{-- A page of a documentation (Docara on Larena, stage «Э3», vision §3, §10; temporary view until the Framework's
     documentation components): the documentation's own menu at the start, the crumbs, a search in this documentation
     only, the page's own part and «назад / вперёд». What stands in the areas stays as the settings say: the header
     above, the side column under the menu, the footer below. `$documentation` comes from the application (Root's
     SitePageDocumentation): its title and address, the crumbs, the tree of its pages, the previous and the next page, and
     where its search answers, and who reads it (`reader`, the header's «Войти» or name and «Выйти»), and the page's own
     sections (`contents`, [{id, text, level}] of its h2/h3 with their anchors, «На этой странице» at the end: the
     Framework's sf-contents, its links work without the script); without it the template is the side-column one. --}}
@php($docs = is_array($documentation ?? null) ? $documentation : null)
<div class="sf-composition-regions" data-sf-composition-id="regions" data-larena-docs="article"><div class="sf-composition-regions-grid">
@if (is_array($docs['reader'] ?? null))
<header class="sf-composition-region" data-sf-composition-id="header" data-sf-region="header" data-sf-region-placement="block"><div class="flex flex-wrap items-cross-center justify-between gap-1">@isset($areas['header'])<div>{{ $areas['header'] }}</div>@endisset @include('larena-layout::site.documentation.reader', ['reader' => $docs['reader']])</div></header>
@else
@isset($areas['header'])<header class="sf-composition-region" data-sf-composition-id="header" data-sf-region="header" data-sf-region-placement="block">{{ $areas['header'] }}</header>@endisset
@endif
@if ($docs !== null)
<nav class="sf-composition-region" data-sf-composition-id="docs-menu" data-sf-region="sidebar" data-sf-region-placement="start" aria-label="{{ $docs['title'] }}">
    <p><a href="{{ $docs['url'] }}"><strong>{{ $docs['title'] }}</strong></a></p>
    @include('larena-layout::site.documentation.tree', ['items' => $docs['tree']])
    @isset($areas['sidebar']){{ $areas['sidebar'] }}@endisset
</nav>
@endif
<main class="sf-composition-region" data-sf-composition-id="main" data-sf-region="main" data-sf-region-placement="center">
    @if ($docs !== null)
    <div class="flex flex-wrap items-cross-center justify-between gap-1">
        @if ($docs['crumbs'] !== [])
        <sf-breadcrumbs aria-label="{{ __('larena-layout::site.documentation.crumbs') }}">@foreach ($docs['crumbs'] as $crumb)<sf-breadcrumbs-item href="{{ $crumb['url'] }}">{{ $crumb['title'] }}</sf-breadcrumbs-item>@endforeach</sf-breadcrumbs>
        @endif
        @include('larena-layout::site.documentation.search', ['docs' => $docs, 'area' => $docs['area']])
    </div>
    @endif
    {{ $main }}
    @if ($docs !== null && ($docs['prev'] !== null || $docs['next'] !== null))
    <nav class="flex flex-wrap justify-between gap-1" aria-label="{{ __('larena-layout::site.documentation.pager') }}">
        @if ($docs['prev'] !== null)<a rel="prev" href="{{ $docs['prev']['url'] }}">← {{ $docs['prev']['title'] }}</a>@else<span></span>@endif
        @if ($docs['next'] !== null)<a rel="next" href="{{ $docs['next']['url'] }}">{{ $docs['next']['title'] }} →</a>@endif
    </nav>
    @endif
</main>
@if ($docs !== null && count($docs['contents'] ?? []) > 1)
<aside class="sf-composition-region" data-sf-composition-id="docs-contents" data-sf-region="contents" data-sf-region-placement="end" aria-label="{{ __('larena-layout::site.documentation.contents') }}">
    <sf-contents layout="auto">@foreach ($docs['contents'] as $section)<a href="#{{ $section['id'] }}" data-level="{{ (int) ($section['level'] ?? 2) }}">{{ $section['text'] }}</a>@endforeach</sf-contents>
</aside>
@endif
@if ($docs === null)
@isset($areas['sidebar'])<aside class="sf-composition-region" data-sf-composition-id="sidebar" data-sf-region="sidebar" data-sf-region-placement="end">{{ $areas['sidebar'] }}</aside>@endisset
@endif
@isset($areas['footer'])<footer class="sf-composition-region" data-sf-composition-id="footer" data-sf-region="footer" data-sf-region-placement="block">{{ $areas['footer'] }}</footer>@endisset
</div></div>
