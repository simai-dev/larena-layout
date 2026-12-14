<?php

declare(strict_types=1);

use Larena\Layout\StructuredContent\DocumentHtml;
use Larena\Layout\StructuredContent\MediaAddresses;
use Larena\Layout\StructuredContent\TypeRegistry;

/**
 * A page of the block editor (profile ui-layout) drawn on the server: the layout types and their parameters as
 * classes of the Framework, the page inside a host's own page, and media references through the host.
 *
 * TEMPORARY: these are Layout's own cases for the layout profile. The SIMAI Framework ships no conformance kit for
 * ui-layout (kit 4.0.0 does not carry that profile either); the expected markup here is what the Framework's own
 * tests expect of SF.Composition.render at the pinned revision (tests/composition-blocks.contract.test.mjs, see
 * tests/Fixtures/structured-content-conformance/PIN.json), copied by hand. Removed when a conformance kit of the
 * layout profile appears in the Framework's delivery: that kit then replaces these cases.
 */
function runEditorPageRendererTest(): void
{
    $html = new DocumentHtml();
    $page = static fn (array $nodes): array => ['schema' => 'simai.composition.document', 'schema_version' => 1, 'id' => 'page',
        'profile' => 'ui-layout', 'locale' => 'en', 'root' => ['id' => 'root', 'type' => 'layout.page', 'slots' => ['default' => $nodes]]];
    $text = static fn (string $value, array $marks = []): array => $marks === [] ? ['type' => 'text', 'value' => $value] : ['type' => 'text', 'value' => $value, 'marks' => $marks];
    $p = static fn (string $id, string $value): array => ['id' => $id, 'type' => 'content.paragraph', 'data' => ['content' => [['type' => 'text', 'value' => $value]]]];
    $drawn = static function (array $document, bool $embedded = false, ?MediaAddresses $media = null) use ($html): string {
        $answer = $html->of($document, $embedded, $media);
        assert(DocumentHtml::refusals($answer->diagnostics) === [], json_encode($answer->diagnostics));

        return $answer->html;
    };
    $codes = static fn (array $document): array => array_column($html->of($document)->diagnostics, 'code');
    $has = static function (string $markup, string ...$parts): void {
        foreach ($parts as $part) {
            assert(str_contains($markup, $part), $part.' in '.$markup);
        }
    };

    // The types come from the delivery's contract files, read as they are.
    $registry = TypeRegistry::builtIn();
    foreach (['layout.page', 'layout.section', 'layout.area', 'layout.columns', 'layout.container', 'layout.grid', 'layout.spacer',
        'content.paragraph', 'content.media', 'content.signatures', 'content.foreign'] as $type) {
        assert($registry->manifest($type) !== null, $type);
    }
    assert($registry->manifest('larena.unknown-block') === null);
    $copy = dirname(__DIR__, 2).'/resources/structured-content';
    assert(TypeRegistry::fromContracts($copy)->manifest('layout.section') == $registry->manifest('layout.section'));
    $refused = false;
    try {
        TypeRegistry::fromContracts($copy.'/no-such-directory');
    } catch (RuntimeException) {
        $refused = true;
    }
    assert($refused, 'a directory without the contract files is refused');

    // The page the editor itself makes: a section of the page's width with one text area, empty and typed in.
    $empty = $page([['id' => 's1', 'type' => 'layout.section', 'props' => ['width' => 'normal'], 'slots' => ['default' => [
        ['id' => 'a1', 'type' => 'layout.area', 'slots' => ['default' => []]],
    ]]]]);
    assert($drawn($empty) === '<main data-sf-composition-id="root"><section class="p-y-8" data-sf-composition-id="s1">'
        .'<div class="container m-inline-auto" data-sf-composition-part="frame"><div class="flex flex-col gap-y-3" data-sf-composition-part="content">'
        .'<div data-sf-composition-area="" data-sf-composition-id="a1"></div></div></div></section></main>', $drawn($empty));
    $typed = $empty;
    $typed['root']['slots']['default'][0]['slots']['default'][0]['slots']['default'] = [$p('p1', 'Typed in the editor')];
    $has($drawn($typed), '<div data-sf-composition-area="" data-sf-composition-id="a1"><p data-sf-composition-id="p1">Typed in the editor</p></div>');
    // A page with nothing on it at all.
    assert($drawn($page([])) === '<main data-sf-composition-id="root"></main>');

    // Inside a host's page: no second main landmark, no document shell.
    $embedded = $drawn($typed, true);
    assert(str_starts_with($embedded, '<div data-sf-composition-landmark="main" data-sf-composition-id="root"><section class="p-y-8"') && str_ends_with($embedded, '</section></div>'), $embedded);
    foreach (['<main', '</main>', '<html', '<body', '<head'] as $shell) {
        assert(! str_contains($embedded, $shell), $shell);
    }

    // A section's width: the default, the reading width, the wide one, the full one.
    $section = static fn (array $props): array => $page([['id' => 's', 'type' => 'layout.section', 'props' => $props, 'slots' => ['default' => [$p('p', 'Hi')]]]]);
    assert($drawn($section([])) === '<main data-sf-composition-id="root"><section class="p-y-8" data-sf-composition-id="s"><div class="container m-inline-auto" data-sf-composition-part="frame">'
        .'<div class="flex flex-col gap-y-3" data-sf-composition-part="content"><p data-sf-composition-id="p">Hi</p></div></div></section></main>', $drawn($section([])));
    $has($drawn($section(['width' => 'narrow'])), '<div class="flex flex-col gap-y-3 measure m-inline-auto" data-sf-composition-part="content">');
    $has($drawn($section(['width' => 'wide'])), '<section class="p-y-8 max-container-7" data-sf-composition-id="s">');
    $has($drawn($section(['width' => 'wide', 'padding_y' => 2])), '<section class="p-y-2 max-container-7"');
    $has($drawn($section(['width' => 'full'])), '<section class="p-y-8" data-sf-composition-id="s"><p data-sf-composition-id="p">Hi</p></section>');
    $has($drawn($section(['width' => 'full', 'padding_y' => 0])), '<section class="p-y-0" data-sf-composition-id="s"><p data-sf-composition-id="p">Hi</p></section>');
    $has($drawn($section(['padding_y' => ['xs' => 4, 'lg' => 8]])), '<section class="p-y-4 lg:p-y-8"');
    // Every parameter set of a section at once, each as the Framework's ready classes.
    $has($drawn($section(['background' => 'container', 'padding_y' => ['xs' => 4, 'md' => 8], 'width' => 'normal', 'columns' => ['md' => 2, 'lg' => 3],
        'gap' => 4, 'align' => ['md' => 'center'], 'breakout' => true, 'hidden' => ['xl' => true]])),
        '<section class="md:text-center bg-surface-container container-breakout block xl:hidden p-y-4 md:p-y-8" data-sf-composition-id="s">'
        .'<div class="container m-inline-auto" data-sf-composition-part="frame"><div class="grid grid-col-1 md:grid-col-2 lg:grid-col-3 gap-4" data-sf-composition-part="content">');
    // A value outside the parameter's list, a screen the Framework does not know.
    assert($codes($section(['width' => 'enormous'])) !== [] && $html->of($section(['width' => 'enormous']))->html === '');
    assert(in_array('breakpoint_unknown', $codes($section(['padding_y' => ['tablet' => 2]])), true));

    // Columns: a count for each screen, and a plain count.
    $columns = static fn (array $props): array => $page([['id' => 'c', 'type' => 'layout.columns', 'props' => $props, 'slots' => ['columns' => [$p('c1', 'One'), $p('c2', 'Two')]]]]);
    $has($drawn($columns(['columns' => ['xs' => 1, 'md' => 2]])), '<div class="sf-composition-columns grid gap-4 grid-col-1 md:grid-col-2" data-sf-composition-id="c">', 'One', 'Two');
    $has($drawn($columns(['columns' => ['xs' => 1, 'md' => 2, 'lg' => 3], 'gap' => ['xs' => 2, 'md' => 4]])),
        '<div class="sf-composition-columns grid grid-col-1 md:grid-col-2 lg:grid-col-3 gap-2 md:gap-4" data-sf-composition-id="c">');
    $has($drawn($columns(['columns' => 2])), '<div class="sf-composition-columns grid gap-4 grid-col-2" data-sf-composition-id="c" data-composition-columns="2">');
    assert(in_array('schema_maximum', $codes($columns(['columns' => ['md' => 13]])), true));
    assert(in_array('breakpoint_unknown', $codes($columns(['columns' => ['tablet' => 2]])), true));

    // A text area's own parameters; a section is not put into a text area.
    $has($drawn($page([['id' => 'a', 'type' => 'layout.area', 'props' => ['padding' => ['xs' => 2, 'lg' => 4], 'hidden' => ['md' => true, 'lg' => false]], 'slots' => ['default' => [$p('p', 'Text.')]]]])),
        '<main data-sf-composition-id="root"><div class="block md:hidden lg:block p-2 lg:p-4" data-sf-composition-area="" data-sf-composition-id="a"><p data-sf-composition-id="p">Text.</p></div></main>');
    assert(in_array('slot_child_category_forbidden', $codes($page([['id' => 'a', 'type' => 'layout.area', 'slots' => ['default' => [
        ['id' => 's', 'type' => 'layout.section', 'slots' => ['default' => []]]]]]])), true));

    // A container, a grid and a spacer inside a section.
    $inside = $drawn($page([['id' => 's', 'type' => 'layout.section', 'slots' => ['default' => [
        ['id' => 'c', 'type' => 'layout.container', 'slots' => ['default' => [$p('cp', 'Narrow')]]],
        ['id' => 'g', 'type' => 'layout.grid', 'slots' => ['default' => [$p('g1', 'First'), $p('g2', 'Second')]]],
        ['id' => 'sp', 'type' => 'layout.spacer'],
    ]]]]));
    $has($inside, '<div data-sf-composition-id="c"><div class="container m-inline-auto container-flush" data-sf-composition-part="frame"><div class="flex flex-col gap-y-3 measure m-inline-auto" data-sf-composition-part="content">',
        '<div data-sf-composition-id="g"><div class="grid grid-col-3 gap-5" data-sf-composition-part="content"><div class="min-w-0">',
        '<div class="p-top-6" aria-hidden="true" data-sf-composition-id="sp"></div>');

    // A text page: every content block of the editor on one page.
    $all = $page([['id' => 's', 'type' => 'layout.section', 'props' => ['width' => 'narrow'], 'slots' => ['default' => [['id' => 'a', 'type' => 'layout.area', 'slots' => ['default' => [
        ['id' => 'h', 'type' => 'content.heading', 'data' => ['level' => 2, 'content' => [$text('Heading')]], 'props' => ['align' => 'center']],
        ['id' => 'p', 'type' => 'content.paragraph', 'data' => ['content' => [$text('Bold', ['strong']), ['type' => 'break'], $text('struck', ['strike']),
            ['type' => 'link', 'href' => '/about', 'children' => [$text('a link')]], ['type' => 'field', 'ref' => 'who', 'value' => 'Filled <in>'], ['type' => 'field', 'ref' => 'when']]]],
        ['id' => 'l', 'type' => 'content.list', 'props' => ['ordered' => true], 'slots' => ['items' => [['id' => 'l1', 'type' => 'content.list-item', 'data' => ['content' => [$text('An item')]]]]]],
        ['id' => 'q', 'type' => 'content.quote', 'slots' => ['default' => [$p('qp', 'A quote')]]],
        ['id' => 'c', 'type' => 'content.code', 'data' => ['code' => 'echo "<b>";']],
        ['id' => 't', 'type' => 'content.table', 'data' => ['rows' => [[[$text('A')], [$text('B')]], [[$text('1')], [$text('2')]]]], 'props' => ['align' => ['start', 'end'], 'header' => 'row']],
        ['id' => 'f', 'type' => 'content.figure', 'data' => ['src' => 'https://example.test/a.png', 'alt' => 'A picture', 'caption' => [$text('Its caption')]]],
        ['id' => 'm', 'type' => 'content.media', 'data' => ['src' => 'https://example.test/b.png', 'alt' => 'Beside'], 'slots' => ['default' => [$p('mp', 'Next to it')]]],
        ['id' => 'al', 'type' => 'content.alert', 'data' => ['title' => [$text('Mind')]], 'slots' => ['default' => [$p('alp', 'An alert')]]],
        ['id' => 'ca', 'type' => 'content.card', 'data' => ['title' => [$text('A card')]], 'slots' => ['default' => [$p('cap', 'In a card')]]],
        ['id' => 'de', 'type' => 'content.details', 'data' => ['summary' => [$text('More')]], 'slots' => ['default' => [$p('dep', 'Opened')]]],
        ['id' => 'ta', 'type' => 'content.tabs', 'slots' => ['tabs' => [['id' => 'ta1', 'type' => 'content.tab', 'data' => ['label' => 'Tab'], 'slots' => ['default' => [$p('tap', 'On a tab')]]]]]],
        ['id' => 'st', 'type' => 'content.steps', 'slots' => ['steps' => [['id' => 'st1', 'type' => 'content.step', 'data' => ['title' => [$text('Step')]], 'slots' => ['default' => [$p('stp', 'In a step')]]]]]],
        ['id' => 'fi', 'type' => 'content.file', 'data' => ['href' => 'https://example.test/price.pdf', 'label' => 'The price list', 'mime' => 'application/pdf', 'size' => 2048]],
        ['id' => 'x', 'type' => 'content.html', 'data' => ['markup' => '<p onclick="a()">Stored words</p><script>b()</script>']],
        ['id' => 'di', 'type' => 'content.divider'],
    ]]]]]]]);
    $answer = $html->of($all, true);
    assert(DocumentHtml::refusals($answer->diagnostics) === [], json_encode($answer->diagnostics));
    $has($answer->html, 'Heading</h2>', 'text-center', '<strong>Bold</strong>', '<br>', '<s>struck</s>', '<a href="/about">a link</a>',
        '<span data-sf-field="who">Filled &lt;in&gt;</span>', 'data-sf-field="when" data-sf-field-missing=""', '<li data-sf-composition-id="l1">An item</li>',
        '<blockquote data-sf-composition-id="q">', 'echo &quot;&lt;b&gt;&quot;;', '<table class="table">', 'text-end', '<img src="https://example.test/a.png" alt="A picture"',
        'Its caption', 'https://example.test/b.png', 'Next to it', 'An alert', 'A card', 'In a card', 'More', 'Opened', 'On a tab', 'In a step', 'The price list',
        'Stored words', 'measure m-inline-auto');
    foreach (['<script', 'onclick', 'style="', '<main'] as $gone) {
        assert(! str_contains($answer->html, $gone), $gone);
    }
    assert($answer->assets !== [] && in_array('component/figure', $answer->assets, true) && in_array('utility/table-frame', $answer->assets, true));

    // A media reference is drawn from the address the host gives for the reader; a file the host does not show
    // keeps its place with no address, and the page is drawn all the same.
    $host = new class implements MediaAddresses {
        /** @var list<array{string, string}> */
        public array $asked = [];

        public function address(string $reference, string $field): ?string
        {
            $this->asked[] = [$reference, $field];

            return ['media:7' => '/files/7/door.png', 'media:8' => '/files/8/prices.pdf', 'media:66' => 'javascript:alert(1)'][$reference] ?? null;
        }
    };
    $media = static fn (string $picture, string $file): array => $page([
        ['id' => 'm', 'type' => 'content.media', 'data' => ['src' => $picture, 'alt' => 'The front door']],
        ['id' => 'f', 'type' => 'content.file', 'data' => ['href' => $file, 'label' => 'The price list']],
        $p('p', 'Around the picture'),
    ]);
    $open = $html->of($media('media:7', 'media:8'), true, $host);
    assert($open->diagnostics === [], json_encode($open->diagnostics));
    $has($open->html, '<img src="/files/7/door.png" alt="The front door"', 'href="/files/8/prices.pdf"', 'Around the picture');
    assert(! str_contains($open->html, 'media:7') && ! str_contains($open->html, 'media:8'));
    assert($host->asked === [['media:7', 'src'], ['media:8', 'href']], json_encode($host->asked));

    $closed = $html->of($media('media:9', 'media:10'), true, $host);
    assert(array_values(array_unique(array_column($closed->diagnostics, 'code'))) === ['media_unresolved'], json_encode($closed->diagnostics));
    assert(DocumentHtml::refusals($closed->diagnostics) === []);
    $has($closed->html, 'data-sf-media-unresolved="media:9"', 'Around the picture', 'The price list');
    foreach (['<img', 'href=', '/files/'] as $told) {
        assert(! str_contains($closed->html, $told), $told.' in '.$closed->html);
    }
    // Without a host no reference has an address.
    $alone = $html->of($media('media:7', 'media:8'), true);
    assert(DocumentHtml::refusals($alone->diagnostics) === [] && ! str_contains($alone->html, '<img') && str_contains($alone->html, 'Around the picture'));
    // An address the host gives is held to the Document's URL rule like any other: the page is refused.
    $unsafe = $html->of($media('media:66', 'media:8'), true, $host);
    assert($unsafe->html === '' && in_array('unsafe_url', array_column($unsafe->diagnostics, 'code'), true));
    // What only looks like a reference is no reference and no address.
    assert(! str_contains($html->of($media('media:7 onerror=x', 'media:8'), true, $host)->html, '/files/7/'));

    // A block of another editor kept in the Document is not shown, and the page is whole without it.
    $kept = $html->of($page([$p('p', 'Shown'), ['id' => 'k', 'type' => 'content.foreign', 'data' => ['source' => 'markdown', 'raw' => 'Kept words']]]), true);
    assert(DocumentHtml::refusals($kept->diagnostics) === [], json_encode($kept->diagnostics));
    assert(str_contains($kept->html, 'Shown') && ! str_contains($kept->html, 'Kept words') && in_array('preserved_not_shown', array_column($kept->notices, 'code'), true));

    // A type the renderer does not know, and one it knows and cannot draw on a server, refuse the page whole.
    $unknown = $html->of($page([$p('ok', 'A paragraph'), ['id' => 'u', 'type' => 'larena.unknown-block']]), true);
    assert($unknown->html === '' && $unknown->assets === [] && in_array('type_unknown', array_column($unknown->diagnostics, 'code'), true));
    $form = $html->of($page([$p('ok', 'A paragraph'), ['id' => 'b', 'type' => 'element.button', 'data' => ['text' => 'Press']]]), true);
    assert($form->html === '' && $form->diagnostics !== []);

    // An author's own classes (simai.composition:modifiers) are not printed: a server cannot check a class against
    // the delivery's rules, as a browser without the rules does not print it. The page is drawn, each class is a notice.
    $own = $page([['id' => 'p', 'type' => 'content.paragraph', 'data' => ['content' => [$text('Own classes')]],
        'extensions' => ['simai.composition:modifiers' => ['utilities' => ['my-own-class', 'p-y-8', 'my-own-class']]]]]);
    $ownDrawn = $html->of($own, true);
    assert(DocumentHtml::refusals($ownDrawn->diagnostics) === [], json_encode($ownDrawn->diagnostics));
    assert(str_contains($ownDrawn->html, '<p data-sf-composition-id="p">Own classes</p>'), $ownDrawn->html);
    assert(! str_contains($ownDrawn->html, 'my-own-class') && ! str_contains($ownDrawn->html, 'p-y-8') && ! str_contains($ownDrawn->html, 'class='));
    $left = array_values(array_filter($ownDrawn->notices, static fn (array $notice): bool => $notice['code'] === 'modifier_rules_unavailable'));
    assert(count($left) === 2 && $left[0]['path'] === 'node:p' && str_contains($left[0]['message'], 'my-own-class') && str_contains($left[1]['message'], 'p-y-8'), json_encode($ownDrawn->notices));
    assert($html->notShown($own) === [], 'a class left out does not hold a publication back');

    // Before a page is put out: what would keep it from being shown, each with the block's name as the editor shows it.
    assert($html->notShown($typed) === [] && $html->notShown($all, 'ru') === [] && $html->notShown($media('media:9', 'media:10')) === []);
    $withButton = $page([['id' => 's', 'type' => 'layout.section', 'slots' => ['default' => [['id' => 'a', 'type' => 'layout.area', 'slots' => ['default' => [
        $p('ok', 'A paragraph'), ['id' => 'b', 'type' => 'element.button', 'data' => ['text' => 'Press']], ['id' => 'f', 'type' => 'form.input', 'data' => ['name' => 'mail']],
    ]]]]]]]);
    $kept = $html->notShown($withButton, 'ru');
    $byNode = array_column($kept, null, 'node');
    assert(($byNode['b']['type'] ?? null) === 'element.button' && $byNode['b']['block'] === 'Кнопка', json_encode($kept, JSON_UNESCAPED_UNICODE));
    assert(($byNode['f']['type'] ?? null) === 'form.input' && $byNode['f']['block'] === 'Поле', json_encode($kept, JSON_UNESCAPED_UNICODE));
    assert(array_column($html->notShown($withButton, 'en'), 'block', 'node')['b'] === 'Button');
    assert(array_column($html->notShown($withButton, 'de'), 'block', 'node')['b'] === 'Button', 'a language the editor has no words in reads English');
    // A type the editor's catalogue does not name is named by its type id; what is no Document names no block.
    $unnamed = $html->notShown($page([['id' => 'u', 'type' => 'larena.unknown-block']]), 'ru');
    assert($unnamed !== [] && $unnamed[0]['node'] === 'u' && $unnamed[0]['type'] === 'larena.unknown-block' && $unnamed[0]['block'] === 'larena.unknown-block', json_encode($unnamed));
    $none = $html->notShown([], 'ru');
    assert($none !== [] && $none[0]['node'] === '' && $none[0]['block'] === '');
    assert($registry->label('element.button', 'ru') === 'Кнопка' && $registry->label('layout.scope', 'ru') === 'layout.scope');

    echo "EditorPageRendererTest passed.\n";
}

runEditorPageRendererTest();
