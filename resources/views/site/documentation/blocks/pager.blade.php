{{-- The block «Предыдущая / Следующая» (larena.docs.pager): the neighbours in reading order as the Framework's sf-pager cards;
     without the script plain links rel=prev and rel=next. The first and the last page have one neighbour. --}}
@if (($docs['prev'] ?? null) !== null || ($docs['next'] ?? null) !== null)
<sf-pager appearance="cards" label="{{ __('larena-layout::site.documentation.pager') }}" prev-label="{{ __('larena-layout::site.documentation.previous') }}" next-label="{{ __('larena-layout::site.documentation.next') }}"@if ($docs['prev'] !== null) prev-href="{{ $docs['prev']['url'] }}" prev-title="{{ $docs['prev']['title'] }}"@endif @if ($docs['next'] !== null) next-href="{{ $docs['next']['url'] }}" next-title="{{ $docs['next']['title'] }}"@endif></sf-pager>
<noscript><nav class="flex flex-wrap justify-between gap-1" aria-label="{{ __('larena-layout::site.documentation.pager') }}">@if ($docs['prev'] !== null)<a rel="prev" href="{{ $docs['prev']['url'] }}">← {{ $docs['prev']['title'] }}</a>@else<span></span>@endif @if ($docs['next'] !== null)<a rel="next" href="{{ $docs['next']['url'] }}">{{ $docs['next']['title'] }} →</a>@endif</nav></noscript>
@endif
