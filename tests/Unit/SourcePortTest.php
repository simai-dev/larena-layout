<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Larena\Layout\Contracts\CompositionSource;
use Larena\Layout\Contracts\PageBindingOwnerResolver;
use Larena\Layout\Contracts\PageDescriptorAuthorizationPolicy;
use Larena\Layout\Contracts\StorageListTargets;
use Larena\Layout\Exceptions\LayoutRejected;
use Larena\Layout\Persistence\PdoPageDescriptorStore;
use Larena\Layout\Runtime\PageProjectionResolver;
use Larena\Layout\Sources\ShapeData;
use Larena\Layout\Sources\SourceAnswers;
use Larena\Layout\Sources\SourcePort;
use Larena\Layout\Sources\StorageSource;
use Larena\Layout\StructuredContent\TypeRegistry;
use Larena\Layout\ValueObjects\PageBindingResult;

/** The storages a page may list, per person: the editor lists news and pages, a reader none. */
final class SourcePortTestTargets implements StorageListTargets
{
    public function pageScope(): string
    {
        return 'scope:site.main';
    }

    public function targets(string $actor): array
    {
        $field = static fn (string $key, string $type): array => ['key' => $key, 'label' => ucfirst($key), 'type' => $type, 'sortable' => true, 'filterable' => false, 'searchable' => false];

        return $actor !== 'user:editor' ? [] : [
            ['target' => 'news', 'label' => 'News', 'fields' => [$field('title', 'string'), $field('summary', 'text'), $field('published_at', 'date')]],
            ['target' => 'site_node@v1', 'label' => 'Site pages', 'fields' => [$field('slug', 'string')]],
        ];
    }
}

/** The host's published lists: the anonymous visitor does not see the second news. */
final class SourcePortTestLists implements PageBindingOwnerResolver
{
    /** @var list<array{binding: array<string, mixed>, actor: string, scope: string}> */
    private array $calls = [];

    public function count(): int
    {
        return count($this->calls);
    }

    /**
     * @return array{binding: array<string, mixed>, actor: string, scope: string}
     * @phpstan-impure
     */
    public function call(int $index = -1): array
    {
        return $this->calls[$index < 0 ? count($this->calls) + $index : $index];
    }

    public function resolve(array $binding, string $actor, string $scopeRef): PageBindingResult
    {
        $this->calls[] = ['binding' => $binding, 'actor' => $actor, 'scope' => $scopeRef];
        $records = $binding['target'] === 'news' ? [
            ['record_id' => 'record-1', 'values' => ['title' => 'First news', 'summary' => 'About the first', 'published_at' => '2026-12-01', 'internal' => 'x']],
            ['record_id' => 'record-2', 'values' => ['title' => 'Second news', 'summary' => str_repeat('long ', 2000), 'published_at' => '2026-12-02']],
        ] : [];
        if ($actor === 'anonymous') {
            unset($records[1]);
        }
        $records = array_slice(array_values($records), 0, (int) $binding['query']['limit']);

        return PageBindingResult::storageList([
            'target' => $binding['target'], 'locale' => 'en', 'continuation' => null, 'records' => $records,
            'state' => $binding['target'] === 'broken' ? 'unavailable' : ($records === [] ? 'empty' : 'ready'),
        ]);
    }
}

final class SourcePortTestPolicy implements PageDescriptorAuthorizationPolicy
{
    public function assertAllowed(string $actor, string $operation, string $scopeRef): void
    {
    }
}

/** A second kind of the storage's owner: its trees as menus, `menu:<tree>`, the editor's only. */
final class SourcePortTestMenus implements CompositionSource
{
    /** @var list<array{string, string, array<string, mixed>}> */
    public array $read = [];

    /** How many times its sources were asked. */
    private int $asked = 0;

    /**
     * How many times its sources were asked since the last call; the count starts again.
     *
     * @phpstan-impure
     */
    public function asked(): int
    {
        $asked = $this->asked;
        $this->asked = 0;

        return $asked;
    }

    public function owner(): string
    {
        return StorageSource::OWNER;
    }

    public function owns(string $source): bool
    {
        return str_starts_with($source, 'menu:');
    }

    public function sources(string $actor): array
    {
        $this->asked++;

        return $actor === 'user:editor' ? [['id' => 'menu:pages', 'label' => 'Pages', 'shapes' => ['menu']], ['id' => 'menu:tree:news', 'label' => 'News tree', 'shapes' => ['menu']]] : [];
    }

