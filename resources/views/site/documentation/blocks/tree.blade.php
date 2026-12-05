{{-- The block «Дерево документации» (larena.docs.tree): the documentation's title, leading to its start, and its pages as
     the Framework's sf-menu documentation-tree (tree.blade). A catalog has no tree. --}}
@if (! ($docs['catalog'] ?? false))
<p><a href="{{ $docs['url'] }}"@if ($docs['crumbs'] === []) aria-current="page"@endif><strong>{{ $docs['title'] }}</strong></a></p>
<sf-menu orientation="vertical" appearance="documentation-tree" branches="inline" label="{{ __('larena-layout::site.documentation.sections') }}">@include('larena-layout::site.documentation.tree', ['items' => $docs['tree']])</sf-menu>
@endif
