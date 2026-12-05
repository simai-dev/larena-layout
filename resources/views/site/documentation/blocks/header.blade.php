{{-- The block «Шапка документации» (larena.docs.header): the site bar sf-header-site (header.blade) with the other blocks of
     its area as its brand (text and pictures) and its menus. A catalog's search goes over every documentation. --}}
@include('larena-layout::site.documentation.header', ['docs' => ['header' => ['brand' => $segment['brand'] ?? null, 'menus' => $segment['menus'] ?? []]] + $docs, 'area' => ($docs['catalog'] ?? false) ? null : $docs['area']])
