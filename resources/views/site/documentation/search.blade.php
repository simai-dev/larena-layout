{{-- The search of a documentation (Docara on Larena, stage «Э3»): the Framework's search window `sf-search` with a host
     that asks the site's search as JSON (port simai.search-port 1.2.0). Inside a documentation (`$area` given) it searches
     that documentation alone, one list; on the metadocumentation it searches every documentation the reader may read and
     offers them as scopes, each hit in the group of the one it is from. The window shows a few rows a group and leads to
     the full results page for more. Without script it is a plain form to that page. --}}
<div data-larena-docs-search>
    <sf-search for="larena-docs-search-wide larena-docs-search-narrow" shortcut="mod+k /" data-action="{{ $docs['search'] }}" data-locale="{{ $docs['locale'] }}" data-area="{{ $area ?? '' }}"></sf-search>
    <sf-button id="larena-docs-search-wide" class="hidden md:content" icon-start="search" text="{{ __('larena-layout::site.documentation.search') }}" appearance="tonal" scheme="on-surface" text-position="start" shortcut="mod+k"></sf-button>
    <sf-button-icon id="larena-docs-search-narrow" class="md:hidden" icon="search" aria-label="{{ __('larena-layout::site.documentation.search') }}"></sf-button-icon>
    <noscript>
        <form method="get" action="{{ $docs['search'] }}" role="search">
            <input type="hidden" name="locale" value="{{ $docs['locale'] }}">
            @if ($area !== null)<input type="hidden" name="area" value="{{ $area }}">@endif
            <label><span class="sr-only">{{ __('larena-layout::site.documentation.search') }}</span><input type="search" name="q" maxlength="200"></label>
            <button type="submit">{{ __('larena-layout::site.documentation.find') }}</button>
        </form>
    </noscript>
</div>
<script>
(() => {
    const search = document.currentScript.previousElementSibling.querySelector('sf-search');
    const {action, locale, area} = search.dataset;
    const short = @json(__('larena-layout::site.documentation.short'));
    // The search answers a snippet as escaped text with the query in <mark>: the window wants plain text and marks the query itself.
    const plain = (html) => new DOMParser().parseFromString(String(html ?? ''), 'text/html').body.textContent || '';
    const page = (query) => {
        const address = new URLSearchParams({q: query, locale});
        if (area) { address.set('area', area); }
        return action + '?' + address.toString();
    };
    const host = {
        port: 'simai.search-port',
        version: '1.2.0',
        // Scopes (the documentations) only on the metadocumentation: inside one documentation the list is one.
        capabilities: area ? [] : ['scopes'],
        async raise(intent, payload, {signal} = {}) {
            if (intent === 'result.open') { return {answer: 'applied'}; }
            if (intent !== 'query.change') { return {answer: 'refused', reason: 'capability-not-provided'}; }
            const query = String(payload.query ?? '').trim();
            const echo = {query, scope: payload.scope ?? null};
            if (query === '') { return {answer: 'applied', sequence: payload.sequence, data: {results: [], echo}}; }
            if (query.length < 2) { return {answer: 'refused', reason: 'query-too-short', text: short, sequence: payload.sequence}; }
            let found;
            try {
                const answer = await fetch(page(query) + '&format=json', {headers: {Accept: 'application/json'}, credentials: 'same-origin', signal});
                if (answer.status === 403) { return {answer: 'refused', reason: 'forbidden', sequence: payload.sequence}; }
                found = await answer.json();
                if (!answer.ok || found.state === 'error') { return {answer: 'unavailable', sequence: payload.sequence}; }
            } catch (error) {
                return {answer: 'unavailable', sequence: payload.sequence};
            }
            const scopes = [];
            const results = (found.hits || []).map((hit) => {
                const group = area ? '' : String(hit.area ?? '');
                if (group !== '' && !scopes.some((scope) => scope.id === group)) { scopes.push({id: group, label: group}); }
                return {id: hit.locator, title: String(hit.title ?? hit.locator), path: area ? null : (hit.area ?? null),
                    snippet: plain(hit.snippet), url: hit.locator, kind: 'page', group};
            });
            const data = {results, echo, more: page(query)};
            if (!area) { data.scopes = scopes; }
            return {answer: 'applied', sequence: payload.sequence, data};
        },
    };
    let connected = false;
    const connect = () => {
        if (connected || typeof search.connectPort !== 'function') { return; }
        connected = true;
        search.connectPort(host);
    };
    search.addEventListener('sf-host-port-request', connect);
    customElements.whenDefined('sf-search').then(connect);
})();
</script>
