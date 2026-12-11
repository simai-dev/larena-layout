<?php

declare(strict_types=1);

use Larena\Layout\Blocks\BlockRegistry;
use Larena\Layout\Blocks\ContractSchema;
use Larena\Layout\Blocks\ServerBlock;
use Larena\Layout\Contracts\BlockServerRenderer;
use Larena\Layout\StructuredContent\TypeRegistry;

/** The server drawing of the fixture's product card: what it answers is set by the test. */
final class ProgramBlocksTestCard implements BlockServerRenderer
{
    public static string $mode = 'ok';

    public static ?ServerBlock $seen = null;

    public static int $calls = 0;

    public function render(ServerBlock $block): ?string
    {
        self::$seen = $block;
        self::$calls++;

        return match (self::$mode) {
            'ok' => '<'.$block->element.' data-layout="'.htmlspecialchars((string) ($block->props['layout'] ?? ''), ENT_QUOTES).'"><span>'.htmlspecialchars($block->locale).'</span></'.$block->element.'>',
            'own-markup' => '<div class="shop-card">x</div>',
            'none' => null,
            default => throw new RuntimeException('the shop is closed'),
        };
    }
}

/** The log a host gives: what was written, level, message and context. */
final class ProgramBlocksTestLog extends Psr\Log\AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<array-key, mixed>}> */
    public array $entries = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->entries[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }

    public function written(): int
    {
        return count($this->entries);
    }
}

/**
 * The block the server class was last given.
 *
 * @phpstan-impure
 */
function programBlocksTestSeen(): ServerBlock
{
    $seen = ProgramBlocksTestCard::$seen;
    assert($seen instanceof ServerBlock);

    return $seen;
}

/**
 * Program blocks: packages declare their blocks (blocks.yaml), Layout holds each to the pinned Framework's type
 * manifest schema and to Larena's rules, joins the valid ones to the built-in types and draws them on a page — as the
 * Framework draws a custom element, or by the owner's server class.
 */
