{{-- The pages of a documentation, as deep as they go: the page being read is `aria-current`, its sections open. --}}
@if ($items !== [])
<ul>
@foreach ($items as $item)
    <li>
        <a href="{{ $item['url'] }}"@if ($item['current']) aria-current="page"@endif>@if ($item['current'] || $item['section'])<strong>{{ $item['title'] }}</strong>@else{{ $item['title'] }}@endif</a>
        @if ($item['items'] !== [] && ($item['current'] || $item['section']))@include('larena-layout::site.documentation.tree', ['items' => $item['items']])@endif
    </li>
@endforeach
</ul>
@endif
