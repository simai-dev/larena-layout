{{-- The block «На этой странице» (larena.docs.contents): the page's own sections as the Framework's sf-contents column, links
     that work without the script. A page of one section or none has no contents. Below xl the template shows the same
     sections as a button over the article (sf-contents sheet) while this block stands in one of its areas. --}}
@php($contents = count($docs['contents'] ?? []) > 1 ? $docs['contents'] : [])
@if ($contents !== [])
<sf-contents layout="column" sticky>@foreach ($contents as $section)<a href="#{{ $section['id'] }}" data-level="{{ (int) ($section['level'] ?? 2) }}">{{ $section['text'] }}</a>@endforeach</sf-contents>
@endif
