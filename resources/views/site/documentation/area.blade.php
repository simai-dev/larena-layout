{{-- What an area of a documentation template holds, in order (model of the site, block 8): the area's own blocks as the
     site draws them (`html`), and the documentation's parts where they stand as blocks (`block`: header, tree, contents,
     pager; site/documentation/blocks). `$segments` comes from the application (Root's SitePageShell, `documentation.areas`),
     `$docs` is the documentation. --}}
@foreach ($segments as $segment)
@if (isset($segment['block']))@include('larena-layout::site.documentation.blocks.'.$segment['block'], ['docs' => $docs, 'segment' => $segment])@else{{ $segment['html'] ?? '' }}@endif
@endforeach
