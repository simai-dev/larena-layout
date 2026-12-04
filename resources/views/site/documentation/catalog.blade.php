{{-- A metadocumentation (Docara on Larena, stage «Э3», vision §3, §10.1; temporary view until the Framework's
     documentation components): the page's own part, a search over every documentation the reader may read, each hit
     signed with the one it is from, and a card for each documentation under it. `$documentation` comes from the
     application (Root's SitePageDocumentation); its `children` are the documentations, each with its title, address
     and description; its `reader` puts «Войти» or the reader's name and «Выйти» at the right of the header. --}}
@php($docs = is_array($documentation ?? null) ? $documentation : null)
<div class="sf-composition-regions" data-sf-composition-id="regions" data-larena-docs="catalog"><div class="sf-composition-regions-grid">
@if (is_array($docs['reader'] ?? null))
<header class="sf-composition-region" data-sf-composition-id="header" data-sf-region="header" data-sf-region-placement="block"><div class="flex flex-wrap items-cross-center justify-between gap-1">@isset($areas['header'])<div>{{ $areas['header'] }}</div>@endisset @include('larena-layout::site.documentation.reader', ['reader' => $docs['reader']])</div></header>
@else
@isset($areas['header'])<header class="sf-composition-region" data-sf-composition-id="header" data-sf-region="header" data-sf-region-placement="block">{{ $areas['header'] }}</header>@endisset
@endif
<main class="sf-composition-region" data-sf-composition-id="main" data-sf-region="main" data-sf-region-placement="block">
    {{ $main }}
    @if ($docs !== null)
    @include('larena-layout::site.documentation.search', ['docs' => $docs, 'area' => null])
    @if ($docs['children'] !== [])
    <ul class="flex flex-wrap gap-2" data-larena-docs-cards>
        @foreach ($docs['children'] as $child)
        <li class="p-2"><article><h2><a href="{{ $child['url'] }}">{{ $child['title'] }}</a></h2>@if (($child['description'] ?? null) !== null)<p>{{ $child['description'] }}</p>@endif</article></li>
        @endforeach
    </ul>
    @endif
    @endif
</main>
@isset($areas['sidebar'])<aside class="sf-composition-region" data-sf-composition-id="sidebar" data-sf-region="sidebar" data-sf-region-placement="end">{{ $areas['sidebar'] }}</aside>@endisset
@isset($areas['footer'])<footer class="sf-composition-region" data-sf-composition-id="footer" data-sf-region="footer" data-sf-region-placement="block">{{ $areas['footer'] }}</footer>@endisset
</div></div>