    public function fields(string $actor, string $source): array
    {
        return [];
    }

    public function read(string $actor, string $source, string $shape, array $settings, array $context = []): array
    {
        $this->read[] = [$actor, $source, $context];

        return ['state' => 'ready', 'data' => ['items' => [['label' => 'Home', 'url' => '/', 'active' => true, 'children' => [['label' => 'News', 'url' => '/news']]]]]];
    }
}

/** A kind of source that gives too much, fails, or answers data that is not its shape. */
final class SourcePortTestKind implements CompositionSource
{
    public function __construct(private string $mode)
    {
    }

    public function owner(): string
    {
        return 'test/'.$this->mode;
    }

    public function owns(string $source): bool
    {
        return str_starts_with($source, $this->mode.':');
    }

    public function sources(string $actor): array
    {
        if ($this->mode === 'failing') {
            throw new RuntimeException('down');
        }

        $sources = [];
        for ($index = 0; $index < 250; $index++) {
            $sources[] = ['id' => $this->mode.':'.$index, 'label' => 'Source '.$index, 'shapes' => ['cards', 'no-such-shape']];
        }
        $sources[] = ['id' => $this->mode.':bad', 'label' => '', 'shapes' => ['cards']];
        $sources[0]['presets'] = [['id' => 'ok', 'shape' => 'cards', 'mapping' => ['title' => 'name']], ['id' => 'bad', 'shape' => 'cards', 'mapping' => ['nope' => 'name']]];

        return $sources;
    }

    public function fields(string $actor, string $source): array
    {
        $fields = [['key' => 'name', 'label' => 'Name', 'type' => 'string'], ['key' => '', 'label' => 'Empty'], ['key' => 'name', 'label' => 'Twice'], ['key' => 'x', 'label' => 'X', 'extra' => 1]];
        for ($index = 0; $index < 600; $index++) {
            $fields[] = ['key' => 'f'.$index, 'label' => 'F'.$index];
        }

        return $fields;
    }

    public function read(string $actor, string $source, string $shape, array $settings, array $context = []): array
    {
        return ['state' => 'ready', 'data' => ['items' => [['title' => '']]]];
    }
}

function sourcePortTestReject(callable $call, string $reason): void
{
    try {
        $call();
    } catch (LayoutRejected $rejected) {
        assert($rejected->reasonCode === $reason, $rejected->reasonCode);

        return;
    }
    throw new AssertionError('expected '.$reason);
}

/**
 * The Framework's own checkSourceAnswer and demoData of the delivery (SIMAI_UI_ROOT), run by node: null when there is
 * no delivery or no node here.
 *
 * @param list<array<string, mixed>> $calls
 * @return list<mixed>|null
 */
