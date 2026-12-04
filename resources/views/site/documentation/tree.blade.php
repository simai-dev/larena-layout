{{-- The pages of a documentation (or a menu of the header), as deep as they go, as the nested list the Framework's sf-menu
     reads (its items from <ul><li><a>): the page being read is `aria-current`, the branches on its way open (`data-open`),
     the others folded under their arrow. Without the script it stays a working list of links. --}}
@if ($items !== [])
<ul>
@foreach ($items as $item)
    <li{!! $item['current'] || $item['section'] ? ' data-open' : '' !!}><a href="{{ $item['url'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['title'] }}</a>@if ($item['items'] !== [])@include('larena-layout::site.documentation.tree', ['items' => $item['items']])@endif</li>
@endforeach
</ul>
@endif
