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
     plain links.

     Each of these parts is a block of an area (model of the site, block 8; larena.docs.*): the bar in the header, the
     tree in the side column, «На этой странице» in the column at the end (`aside`), the neighbours under the article
     (`after`); they are moved, replaced or taken out in the area's blocks as any block is. `documentation.areas` from the
     application holds each area as it stands (site/documentation/area.blade); an area the documentation has not set
     itself gets the ready-made «Документация» around what it inherits (DocumentationPreset), and an application that
     gives no `areas` gets the whole preset. --}}
@php($docs = is_array($documentation ?? null) ? $documentation : null)
@php($contents = $docs !== null && count($docs['contents'] ?? []) > 1 ? $docs['contents'] : [])
@php($segments = $docs === null ? [] : (is_array($docs['areas'] ?? null) ? $docs['areas'] : [
    'header' => [['block' => 'header', 'brand' => $docs['header']['brand'] ?? null, 'menus' => $docs['header']['menus'] ?? []]],
    'sidebar' => [['block' => 'tree'], ['html' => $areas['sidebar'] ?? '']],
    'aside' => [['block' => 'contents']],
    'after' => [['block' => 'pager']],
    'footer' => [['html' => $areas['footer'] ?? '']],
]))
@php($drawn = $docs === null ? [] : array_map(static fn (array $area): string => trim(view('larena-layout::site.documentation.area', ['segments' => $area, 'docs' => $docs])->render()), $segments))
@php($sheet = $contents !== [] && in_array('contents', array_merge(...array_values(array_map(static fn (array $area): array => array_column($area, 'block'), $segments ?: [[]]))), true))
<div class="sf-composition-regions" data-sf-composition-id="regions" data-larena-docs="article"><div class="sf-composition-regions-grid"@if ($docs !== null) style="--sf-composition-region-side: minmax(0, var(--sf-f8))"@endif>
@if ($docs !== null)
@if (($drawn['header'] ?? '') !== '')<header class="sf-composition-region" data-sf-composition-id="header" data-sf-region="header" data-sf-region-placement="block">{!! $drawn['header'] !!}</header>@endif
@if (($drawn['sidebar'] ?? '') !== '')
<nav class="sf-composition-region" data-sf-composition-id="docs-menu" data-sf-region="sidebar" data-sf-region-placement="start" data-sf-region-sticky data-larena-docs-side="region" aria-label="{{ $docs['title'] }}">
    {!! $drawn['sidebar'] !!}
</nav>
@endif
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
                {{-- The button's box before its code arrives (T-045): its row does not grow under the text. --}}
                @if ($sheet)<div class="xl:hidden" style="min-block-size: var(--sf-ui-1\/2--control-height)" data-larena-docs-side="sheet"><sf-contents layout="sheet" label="{{ __('larena-layout::site.documentation.contents') }}" items="{{ json_encode(array_map(static fn (array $section): array => ['id' => $section['id'], 'text' => $section['text'], 'level' => (int) ($section['level'] ?? 2)], $contents), JSON_UNESCAPED_UNICODE) }}"></sf-contents></div>@endif
            </div>
            <div>{{ $main }}</div>
            @if (($drawn['after'] ?? '') !== ''){!! $drawn['after'] !!}@endif
        </div>
        @if (($drawn['aside'] ?? '') !== '')
        <aside class="hidden xl:block flex-none w-f2" data-sf-composition-id="docs-contents" data-larena-docs-side="column" aria-label="{{ __('larena-layout::site.documentation.contents') }}">
            {!! $drawn['aside'] !!}
        </aside>
        @endif
    </div>
    @else
    {{ $main }}
    @endif
</main>
@if ($docs === null)
@isset($areas['sidebar'])<aside class="sf-composition-region" data-sf-composition-id="sidebar" data-sf-region="sidebar" data-sf-region-placement="end">{{ $areas['sidebar'] }}</aside>@endisset
@isset($areas['footer'])<footer class="sf-composition-region" data-sf-composition-id="footer" data-sf-region="footer" data-sf-region-placement="block">{{ $areas['footer'] }}</footer>@endisset
@elseif (($drawn['footer'] ?? '') !== '')
<footer class="sf-composition-region" data-sf-composition-id="footer" data-sf-region="footer" data-sf-region-placement="block">{!! $drawn['footer'] !!}</footer>
@endif
</div></div>
