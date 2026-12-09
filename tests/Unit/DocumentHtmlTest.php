<?php

declare(strict_types=1);

use Larena\Layout\StructuredContent\DocumentHtml;
use Larena\Layout\StructuredContent\Renderer;

/**
 * DocumentHtml: a stored Composition Document (a PHP array out of its JSON) drawn by the Renderer for a host's page.
 * It is drawn whole or not at all; a text is escaped, an address the Document's URL rule refuses draws nothing, a
 * content.html node is cleaned to the html@1 subset; an empty object of a stored Document is read as an object.
 */
function runDocumentHtmlTest(): void
{
    $html = new DocumentHtml();
    $page = static fn (array $nodes, string $profile = 'ui-layout', string $root = 'layout.page'): array => ['schema' => 'simai.composition.document', 'schema_version' => 1,
        'id' => 'page', 'profile' => $profile, 'locale' => 'ru', 'root' => ['id' => 'root', 'type' => $root, 'slots' => ['default' => $nodes]]];
    $text = static fn (string $value): array => ['type' => 'text', 'value' => $value];

    // A text page: headings, paragraphs with a link, a list, a quote, code, a table, a figure.
    $document = $page([
        ['id' => 'h', 'type' => 'content.heading', 'data' => ['level' => 2, 'content' => [$text('Заголовок')]]],
        ['id' => 'p', 'type' => 'content.paragraph', 'data' => ['content' => [$text('Текст со '), ['type' => 'link', 'href' => '/about', 'children' => [$text('ссылкой')]]]]],
        ['id' => 'l', 'type' => 'content.list', 'props' => ['ordered' => true], 'slots' => ['items' => [
            ['id' => 'l1', 'type' => 'content.list-item', 'data' => ['content' => [$text('Первый')]]],
        ]]],
        ['id' => 'q', 'type' => 'content.quote', 'slots' => ['default' => [['id' => 'qp', 'type' => 'content.paragraph', 'data' => ['content' => [$text('Цитата')]]]]]],
        ['id' => 'c', 'type' => 'content.code', 'data' => ['code' => 'echo "<b>";']],
        ['id' => 't', 'type' => 'content.table', 'data' => ['rows' => [[[$text('А')], [$text('Б')]], [[$text('1')], [$text('2')]]]]],
        ['id' => 'f', 'type' => 'content.figure', 'data' => ['src' => 'https://example.test/a.png', 'alt' => 'Картинка']],
    ]);
    $drawn = $html->of($document);
    assert($drawn->diagnostics === [], json_encode($drawn->diagnostics));
    // The same markup as the Renderer gives the Document read by JavaScript's rules.
    $direct = (new Renderer())->render(json_decode((string) json_encode($document, JSON_THROW_ON_ERROR), false, 64, JSON_THROW_ON_ERROR));
    assert($direct->diagnostics === [] && $drawn->html === $direct->html && $drawn->assets === $direct->assets);
    foreach (['<h2 data-sf-composition-id="h">Заголовок</h2>', '<a href="/about">ссылкой</a>', '<ol data-sf-composition-id="l"><li data-sf-composition-id="l1">Первый</li></ol>',
        '<blockquote data-sf-composition-id="q">', 'echo &quot;&lt;b&gt;&quot;;', '<table class="table">', '<img src="https://example.test/a.png" alt="Картинка"'] as $part) {
        assert(str_contains($drawn->html, $part), $part . ' in ' . $drawn->html);
    }

    // A stored Document's empty objects (data, props, slots, extensions) are objects, its empty lists are lists.
    $empty = $page([['id' => 'p', 'type' => 'content.paragraph', 'data' => ['content' => []], 'props' => [], 'extensions' => []],
        ['id' => 'd', 'type' => 'content.divider', 'data' => [], 'props' => [], 'slots' => []]]);
    $empty['extensions'] = [];
    $objects = DocumentHtml::objects($empty);
    assert($objects->extensions instanceof stdClass && $objects->root->slots instanceof stdClass && is_array($objects->root->slots->default));
    assert($objects->root->slots->default[0]->props instanceof stdClass && $objects->root->slots->default[0]->data->content === []);
    assert($objects->root->slots->default[1]->data instanceof stdClass && $objects->root->slots->default[1]->slots instanceof stdClass);
    $drawnEmpty = $html->of($empty);
    assert($drawnEmpty->diagnostics === [] && str_contains($drawnEmpty->html, '<p data-sf-composition-id="p"></p>'), json_encode($drawnEmpty->diagnostics));

    // Every text is escaped: a Document's words are never markup.
    $escaped = $html->of($page([['id' => 'p', 'type' => 'content.paragraph', 'data' => ['content' => [$text('<script>alert(1)</script><img src=x onerror=alert(2)>')]]],
        ['id' => 'x"><script>', 'type' => 'content.divider']]));
    // The second node's id is not an id: the Document is refused whole.
    assert($escaped->html === '' && $escaped->assets === [] && in_array('node_id_invalid', array_column($escaped->diagnostics, 'code'), true));
    $escaped = $html->of($page([['id' => 'p', 'type' => 'content.paragraph', 'data' => ['content' => [$text('<script>alert(1)</script><img src=x onerror=alert(2)>')]]]]));
    assert($escaped->diagnostics === [] && ! str_contains($escaped->html, '<script') && ! str_contains($escaped->html, '<img')
        && str_contains($escaped->html, '&lt;script&gt;alert(1)&lt;/script&gt;'));

    // An address the Document's URL rule refuses (a link, a picture, a file): nothing is drawn, the diagnostic names it.
    foreach ([
        ['id' => 'p', 'type' => 'content.paragraph', 'data' => ['content' => [['type' => 'link', 'href' => 'javascript:alert(1)', 'children' => [$text('x')]]]]],
        ['id' => 'f', 'type' => 'content.figure', 'data' => ['src' => 'data:text/html,<script>1</script>', 'alt' => '']],
        ['id' => 'd', 'type' => 'content.file', 'data' => ['href' => 'vbscript:x']],
    ] as $unsafe) {
        $refused = $html->of($page([['id' => 'ok', 'type' => 'content.paragraph', 'data' => ['content' => [$text('Безобидный абзац')]]], $unsafe]));
        assert($refused->html === '' && in_array('unsafe_url', array_column($refused->diagnostics, 'code'), true), json_encode($refused->diagnostics));
    }

    // Stored markup (content.html) is cleaned to the html@1 subset: no script, no handler, no frame survives.
    $cleaned = $html->of($page([['id' => 'raw', 'type' => 'content.html', 'data' => ['markup' => '<p onclick="a()">Слова</p><script>b()</script><iframe src="https://evil.test"></iframe>']]]));
    assert($cleaned->diagnostics === [] && str_contains($cleaned->html, 'Слова'), json_encode($cleaned->diagnostics));
    foreach (['<script', 'onclick', '<iframe', 'evil.test'] as $gone) {
        assert(! str_contains($cleaned->html, $gone), $gone);
    }

    // A key no Document has (a class, a script of its own) refuses the Document: nothing of it is printed.
    $forbidden = $page([['id' => 'p', 'type' => 'content.paragraph', 'data' => ['content' => [$text('x')]], 'props' => ['class' => 'evil', 'style' => 'x']]]);
    assert($html->of($forbidden)->html === '' && $html->of($forbidden)->diagnostics !== []);

    // A type the Renderer does not draw refuses the Document whole: no page drawn in part.
    $unknown = $html->of($page([['id' => 'ok', 'type' => 'content.paragraph', 'data' => ['content' => [$text('Абзац')]]], ['id' => 'u', 'type' => 'larena.unknown-block']]));
    assert($unknown->html === '' && in_array('type_unknown', array_column($unknown->diagnostics, 'code'), true));

    // What is not a Document at all.
    assert($html->of([])->html === '' && $html->of([])->diagnostics !== []);
    assert($html->of(['root' => [['id' => 'a']]])->html === '');

    echo "DocumentHtmlTest passed.\n";
}

runDocumentHtmlTest();
