{{-- The reading settings of a documentation (owner 2026-12-04, «как у Docara»): the Framework's sf-settings opened by the
     header's button, each choice applied by the Framework itself and kept by it in this browser: the theme (SF.Loader
     setTheme, its cookie), the font size (SF.displaySettings, data-sf-text-scale) and the reading mode, which leaves the
     article alone: the documentation's menu and «На этой странице» step aside (kept here under larena-docs-reading). The
     values the panel opens with are read before it upgrades. --}}
<sf-settings for="larena-docs-settings" look="drill" size="1" label="{{ __('larena-layout::site.documentation.settings.label') }}" data-larena-docs-settings>
    <script type="application/json" data-sf-settings>{!! json_encode(['items' => [
        ['id' => 'theme', 'type' => 'choice', 'text' => __('larena-layout::site.documentation.settings.theme'), 'icon' => 'contrast', 'value' => 'system', 'options' => [
            ['id' => 'system', 'text' => __('larena-layout::site.documentation.settings.theme_system'), 'icon' => 'computer'],
            ['id' => 'light', 'text' => __('larena-layout::site.documentation.settings.theme_light'), 'icon' => 'light_mode'],
            ['id' => 'dark', 'text' => __('larena-layout::site.documentation.settings.theme_dark'), 'icon' => 'dark_mode'],
        ]],
        ['id' => 'text', 'type' => 'choice', 'text' => __('larena-layout::site.documentation.settings.text'), 'icon' => 'format_size', 'value' => '100', 'options' => [
            ['id' => '100', 'text' => __('larena-layout::site.documentation.settings.text_normal')],
            ['id' => '125', 'text' => __('larena-layout::site.documentation.settings.text_large')],
            ['id' => '150', 'text' => __('larena-layout::site.documentation.settings.text_larger')],
        ]],
        ['id' => 'reading', 'type' => 'switch', 'text' => __('larena-layout::site.documentation.settings.reading'), 'icon' => 'chrome_reader_mode', 'value' => false],
    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
</sf-settings>
<script>
(() => {
    const panel = document.currentScript.previousElementSibling;
    const data = panel.querySelector('script[data-sf-settings]');
    const regions = panel.closest('[data-larena-docs]');
    const READING = 'larena-docs-reading';
    const stored = (read) => { try { return read(); } catch (error) { return null; } };
    // The reading mode: the menu and «На этой странице» leave the grid (their placement goes with them), the article stays.
    const reading = (on) => {
        for (const side of regions.querySelectorAll('[data-larena-docs-side]')) {
            side.hidden = on;
            if (side.dataset.larenaDocsSide === 'region') {
                if (on) { side.removeAttribute('data-sf-region-placement'); } else { side.setAttribute('data-sf-region-placement', 'start'); }
            }
        }
    };
    // The values the panel opens with: the Framework's theme cookie, its display settings, the reading mode.
    const theme = (document.cookie.match(/(?:^|;\s*)sf-theme=([^;]*)/) || [])[1] || 'system';
    const display = stored(() => JSON.parse(localStorage.getItem('sf-display-settings') || 'null')) || {};
    const scale = String(display.textScale ?? (document.documentElement.getAttribute('data-sf-text-scale') || 100));
    const on = stored(() => localStorage.getItem(READING)) === '1';
    const items = JSON.parse(data.textContent).items.map((item) => ({...item,
        value: item.id === 'theme' ? (['system', 'light', 'dark'].includes(theme) ? theme : 'system')
            : item.id === 'text' ? (['100', '125', '150'].includes(scale) ? scale : '100') : on}));
    data.textContent = JSON.stringify({items});
    // Applied now, before the first paint, and again once the page has loaded: the Framework draws its regions anew then.
    let current = on;
    reading(current);
    window.addEventListener('load', () => reading(current), {once: true});
    panel.addEventListener('sf-settings-changed', (event) => {
        const {id, value} = event.detail || {};
        if (id === 'theme') { window.SF?.Loader?.setTheme?.(value); }
        if (id === 'text' && window.SF?.displaySettings) { window.SF.displaySettings.write({...window.SF.displaySettings.read(), textScale: Number(value)}); }
        if (id === 'reading') {
            current = value === true;
            reading(current);
            stored(() => (value === true ? localStorage.setItem(READING, '1') : localStorage.removeItem(READING)));
        }
    });
})();
</script>