function runProgramBlocksTest(): void
{
    $fixtures = dirname(__DIR__).'/Fixtures/program-blocks';
    $schemaFile = dirname(__DIR__, 2).'/resources/structured-content/composition-type-manifest.v1.schema.json';
    $schema = json_decode((string) file_get_contents($schemaFile), true, 512, JSON_THROW_ON_ERROR);

    // The schema reader agrees with the Framework on its own manifests: every built-in type passes the delivery's schema.
    $types = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/structured-content/composition-types.v1.json'), true, 512, JSON_THROW_ON_ERROR);
    assert(count($types['entries']) === 48);
    foreach ($types['entries'] as $manifest) {
        $found = ContractSchema::validate($manifest, $schema);
        assert($found === [], $manifest['type'].': '.json_encode($found));
    }
    // ... and refuses what the schema refuses: a missing field, a type name with a version-like or upper-case part,
    // an unknown renderer kind, a word key ($ref to stableKey), an unknown field.
    $paragraph = $types['entries'][array_search('content.paragraph', array_column($types['entries'], 'type'), true)];
    $codes = static fn (array $manifest): array => array_column(ContractSchema::validate($manifest, $schema), 'code');
    $without = $paragraph;
    unset($without['renderer']);
    assert(in_array('contract_required', $codes($without), true));
    assert(in_array('contract_pattern', $codes([...$paragraph, 'type' => 'Shop.Card']), true));
    assert(in_array('contract_enum', $codes([...$paragraph, 'renderer' => ['kind' => 'php', 'name' => 'x']]), true));
    assert(in_array('contract_pattern', $codes([...$paragraph, 'catalogue' => ['group' => 'data', 'label_key' => 'Not A Key']]), true));
    assert(in_array('contract_additional_property', $codes([...$paragraph, 'class' => 'x']), true));
    assert(in_array('contract_any_of', $codes(array_diff_key($paragraph, ['schema_version' => 1])), true));

    // The data shapes a binding may name are the delivery's own (composition-blocks data.shapes), each with its schema.
    $shapes = TypeRegistry::builtIn()->dataShapes();
    assert(array_keys($shapes) === ['cards', 'gallery', 'item', 'menu', 'pagination', 'section_title'], json_encode(array_keys($shapes)));
    assert(is_array($shapes['cards']['schema'] ?? null) && ($shapes['cards']['schema']['additionalProperties'] ?? null) === false);

    // A package's valid file: both blocks join the Framework's types, nothing is left out.
    $log = new ProgramBlocksTestLog();
    $blocks = new BlockRegistry(log: $log);
    $blocks->declare('larena/shop', $fixtures.'/shop.yaml');
    assert($blocks->problems() === [], json_encode($blocks->problems()));
    $registry = $blocks->types();
    assert($registry->manifest('shop.product-card') !== null && $registry->manifest('shop.promo') !== null);
    assert($registry->manifest('content.paragraph') !== null && count($registry->types()) === 50);
    assert(TypeRegistry::builtIn()->manifest('shop.promo') === null, 'the built-in registry is not changed');
    assert($blocks->owner('shop.product-card') === ['package' => 'larena/shop', 'server' => ProgramBlocksTestCard::class]);
    assert($blocks->owner('shop.promo') === ['package' => 'larena/shop', 'server' => null]);
    assert($registry->label('shop.product-card', 'ru') === 'Карточка товара' && $registry->label('shop.promo', 'de') === 'Promotion');
    assert($registry->label('content.paragraph', 'ru') === TypeRegistry::builtIn()->label('content.paragraph', 'ru'));
    assert($blocks->words()['ru']['shop.block.promo'] === 'Акция');
    // The editor's form: JSON objects where the Framework writes them, the manifest's own fields only.
    $manifests = $blocks->manifests();
    assert(array_keys($manifests) === ['shop.product-card', 'shop.promo']);
    $json = json_decode((string) json_encode($manifests['shop.product-card']), false, 64, JSON_THROW_ON_ERROR);
    assert($json->schema === 'simai.composition.type-manifest' && $json->schema_version === 1 && $json->type === 'shop.product-card');
    assert(str_contains((string) json_encode($manifests['shop.product-card']), '"slots":{}') && ! property_exists($json, 'server'));
    assert(ContractSchema::validate(json_decode((string) json_encode($manifests['shop.promo']), true), $schema) === []);

    $page = static fn (array $nodes, string $locale = 'ru'): array => ['schema' => 'simai.composition.document', 'schema_version' => 1, 'id' => 'page',
        'profile' => 'ui-layout', 'locale' => $locale, 'root' => ['id' => 'root', 'type' => 'layout.page', 'slots' => ['default' => $nodes]]];
    $paragraphNode = static fn (string $id, string $text): array => ['id' => $id, 'type' => 'content.paragraph', 'data' => ['content' => [['type' => 'text', 'value' => $text]]]];
    $documents = $blocks->documents();

    // A block without a server class is drawn as the Framework draws a custom element: its tag, props as attributes
    // (escaped), its slots inside.
    $drawn = $documents->of($page([['id' => 'promo', 'type' => 'shop.promo', 'props' => ['tone' => 'accent'], 'slots' => ['default' => [$paragraphNode('p', 'Скидка "<10%>"')]]]]), true);
    assert($drawn->diagnostics === [], json_encode($drawn->diagnostics));
    assert(str_contains($drawn->html, '<sf-alert-bar tone="accent"><p data-sf-composition-id="p">Скидка &quot;&lt;10%&gt;&quot;</p></sf-alert-bar>'), $drawn->html);

    // A block with a server class: the class draws it, with the node, its slots and the page's language.
    ProgramBlocksTestCard::$mode = 'ok';
    $card = ['id' => 'card', 'type' => 'shop.product-card', 'props' => ['layout' => 'column', 'limit' => 3]];
    $drawn = $documents->of($page([$card], 'en'), true);
    assert($drawn->diagnostics === [] && str_contains($drawn->html, '<sf-list-feed data-layout="column"><span>en</span></sf-list-feed>'), $drawn->html);
    $seen = ProgramBlocksTestCard::$seen;
    assert($seen instanceof ServerBlock && $seen->type === 'shop.product-card' && $seen->id === 'card' && $seen->element === 'sf-list-feed');
    assert($seen->props === ['layout' => 'column', 'limit' => 3] && $seen->data === [] && $seen->embedded === true);
    assert(programBlocksTestSeen()->bindings === [] && programBlocksTestSeen()->states === [], 'no reader of data: no data');

    // A block with data: the host's reader (SourcePort::drawing()) is asked for each binding to a target the block
    // declares, with the node's settings for it and the shape; the class gets the data and the state. A runtime
    // binding (owner section) and a target the block does not declare are not asked; a reader that throws is the
    // target's error and the page is drawn all the same.
    /** @var ArrayObject<int, mixed> $asked */
    $asked = new ArrayObject();
    $reader = static function (array $binding, array $settings, string $shape) use ($asked): array {
        $asked[] = [$binding, $settings, $shape];

        return $binding['ref'] === 'storage:broken' ? throw new RuntimeException('down') : ['state' => 'ready', 'data' => ['title' => 'Чайник', 'id' => 'record-1']];
    };
    $bound = [...$card, 'bindings' => [
        ['owner' => 'larena/storage', 'ref' => 'storage:goods', 'target' => 'item'],
        ['owner' => 'section', 'ref' => 'list#pagination', 'target' => 'item'],
        ['owner' => 'larena/storage', 'ref' => 'storage:goods', 'target' => 'other'],
    ], 'extensions' => ['simai.composition:data' => ['item' => ['mapping' => ['title' => 'name'], 'filter' => ['id' => ['operator' => 'eq', 'value' => 'x']]]]]];
    $drawn = $documents->of($page([$bound], 'en'), true, null, $reader);
    assert($drawn->diagnostics === [] && str_contains($drawn->html, '<sf-list-feed'), json_encode($drawn->diagnostics));
    assert($asked->getArrayCopy() === [[['owner' => 'larena/storage', 'ref' => 'storage:goods', 'target' => 'item'], ['mapping' => ['title' => 'name'], 'filter' => ['id' => ['operator' => 'eq', 'value' => 'x']]], 'item']], json_encode($asked));
    $withData = programBlocksTestSeen();
    assert($withData->bindings === ['item' => ['title' => 'Чайник', 'id' => 'record-1']] && $withData->states === ['item' => 'ready'], json_encode([$withData->bindings, $withData->states]));
    $broken = [...$bound, 'bindings' => [['owner' => 'larena/storage', 'ref' => 'storage:broken', 'target' => 'item']]];
    $drawn = $documents->of($page([$paragraphNode('p', 'Текст'), $broken]), true, null, $reader);
    $failed = programBlocksTestSeen();
    assert($drawn->diagnostics === [] && str_contains($drawn->html, 'Текст') && $failed->bindings === ['item' => null] && $failed->states === ['item' => 'error'], 'a source that fails is the block\'s error, the page is drawn');
    $odd = static fn (array $binding, array $settings, string $shape): array => ['state' => 'unavailable', 'data' => ['title' => 'leak']];
    $documents->of($page([$bound]), true, null, $odd);
    $other = programBlocksTestSeen();
    assert($other->bindings === ['item' => null] && $other->states === ['item' => 'error'], 'a state the Framework does not name is an error with no data');
    $promo = $documents->of($page([['id' => 'promo', 'type' => 'shop.promo', 'bindings' => [['owner' => 'larena/storage', 'ref' => 'storage:goods', 'target' => 'item']]]]), true, null, $reader);
    assert($promo->diagnostics === [] && $asked->count() === 2, 'a block that declares no data is not read for');

    // The node is held to the block's manifest before anything draws it: a prop it does not declare, a value outside
    // its schema, a slot of a leaf refuse the page.
    foreach ([['props' => ['layout' => 'grid']], ['props' => ['colour' => 'red']], ['slots' => ['default' => [$paragraphNode('x', 'x')]]]] as $wrong) {
        $calls = ProgramBlocksTestCard::$calls;
        $refused = $documents->of($page([[...$card, ...$wrong]]), true);
        assert($refused->html === '' && $refused->diagnostics !== [] && ProgramBlocksTestCard::$calls === $calls, json_encode($wrong));
    }

    // What the server class answers is held: markup of its own is refused, a failure refuses the page, null is a
    // block no server draws. Each refuses the page whole and names the block.
    foreach (['own-markup' => 'block_render_invalid', 'throw' => 'block_render_failed', 'none' => 'renderer_unavailable'] as $mode => $code) {
        ProgramBlocksTestCard::$mode = $mode;
        $refused = $documents->of($page([$paragraphNode('p', 'Текст'), $card]), true);
        assert($refused->html === '' && array_column($refused->diagnostics, 'code') === [$code] && $refused->diagnostics[0]['path'] === 'node:card', $mode.' '.json_encode($refused->diagnostics));
        // Each is logged once, naming the block, its package, the class and the reason; never the page or the message.
        $entry = array_pop($log->entries);
        $reason = ['own-markup' => 'wrong_element', 'throw' => 'failed', 'none' => 'empty'][$mode];
        assert($entry !== null && $entry['level'] === 'error' && $entry['message'] === 'layout_program_block_not_drawn', $mode);
        assert($entry['context'] === ['block' => 'shop.product-card', 'package' => 'larena/shop', 'renderer' => ProgramBlocksTestCard::class, 'reason' => $reason,
            ...($mode === 'throw' ? ['failure' => RuntimeException::class] : [])], json_encode($entry['context']));
        assert(! str_contains((string) json_encode($log->entries), 'shop is closed') && ! str_contains((string) json_encode($entry), 'Текст'));
        assert(! str_contains(json_encode($refused->diagnostics, JSON_UNESCAPED_UNICODE) ?: '', 'the shop is closed'), 'the failure is not told');
        $named = $documents->notShown($page([$card]), 'ru');
        assert($named === [['code' => $code, 'path' => 'node:card', 'node' => 'card', 'type' => 'shop.product-card', 'block' => 'Карточка товара']], json_encode($named, JSON_UNESCAPED_UNICODE));
    }
    ProgramBlocksTestCard::$mode = 'ok';

    // A server class the container cannot make: the block is not drawn, the page says so.
    $unmadeLog = new ProgramBlocksTestLog();
    $unmade = new BlockRegistry(make: static fn (string $class): object => throw new RuntimeException('no'), log: $unmadeLog);
    $unmade->declare('larena/shop', $fixtures.'/shop.yaml');
    assert(array_column($unmade->documents()->of($page([$card]), true)->diagnostics, 'code') === ['renderer_unavailable']);
    assert(array_column($unmadeLog->entries, 'context') === [['block' => 'shop.product-card', 'package' => 'larena/shop', 'renderer' => ProgramBlocksTestCard::class, 'reason' => 'server_unavailable']]);
    // A block drawn well, or drawn as its element, writes nothing.
    $before = $log->written();
    $blocks->documents()->of($page([$card, ['id' => 'promo', 'type' => 'shop.promo']]), true);
    assert($log->written() === $before);

    // A type no package declared is unknown, as before; without the registry a package's block is unknown too.
    $unknown = $documents->of($page([['id' => 'x', 'type' => 'shop.basket']]), true);
    assert(array_column($unknown->diagnostics, 'code') === ['type_unknown']);
    $builtIn = (new Larena\Layout\StructuredContent\DocumentHtml())->of($page([$card]), true);
    assert(array_column($builtIn->diagnostics, 'code') === ['type_unknown']);

    // A file's broken blocks are left out, each told; its valid block joins; the other packages are not touched.
    $blocks = new BlockRegistry();
    $blocks->declare('larena/shop', $fixtures.'/shop.yaml');
    $blocks->declare('larena/broken', $fixtures.'/broken.yaml');
    $blocks->declare('larena/missing', $fixtures.'/absent.yaml');
    $blocks->declare('larena/unreadable', $fixtures.'/unreadable.yaml');
    $blocks->declare('larena/content', $fixtures.'/shop.yaml');
    $blocks->declare('Larena/Shop', $fixtures.'/shop.yaml');
    $problems = $blocks->problems();
    $expected = [
        'Larena/Shop:package_invalid',
        'larena/broken:word_invalid:en:shop.block.stolen',
        'larena/broken:other.outside:type_not_in_namespace',
        'larena/broken:broken.no-version:manifest_invalid:contract_required:$.version',
        'larena/broken:broken.own-script:renderer_not_framework_element',
        'larena/broken:broken.own-tag:renderer_not_framework_element',
        'larena/broken:broken.group:catalogue_group_unknown',
        'larena/broken:broken.no-word:word_missing:broken.missing',
        'larena/broken:broken.shape:data_shape_unknown:table',
        'larena/broken:broken.handler:prop_name_not_an_attribute:onclick',
        'larena/broken:broken.open-props:props_schema_open',
        'larena/broken:broken.keyword:data_schema_keyword_unsupported:anyOf',
        'larena/broken:broken.server:server_invalid',
        'larena/content:namespace_reserved',
        'larena/missing:blocks_unreadable',
        'larena/unreadable:blocks_unreadable',
        'larena/broken:broken.variant:variant_invalid:huge',
    ];
    assert($problems === $expected, json_encode($problems, JSON_PRETTY_PRINT));
    assert(array_keys($blocks->manifests()) === ['broken.fine', 'shop.product-card', 'shop.promo'], json_encode(array_keys($blocks->manifests())));
    assert($blocks->types()->manifest('broken.variant') === null && $blocks->types()->manifest('broken.fine') !== null);

    // No blocks declared: the registry is the Framework's, a page draws as before.
    $none = new BlockRegistry();
    assert($none->types()->types() === TypeRegistry::builtIn()->types() && $none->manifests() === [] && $none->problems() === []);
    $plain = $page([$paragraphNode('p', 'Текст')]);
    assert($none->documents()->of($plain)->html === (new Larena\Layout\StructuredContent\DocumentHtml())->of($plain)->html);

    // The schema itself is the pinned delivery's: without it no block passes.
    $blind = new BlockRegistry(schemaPath: $fixtures.'/absent.json');
    $blind->declare('larena/shop', $fixtures.'/shop.yaml');
    assert($blind->manifests() === [] && count($blind->problems()) === 2);
}

runProgramBlocksTest();
echo "ProgramBlocksTest passed.\n";
