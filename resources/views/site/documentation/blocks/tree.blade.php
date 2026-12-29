{{-- The block «Дерево документации» (larena.docs.tree): the documentation's title, leading to its start, and its pages as
     the Framework's sf-menu documentation-tree (tree.blade). A catalog has no tree. --}}
@if (! ($docs['catalog'] ?? false))
<p><a href="{{ $docs['url'] }}"@if ($docs['crumbs'] === []) aria-current="page"@endif><strong>{{ $docs['title'] }}</strong></a></p>
<sf-menu orientation="vertical" appearance="documentation-tree" branches="inline" label="{{ __('larena-layout::site.documentation.sections') }}">@include('larena-layout::site.documentation.tree', ['items' => $docs['tree']])</sf-menu>
{{-- On a phone sf-menu folds the tree into its «Меню» button. Until its code arrives the tree would stand as a long list and
     the article would jump up when it folds (T-045), so this script keeps the button's own box for it: the Framework's
     control height, its touch height under a finger. Without the script the list stands as it is; a menu that never
     draws gives the list back.
     TEMPORARY: it repeats the Framework's own sizes until the Framework holds this place itself; then it goes. Root's
     SiteDocumentationTemplatesTest fails when those sizes change in a delivery. --}}
@if ($docs['tree'] !== [])
<script>
(() => {
    const menu = document.currentScript.previousElementSibling;
    if (!matchMedia('(max-width: 43.99rem)').matches || menu.matches(':defined')) { return; }
    const height = matchMedia('(pointer: coarse) and (not (any-pointer: fine))').matches ? 'max(var(--sf-hit--touch), var(--sf-ui-1--control-height))' : 'var(--sf-ui-1--control-height)';
    menu.style.cssText = 'display: block; block-size: ' + height + '; overflow: hidden; visibility: hidden';
    const drawn = new MutationObserver(() => { if (menu.querySelector('[data-sf-menu-owned]')) { free(); } });
    const free = () => { drawn.disconnect(); menu.removeAttribute('style'); };
    drawn.observe(menu, {childList: true, subtree: true});
    window.addEventListener('load', () => setTimeout(free, 3000), {once: true});
})();
</script>
@endif
@endif