function sourcePortTestFramework(array $calls): ?array
{
    $root = getenv('SIMAI_UI_ROOT');
    $module = is_string($root) && $root !== '' ? rtrim($root, '/').'/distr/core/js/composition/index.mjs' : '';
    $node = getenv('SIMAI_NODE_BINARY') ?: trim((string) @shell_exec('command -v node 2>/dev/null'));
    if ($module === '' || ! is_file($module) || $node === '' || ! is_executable($node)) {
        return null;
    }
    $script = 'const m = await import('.json_encode('file://'.$module).'); let input = ""; for await (const chunk of process.stdin) input += chunk;'
        .' const out = JSON.parse(input).map((c) => c.demo ? m.demoData(c.demo) : m.checkSourceAnswer(c.request, c.answer, c.shape ? { shape: c.shape } : {}));'
        .' process.stdout.write(JSON.stringify(out));';
    $process = proc_open([$node, '--input-type=module', '-e', $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    assert(is_resource($process));
    fwrite($pipes[0], json_encode($calls, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    assert(proc_close($process) === 0, 'node: '.$err);

    return json_decode((string) $out, true, 512, JSON_THROW_ON_ERROR);
}

/** A value with its objects' keys in order, to compare data whatever order its fields were written in. */
function sourcePortTestCanonical(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }
    $value = array_map('sourcePortTestCanonical', $value);
    if (! array_is_list($value)) {
        ksort($value, SORT_STRING);
    }

    return $value;
}

function runSourcePortTest(): void
{
    $same = static fn (mixed $left, mixed $right): bool => sourcePortTestCanonical($left) === sourcePortTestCanonical($right);
    $types = TypeRegistry::builtIn();
    $shapes = $types->dataShapes();
    $lists = new SourcePortTestLists();
    $store = new PdoPageDescriptorStore(new PDO('sqlite::memory:'), new SourcePortTestPolicy());
    $address = static fn (string $target, string $locale, string $record): ?string => $target === 'news' ? '/news/'.$record : null;
    $port = new SourcePort($types, [new StorageSource(new SourcePortTestTargets(), new PageProjectionResolver($store, $lists, new SourcePortTestPolicy()), $address, $types)]);
    $news = ['owner' => StorageSource::OWNER, 'ref' => 'storage:news', 'target' => 'items'];
    $answers = [];

    // sources: the editor's storages, each giving a list and one record; the storage with a title has its preset.
    $sources = $port->sources('user:editor');
    assert(array_column($sources, 'id') === ['storage:news', 'storage:site_node@v1'], json_encode($sources));
    assert($sources[0] === ['id' => 'storage:news', 'label' => 'News', 'shapes' => ['cards', 'item'], 'presets' => [
        ['id' => 'default', 'shape' => 'cards', 'mapping' => ['title' => 'title', 'text' => 'summary', 'date' => 'published_at']],
        ['id' => 'default', 'shape' => 'item', 'mapping' => ['title' => 'title', 'text' => 'summary', 'date' => 'published_at']],
    ]], json_encode($sources[0]));
    assert(! isset($sources[1]['presets']), 'a storage without a title field has no preset');
    assert(SourceAnswers::check('sources', $sources, $shapes) === []);
    $cards = $port->sources('user:editor', 'cards');
    assert(array_column($cards, 'id') === ['storage:news', 'storage:site_node@v1'] && array_column($cards[0]['presets'], 'shape') === ['cards']);
    assert($port->sources('user:editor', 'menu') === [], 'a storage gives no menu');
    assert($port->sources('user:editor', 'no-such-shape') === []);
    $answers[] = ['request' => 'sources', 'answer' => $sources];
    $answers[] = ['request' => 'sources', 'answer' => $cards];

    // Rights: a person who may list no storage is offered none, sees no fields and previews no record.
    assert($port->sources('user:reader') === [], 'another person\'s storage is not among the sources');
    assert($port->fields('user:reader', 'storage:news') === []);
    $hidden = $port->preview('user:reader', $news, [], 'cards');
    assert($hidden === ShapeData::demo($shapes['cards']), json_encode($hidden));
    assert(! str_contains(json_encode($hidden, JSON_THROW_ON_ERROR), 'news'), 'a forbidden source is never read into a preview');
    assert($lists->count() === 0, 'the source is not even read');

    // fields: the public fields, {key, label, type}; none for an unknown source or kind.
    $fields = $port->fields('user:editor', 'storage:news');
    assert($fields === [['key' => 'title', 'label' => 'Title', 'type' => 'string'], ['key' => 'summary', 'label' => 'Summary', 'type' => 'text'], ['key' => 'published_at', 'label' => 'Published_at', 'type' => 'date']], json_encode($fields));
    assert(SourceAnswers::check('fields', $fields, $shapes) === []);
    assert($port->fields('user:editor', 'storage:missing') === [] && $port->fields('user:editor', 'files:x') === []);
    $answers[] = ['request' => 'fields', 'answer' => $fields];

    // preview: the editor's records in the shape, by the storage's preset, through the page's own list query.
    $preview = $port->preview('user:editor', $news, ['limit' => 5, 'sort' => [['field' => 'published_at', 'direction' => 'desc']], 'filter' => ['published_at' => ['operator' => 'gte', 'value' => '2026-01-01']]], 'cards');
    assert(array_column($preview['items'], 'title') === ['First news', 'Second news'], json_encode($preview));
    assert($same($preview['items'][0], ['id' => 'record-1', 'title' => 'First news', 'text' => 'About the first', 'url' => '/news/record-1', 'date' => '2026-12-01']), json_encode($preview['items'][0]));
    assert(mb_strlen($preview['items'][1]['text']) === 5000, 'a long text is cut to the shape');
    assert(SourceAnswers::check('preview', $preview, $shapes, 'cards') === []);
    $call = $lists->call(0);
    assert($call['actor'] === 'user:editor' && $call['scope'] === 'scope:site.main' && $call['binding']['kind'] === 'storage_list' && $call['binding']['target'] === 'news');
    assert($call['binding']['query'] === ['filters' => ['published_at' => ['operator' => 'gte', 'value' => '2026-01-01']], 'limit' => 5, 'search' => null, 'sort' => [['direction' => 'desc', 'field' => 'published_at']]], json_encode($call['binding']['query']));
    $answers[] = ['request' => 'preview', 'answer' => $preview, 'shape' => 'cards'];

    // One record; a mapping that names a field the person does not see falls back to the record's id.
    $item = $port->preview('user:editor', $news, ['mapping' => ['title' => 'internal', 'badge' => 'summary']], 'item');
    assert($same($item, ['id' => 'record-1', 'url' => '/news/record-1', 'title' => 'record-1', 'badge' => 'About the first']), json_encode($item));
    $asked = $lists->call();
    assert($asked['binding']['query']['limit'] === 1);
    $answers[] = ['request' => 'preview', 'answer' => $item, 'shape' => 'item'];
    $item = $port->preview('user:editor', $news, ['mapping' => ['title' => 'summary', 'badge' => 'published_at']], 'item');
    assert($item['title'] === 'About the first' && $item['badge'] === '2026-12-01', json_encode($item));
    $port->preview('user:editor', $news, [], 'cards', 'ru');
    $asked = $lists->call();
    assert(($asked['binding']['request']['locale'] ?? null) === 'ru', 'the document\'s language is the list\'s');
    $limit = $port->preview('user:editor', $news, ['limit' => 500], 'cards');
    $asked = $lists->call();
    assert($asked['binding']['query']['limit'] === 100 && count($limit['items']) === 2, 'a list reads at most 100');

    // A page's reader reads as themself: the anonymous visitor does not get the record hidden from them.
    $read = $port->resolve('anonymous', $news, [], 'cards');
    assert($read['state'] === 'ready' && array_column($read['data']['items'], 'id') === ['record-1'], json_encode($read));
    assert($lists->call()['actor'] === 'anonymous');
    $empty = $port->resolve('user:editor', ['owner' => StorageSource::OWNER, 'ref' => 'storage:site_node@v1', 'target' => 'items'], [], 'cards');
    assert($empty === ['state' => 'empty', 'data' => ['items' => []]], json_encode($empty));
    assert($port->preview('user:editor', ['owner' => StorageSource::OWNER, 'ref' => 'storage:site_node@v1', 'target' => 'items'], [], 'cards') === ['items' => []]);
    assert($port->resolve('anonymous', ['owner' => StorageSource::OWNER, 'ref' => 'storage:broken', 'target' => 'items'], [], 'cards') === ['state' => 'error', 'data' => null]);
    assert($port->resolve('user:editor', ['owner' => 'larena/files', 'ref' => 'files:x', 'target' => 'items'], [], 'cards')['state'] === 'error', 'a kind nobody registered');
    assert($port->resolve('user:editor', $news, ['filter' => ['title' => ['operator' => 'eq', 'value' => ['nested' => 1]]]], 'cards')['state'] === 'error', 'a query the list refuses');

    // A malformed request is refused, not guessed.
    sourcePortTestReject(static fn () => $port->preview('user:editor', $news, [], 'no-such-shape'), 'layout_source_shape_unknown');
    sourcePortTestReject(static fn () => $port->preview('user:editor', $news, ['shape' => 'item'], 'cards'), 'layout_source_shape_unknown');
    sourcePortTestReject(static fn () => $port->preview('user:editor', $news + ['extra' => 1], [], 'cards'), 'layout_source_binding_invalid');
    sourcePortTestReject(static fn () => $port->preview('user:editor', ['owner' => StorageSource::OWNER, 'ref' => '', 'target' => 'items'], [], 'cards'), 'layout_source_binding_invalid');
    sourcePortTestReject(static fn () => $port->preview('user:editor', $news, ['mapping' => ['nope' => 'title']], 'cards'), 'layout_source_settings_invalid');
    sourcePortTestReject(static fn () => $port->preview('user:editor', $news, ['limit' => 501], 'cards'), 'layout_source_settings_invalid');
    sourcePortTestReject(static fn () => $port->preview('user:editor', $news, ['color' => 'red'], 'cards'), 'layout_source_settings_invalid');
    sourcePortTestReject(static fn () => $port->answer('user:editor', 'delete', []), 'layout_source_request_unknown');
    sourcePortTestReject(static fn () => $port->answer('user:editor', 'fields', []), 'layout_source_request_invalid');
    assert($port->answer('user:editor', 'fields', ['source' => 'storage:news']) === $fields);
    assert($port->answer('user:editor', 'preview', ['binding' => $news, 'shape' => 'cards'])['items'][0]['title'] === 'First news');

    // A page drawn for its reader (drawing()): the read as resolve() makes it, with the page's language; a malformed
    // binding or a failing source is the block's error, never a throw.
    $draw = $port->drawing('anonymous', ['locale' => 'ru', 'preview' => true]);
    $drawn = $draw($news, [], 'cards');
    assert($drawn['state'] === 'ready' && array_column($drawn['data']['items'], 'id') === ['record-1'], json_encode($drawn));
    $drawnCall = $lists->call();
    assert(($drawnCall['binding']['request']['locale'] ?? null) === 'ru', 'the page\'s language; a page is never a preview (the reader would be refused)');
    assert($draw($news + ['extra' => 1], [], 'cards') === ['state' => 'error', 'data' => null]);
    assert($draw($news, ['limit' => 9999], 'cards') === ['state' => 'error', 'data' => null]);
    assert($draw($news, [], 'no-such-shape') === ['state' => 'error', 'data' => null]);

    // What an author may keep in a page's document (refusals()): a binding to one of their own sources in a shape it
    // gives; not a source of someone else's, an unknown kind, a malformed binding or settings. A binding the page
    // already held unchanged (node, source, target, settings) is kept whoever chose it.
    $block = static fn (string $id, array $binding, array $settings = []): array => ['id' => $id, 'type' => 'content.card', 'bindings' => [$binding],
        'extensions' => $settings === [] ? [] : ['simai.composition:data' => [$binding['target'] => $settings]]];
    $document = static fn (array ...$nodes): array => ['schema' => 'simai.composition.document', 'schema_version' => 1, 'id' => 'page', 'profile' => 'ui-layout',
        'locale' => 'ru', 'root' => ['id' => 'root', 'type' => 'layout.page', 'slots' => ['default' => [['id' => 'section', 'type' => 'layout.section', 'slots' => ['default' => $nodes]]]]]];
    $mine = $document($block('n1', $news, ['shape' => 'cards', 'limit' => 5]), $block('n2', ['owner' => 'section', 'ref' => 'n1#pagination', 'target' => 'pages']));
    assert($port->refusals('user:editor', $mine) === [], json_encode($port->refusals('user:editor', $mine)));
    $codes = static fn (array $found): array => array_map(static fn (array $entry): string => $entry['code'].' '.$entry['node'].' '.$entry['path'], $found);
    $found = $port->refusals('user:reader', $mine);
    assert($codes($found) === ['layout_source_not_allowed n1 /root/slots/default/0/slots/default/0/bindings/0'], json_encode($found));
    assert($found[0]['target'] === 'items');
    $wrong = $document(
        $block('a', ['owner' => StorageSource::OWNER, 'ref' => 'storage:secret', 'target' => 'items']),
        $block('b', ['owner' => 'larena/files', 'ref' => 'files:x', 'target' => 'items']),
        $block('c', ['owner' => StorageSource::OWNER, 'ref' => 'files:x', 'target' => 'items']),
        $block('d', $news + ['extra' => 1]),
        $block('e', $news, ['limit' => 501]),
        $block('f', $news, ['shape' => 'menu']),
        $block('g', $news, ['shape' => 'no-such-shape']),
    );
    assert(array_map(static fn (array $entry): string => $entry['node'].' '.$entry['code'], $port->refusals('user:editor', $wrong)) === [
        'a layout_source_not_allowed', 'b layout_source_not_allowed', 'c layout_source_not_allowed', 'd layout_source_binding_invalid',
        'e layout_source_settings_invalid', 'f layout_source_shape_unknown', 'g layout_source_shape_unknown',
    ], json_encode($port->refusals('user:editor', $wrong)));
    $listed = $lists->count();
    $kept = $document($block('n1', $news, ['limit' => 5, 'shape' => 'cards']), ['id' => 'p', 'type' => 'content.paragraph', 'data' => ['content' => []]]);
    assert($port->refusals('user:reader', $kept, ['ru' => $mine]) === [], 'the binding the page held is kept, its keys in any order');
    assert($codes($port->refusals('user:reader', $document($block('n1', $news, ['shape' => 'cards', 'limit' => 6])), ['ru' => $mine])) !== [], 'not with other settings');
    assert($codes($port->refusals('user:reader', $document($block('n9', $news, ['shape' => 'cards', 'limit' => 5])), ['ru' => $mine])) !== [], 'nor moved to another block');
    assert($lists->count() === $listed, 'no record is read to check a document');
    assert($port->refusals('user:editor', ['root' => 'x']) === [] && $port->refusals('user:editor', []) === []);
    // Two kinds of one owner (a storage's lists and its trees): each answers its own ids, in the sources, the data and
    // the check of a document alike.
    $menus = new SourcePortTestMenus();
    $port->add($menus);
    $port->add($menus);
    $menu = ['owner' => StorageSource::OWNER, 'ref' => 'menu:pages', 'target' => 'items'];
    assert(array_column($port->sources('user:editor', 'menu'), 'id') === ['menu:pages', 'menu:tree:news'], json_encode($port->sources('user:editor', 'menu')));
    assert(array_column($port->sources('user:editor', 'cards'), 'id') === ['storage:news', 'storage:site_node@v1'], 'the lists stay the lists');
    $drawn = $port->drawing('anonymous', ['locale' => 'ru', 'page' => 'record-home'])($menu, ['shape' => 'menu'], 'menu');
    assert($drawn['state'] === 'ready' && $drawn['data']['items'][0]['children'][0]['url'] === '/news', json_encode($drawn));
    assert(count($menus->read) === 1 && $menus->read[0][0] === 'anonymous' && ($menus->read[0][2]['page'] ?? null) === 'record-home', json_encode($menus->read));
    assert($port->resolve('anonymous', ['owner' => 'test/none', 'ref' => 'menu:pages', 'target' => 'items'], [], 'menu')['state'] === 'error', 'another owner does not reach the menus');
    assert($port->refusals('user:editor', $document($block('m', $menu, ['shape' => 'menu']))) === [], 'the editor keeps a menu of their own');
    assert($codes($port->refusals('user:reader', $document($block('m', $menu, ['shape' => 'menu'])))) !== [], 'a reader does not');
    assert($codes($port->refusals('user:editor', $document($block('m', ['ref' => 'menu:secret'] + $menu, ['shape' => 'menu'])))) !== [], 'nor a menu that is not offered');
    // The Framework's editor binds a source it was offered with the owner `host`: the kind is the one that offers this
    // person exactly that id, in the preview, the data and the check of a document alike, and canonical() keeps the
    // real owner. Another person's source, an id nobody offers or one not quite the offered id stays refused.
    $hostNews = ['owner' => SourcePort::HOST, 'ref' => 'storage:news', 'target' => 'items'];
    $hostMenu = ['owner' => SourcePort::HOST, 'ref' => 'menu:pages', 'target' => 'items'];
    $hosted = $port->preview('user:editor', $hostNews, ['limit' => 5], 'cards');
    assert(array_column($hosted['items'], 'title') === ['First news', 'Second news'], json_encode($hosted));
    assert($port->resolve('user:editor', $hostMenu, ['shape' => 'menu'], 'menu')['state'] === 'ready');
    $listed = $lists->count();
    // Only the whole id: not its beginning, not a longer one, not letters that look alike (Cyrillic «е», «о»), not a
    // tree of a storage that is not offered.
    foreach (['storage:secret', 'files:x', 'storage:NEWS', 'storage:news ', 'menu:secret', 'storage:new', 'storage:', 'storage:newsx', 'menu:pages/x',
        "storage:n\u{0435}ws", "st\u{043E}rage:news", 'menu:tree:secret', 'menu:tree:', 'menu:tree:news2'] as $ref) {
        assert($port->resolve('user:editor', ['ref' => $ref] + $hostNews, [], 'cards')['state'] === 'error', $ref);
        assert($port->preview('user:editor', ['ref' => $ref] + $hostNews, [], 'cards') === ShapeData::demo($shapes['cards']), $ref);
        assert($codes($port->refusals('user:editor', $document($block('h', ['ref' => $ref] + $hostNews)))) !== [], $ref);
    }
    assert($port->preview('user:reader', $hostNews, [], 'cards') === ShapeData::demo($shapes['cards']), 'not another person\'s source');
    assert($port->resolve('anonymous', $hostNews, [], 'cards')['state'] === 'error', 'a visitor is offered no source');
    assert($lists->count() === $listed, 'a source that is not offered is never read');
    $page = $document($block('h1', $hostNews, ['shape' => 'cards', 'limit' => 5]), $block('h2', $hostMenu, ['shape' => 'menu']),
        $block('h3', ['ref' => 'storage:secret'] + $hostNews), $block('s', ['owner' => 'section', 'ref' => 'h1#pagination', 'target' => 'pages']));
    $owners = static fn (array $kept): array => array_map(static fn (array $node): string => $node['bindings'][0]['owner'], $kept['root']['slots']['default'][0]['slots']['default']);
    assert(array_map(static fn (array $entry): string => $entry['node'].' '.$entry['code'], $port->refusals('user:editor', $page)) === ['h3 layout_source_not_allowed']);
    assert(array_map(static fn (array $entry): string => $entry['node'], $port->refusals('user:reader', $page)) === ['h1', 'h2', 'h3'], 'a reader keeps none');
    $kept = $port->canonical('user:editor', $page);
    assert($owners($kept) === [StorageSource::OWNER, StorageSource::OWNER, SourcePort::HOST, 'section'], json_encode($owners($kept)));
    assert($kept['root']['slots']['default'][0]['slots']['default'][0]['bindings'][0] === ['owner' => StorageSource::OWNER, 'ref' => 'storage:news', 'target' => 'items']);
    assert($owners($port->canonical('user:reader', $page)) === [SourcePort::HOST, SourcePort::HOST, SourcePort::HOST, 'section'], 'not offered: left for the check to refuse');
    assert($port->canonical('user:editor', ['root' => 'x']) === ['root' => 'x'] && $port->canonical('user:editor', []) === []);
    assert($port->resolve('user:editor', ['ref' => 'menu:tree:news'] + $hostMenu, ['shape' => 'menu'], 'menu')['state'] === 'ready', 'an offered tree');
    // The offered sources are asked once for a document checked and once for a page drawn, however many `host` blocks.
    $many = $document(...array_map(static fn (int $index): array => $block('m'.$index, $hostMenu, ['shape' => 'menu']), range(1, 6)));
    $menus->asked();
    assert($port->refusals('user:editor', $many) === []);
    $once = $menus->asked();
    assert($port->refusals('user:editor', $document($block('m1', $hostMenu, ['shape' => 'menu']))) === []);
    $single = $menus->asked();
    assert($once === $single && $once <= 2, 'one document: '.$once.' asks for six blocks, '.$single.' for one');
    $drawPage = $port->drawing('user:editor');
    foreach (range(1, 6) as $index) {
        assert($drawPage($hostMenu, ['shape' => 'menu'], 'menu')['state'] === 'ready');
    }
    $drawn = $menus->asked();
    assert($drawn === 1, 'one page drawn: '.$drawn);
    $failing = new SourcePort($types, [new SourcePortTestKind('failing')]);
    assert($codes($failing->refusals('user:editor', $document($block('x', ['owner' => 'test/failing', 'ref' => 'failing:1', 'target' => 'items'])))) !== [], 'a kind that fails offers nothing');

    // The port holds every answer to the Framework's rules: at most 200 sources and 500 fields, a broken entry left
    // out, a failing kind left out, data that is not the shape never shown.
    $crowded = new SourcePort($types, [new SourcePortTestKind('failing'), new SourcePortTestKind('crowded')]);
    $many = $crowded->sources('user:editor');
    assert(count($many) === 200 && $many[0]['shapes'] === ['cards'] && array_column($many[0]['presets'], 'id') === ['ok'], json_encode($many[0]));
    assert(SourceAnswers::check('sources', $many, $shapes) === []);
    $manyFields = $crowded->fields('user:editor', 'crowded:1');
    assert(count($manyFields) === 500 && $manyFields[0] === ['key' => 'name', 'label' => 'Name', 'type' => 'string'] && $manyFields[1]['key'] === 'f0');
    assert(SourceAnswers::check('fields', $manyFields, $shapes) === []);
    $wrong = ['owner' => 'test/crowded', 'ref' => 'crowded:1', 'target' => 'items'];
    assert($crowded->resolve('user:editor', $wrong, [], 'cards') === ['state' => 'error', 'data' => null]);
    assert($crowded->preview('user:editor', $wrong, [], 'cards') === ShapeData::demo($shapes['cards']));
    $answers[] = ['request' => 'sources', 'answer' => $many];
    $answers[] = ['request' => 'fields', 'answer' => $manyFields];

    // The rules themselves, finding what the Framework finds.
    $bad = [
        ['request' => 'sources', 'answer' => ['id' => 'x']],
        ['request' => 'sources', 'answer' => [['id' => '', 'label' => 'x', 'shapes' => ['cards']]]],
        ['request' => 'sources', 'answer' => [['id' => 'x', 'label' => 'x', 'shapes' => ['nope'], 'more' => 1]]],
        ['request' => 'sources', 'answer' => [['id' => str_repeat('я', 201), 'label' => 'x', 'shapes' => []]]],
        ['request' => 'sources', 'answer' => [['id' => 'x', 'label' => 'x', 'shapes' => ['cards'], 'presets' => [['id' => 'p', 'shape' => 'cards', 'mapping' => ['nope' => 'a']], ['id' => 'q']]]]],
        ['request' => 'fields', 'answer' => [['key' => 'a', 'label' => ''], ['key' => '', 'label' => 'b'], ['key' => 'c']]],
        ['request' => 'preview', 'answer' => ['items' => [['title' => '']]], 'shape' => 'cards'],
        ['request' => 'preview', 'answer' => [], 'shape' => 'nope'],
        ['request' => 'delete', 'answer' => []],
    ];
    $codes = static fn (array $found): array => array_map(static fn (array $problem): string => $problem['code'].'@'.$problem['path'], $found);
    $php = array_map(static fn (array $case): array => $codes(SourceAnswers::check($case['request'], $case['answer'], $shapes, $case['shape'] ?? null)), $bad);
    assert($php[0] === ['source_answer_invalid@$'], json_encode($php[0]));
    assert($php[1] === ['source_answer_invalid@$[0].id'], json_encode($php[1]));
    assert($php[2] === ['source_answer_invalid@$[0].more', 'source_shape_unknown@$[0].shapes'], json_encode($php[2]));
    assert($php[3] === ['source_answer_invalid@$[0].id'], json_encode($php[3]));
    assert($php[4] === ['source_preset_invalid@$[0].presets[0].mapping.nope', 'source_preset_invalid@$[0].presets[1]'], json_encode($php[4]));
    assert($php[5] === ['source_answer_invalid@$[1]', 'source_answer_invalid@$[2]'], json_encode($php[5]));
    assert(count($php[6]) === 1 && str_ends_with($php[6][0], '@$.items[0].title'), json_encode($php[6]));
    assert($php[7] === ['source_shape_unknown@$'] && $php[8] === ['source_request_unknown@$']);

    // The same answers through the Framework's own checks, where its delivery and node are here.
    $framework = sourcePortTestFramework([...$answers, ...$bad, ...array_map(static fn (string $shape): array => ['demo' => $shape], array_keys($shapes))]);
    if ($framework === null) {
        echo "SourcePortTest: no delivery or node here, the Framework's own check was not run.\n";
    } else {
        foreach ($answers as $index => $answer) {
            assert($framework[$index] === [], $answer['request'].': '.json_encode($framework[$index]));
        }
        foreach ($bad as $index => $case) {
            $found = $codes($framework[count($answers) + $index]);
            $mine = $php[$index];
            if ($case['request'] === 'preview') {
                // The schema findings are named by each side's own schema reader; where they are is the same.
                $found = array_map(static fn (string $code): string => explode('@', $code)[1], $found);
                $mine = array_map(static fn (string $code): string => explode('@', $code)[1], $mine);
            }
            assert($found === $mine, json_encode([$case, $found, $mine]));
        }
        foreach (array_keys($shapes) as $offset => $shape) {
            $demo = $framework[count($answers) + count($bad) + $offset];
            assert($same($demo, ShapeData::demo($shapes[$shape])), $shape.': '.json_encode([$demo, ShapeData::demo($shapes[$shape])]));
        }
        echo "SourcePortTest: the Framework's own checkSourceAnswer agrees (".count($answers)." answers, ".count($bad)." refusals, ".count($shapes)." demo shapes).\n";
    }
}

runSourcePortTest();

echo "SourcePortTest passed.\n";
