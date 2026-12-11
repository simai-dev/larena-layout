<?php

declare(strict_types=1);

use Larena\Layout\Blocks\BlockLibrary;
use Larena\Layout\Blocks\BlockRegistry;
use Larena\Layout\Contracts\BlockServerRenderer;
use Larena\Layout\Blocks\ServerBlock;
use Larena\Layout\StructuredContent\TypeRegistry;

/** The server drawing of the fixture's news block: never asked here, only named. */
final class BlockLibraryTestServer implements BlockServerRenderer
{
    public function render(ServerBlock $block): ?string
    {
        return null;
    }
}

/**
 * «Библиотека → Блоки» reads the registry: every built-in type and every declared block with its name, group, package,
 * form of data, view and server class; the declarations left out, taken apart.
 */
function runBlockLibraryTest(): void
{
    $fixtures = dirname(__DIR__).'/Fixtures';
    $blocks = new BlockRegistry();
    $blocks->declare('larena/library', $fixtures.'/block-library/library.yaml');
    $blocks->declare('larena/broken', $fixtures.'/program-blocks/broken.yaml');
    $blocks->declare('larena/missing', $fixtures.'/block-library/none.yaml');
    $library = new BlockLibrary($blocks);

    $rows = $library->rows('ru');
    $byType = array_column($rows, null, 'type');
    $builtIn = TypeRegistry::builtIn()->types();
    // The built-in types first, in the Framework's order; then the packages' blocks.
    assert(array_slice(array_column($rows, 'type'), 0, count($builtIn)) === $builtIn);
    assert(isset($byType['library.news'], $byType['library.menu'], $byType['library.card'], $byType['broken.fine']));
    assert(count($rows) === count($builtIn) + count($blocks->manifests()));

    // A built-in type: its editor name and group, no package, no data, drawn by the Framework itself.
    $paragraph = $byType['content.paragraph'];
    assert($paragraph['name'] === TypeRegistry::builtIn()->label('content.paragraph', 'ru') && $paragraph['package'] === '');
    assert($paragraph['group'] === 'text' && $paragraph['group_name'] !== '' && $paragraph['group_name'] !== 'text', json_encode($paragraph, JSON_UNESCAPED_UNICODE));
    assert($paragraph['form'] === 'none' && $paragraph['shapes'] === [] && $paragraph['element'] === '' && $paragraph['server'] === '');
    // A type the catalogue does not offer (an item of a list) has no group.
    assert($byType['content.list-item']['group'] === '' && $byType['content.list-item']['group_name'] === '');

    // The packages' blocks: words, package, view, server class, and the form of data each takes.
    $news = $byType['library.news'];
    assert($news['name'] === 'Новости' && $news['package'] === 'larena/library' && $news['element'] === 'sf-list-feed');
    assert($news['server'] === BlockLibraryTestServer::class && $news['group'] === 'data');
    // Two bindings: a list (cards) and one record (the section's title); the block is shown by the larger.
    assert($news['form'] === 'list' && $news['shapes'] === ['cards', 'section_title'], json_encode($news));
    assert($byType['library.menu']['form'] === 'tree' && $byType['library.menu']['server'] === '');
    // A package's own group is named by its namespace.
    assert($byType['library.menu']['group'] === 'library' && $byType['library.menu']['group_name'] === 'library');
    assert($byType['library.card']['form'] === 'record' && $byType['library.card']['element'] === 'sf-card');
    assert($library->rows('en')[array_search('library.news', array_column($rows, 'type'), true)]['name'] === 'News');

    // The forms of the Framework's data shapes.
    $shapes = TypeRegistry::builtIn()->dataShapes();
    $forms = array_map(BlockLibrary::form(...), $shapes);
    assert($forms === ['cards' => 'list', 'gallery' => 'list', 'item' => 'record', 'menu' => 'tree', 'pagination' => 'record', 'section_title' => 'record'], json_encode($forms));
    assert(BlockLibrary::form(null) === 'none');

    // The problems, taken apart: a file that cannot be read, a block that breaks a rule (with its detail).
    $problems = $library->problems();
    assert(count($problems) === count($blocks->problems()) && $problems !== []);
    $missing = array_values(array_filter($problems, static fn (array $p): bool => $p['package'] === 'larena/missing'));
    assert($missing === [['package' => 'larena/missing', 'type' => '', 'code' => 'blocks_unreadable', 'detail' => '', 'problem' => 'larena/missing:blocks_unreadable']], json_encode($missing));
    $broken = array_column(array_filter($problems, static fn (array $p): bool => $p['package'] === 'larena/broken'), null, 'type');
    assert(($broken['other.outside']['code'] ?? null) === 'type_not_in_namespace', json_encode($broken));
    assert(($broken['broken.no-word']['code'] ?? null) === 'word_missing' && $broken['broken.no-word']['detail'] === 'broken.missing');
    assert(($broken['broken.own-tag']['code'] ?? null) === 'renderer_not_framework_element' && $broken['broken.own-tag']['detail'] === '');
    foreach ($problems as $problem) {
        assert($problem['code'] !== '' && preg_match('/\A[a-z_]+\z/', $problem['code']) === 1, json_encode($problem));
    }
    // A package-wide problem with a detail and no type.
    $unknown = new BlockRegistry();
    $unknown->declare('larena/odd', $fixtures.'/program-blocks/unreadable.yaml');
    foreach ((new BlockLibrary($unknown))->problems() as $problem) {
        assert($problem['package'] === 'larena/odd' && $problem['code'] !== '', json_encode($problem));
    }

    // Contracts that cannot be read: the rows are still there, built-in groups unnamed.
    $blind = (new BlockLibrary($blocks, $fixtures.'/block-library'))->rows('ru');
    assert(count($blind) === count($rows) && array_column($blind, null, 'type')['content.paragraph']['group'] === '');
}

runBlockLibraryTest();
echo "BlockLibraryTest passed.\n";
