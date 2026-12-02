{{-- The search of a documentation (Docara on Larena, stage «Э3»; temporary view until the Framework's search window):
     results as one types, from the site's search as JSON, in this documentation only when `$area` is given, or in every
     documentation the reader may read with the one each hit is from; Enter opens the full results page. Without script
     it is a plain form to that page. The hits' snippets come escaped and highlighted from the search. --}}
<form method="get" action="{{ $docs['search'] }}" role="search" data-larena-docs-search>
    <input type="hidden" name="locale" value="{{ $docs['locale'] }}">
    @if ($area !== null)<input type="hidden" name="area" value="{{ $area }}">@endif
    <label><span class="sr-only">{{ __('larena-layout::site.docs.search') }}</span>
        <input type="search" name="q" maxlength="200" autocomplete="off" placeholder="{{ __('larena-layout::site.docs.search') }}" aria-controls="larena-docs-hits">
    </label>
    <button type="submit" class="sf-button">{{ __('larena-layout::site.docs.find') }}</button>
    <ol id="larena-docs-hits" aria-live="polite" hidden></ol>
</form>
<script>
(() => {
    const form = document.currentScript.previousElementSibling;
    const input = form.querySelector('input[name="q"]');
    const list = form.querySelector('#larena-docs-hits');
    let timer = null;
    let asked = 0;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const term = input.value.trim();
            if (term.length < 2) { list.hidden = true; list.replaceChildren(); return; }
            const query = new URLSearchParams(new FormData(form));
            query.set('format', 'json');
            const ask = ++asked;
            try {
                const answer = await fetch(form.action + '?' + query.toString(), {headers: {Accept: 'application/json'}, credentials: 'same-origin'});
                const page = await answer.json();
                if (ask !== asked) { return; }
                list.replaceChildren(...(page.hits || []).slice(0, 8).map((hit) => {
                    const item = document.createElement('li');
                    const link = document.createElement('a');
                    link.href = hit.locator;
                    link.textContent = hit.title;
                    item.append(link);
                    if (hit.area) { const from = document.createElement('small'); from.textContent = ' — ' + hit.area; item.append(from); }
                    const text = document.createElement('p');
                    text.innerHTML = hit.snippet;
                    item.append(text);
                    return item;
                }));
                if (list.children.length === 0) { const none = document.createElement('li'); none.textContent = @json(__('larena-layout::site.docs.nothing')); list.append(none); }
                list.hidden = false;
            } catch (error) {
                list.hidden = true;
            }
        }, 200);
    });
})();
</script>
