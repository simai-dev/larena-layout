<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Larena\Layout\Contracts\PageBindingOwnerResolver;
use Larena\Layout\Contracts\PageDescriptorAuthorizationPolicy;
use Larena\Layout\Contracts\PageDescriptorStore;
use Larena\Layout\Exceptions\LayoutRejected;
use Larena\Layout\Runtime\PageAssemblyDescriptorNormalizer;
use Larena\Layout\Runtime\PageContentBlockValidator;
use Larena\Layout\Runtime\PageDescriptorComponentRegistry;
use Larena\Layout\Runtime\PageNode;
use Larena\Layout\Runtime\PageProjectionResolver;
use Larena\Layout\Runtime\SiteMenuBlock;
use Larena\Layout\Runtime\StorageListBindingQuery;
use Larena\Layout\Runtime\StorageRecordBlock;
use Larena\Layout\ValueObjects\PageBindingResult;
use Larena\Layout\ValueObjects\PageDescriptorRevision;

/*
 * The prototype of the site model (larena-specs site-model-agreed.md §4, §5, §10 scenarios 1, 3, 4): a dynamic node's
 * parameters in a source's filters (`$node`), the block «Запись» and the block «Меню».
 */

/** A source of two storages, `news.company` and `news.clients`: what a host's owner resolver reads for the visitor. */
final class SiteNodeBlocksTestOwner implements PageBindingOwnerResolver
{
    /** @var list<array<string, mixed>> */
    private array $calls = [];

    public function reset(): void
    {
        $this->calls = [];
    }

    public function count(): int
    {
        return count($this->calls);
    }

    /** @return array<string, mixed> */
    public function last(): array
    {
        return $this->calls[array_key_last($this->calls) ?? 0] ?? [];
    }

    /** @var array<string, list<array{record_id: string, values: array<string, mixed>}>> */
    private array $records = [
        'news.company' => [
            ['record_id' => 'n-1', 'values' => ['title' => 'Открытие офиса', 'section' => 's-company', 'visible' => true]],
            ['record_id' => 'n-2', 'values' => ['title' => 'Новый сайт', 'section' => 's-product', 'visible' => true]],
            ['record_id' => 'n-3', 'values' => ['title' => 'Только сотрудникам', 'section' => 's-company', 'visible' => false]],
        ],
        'news.clients' => [
            ['record_id' => 'c-1', 'values' => ['title' => 'Скидки клиентам', 'section' => 's-company', 'visible' => true]],
        ],
    ];

    public function resolve(array $binding, string $actor, string $scopeRef): PageBindingResult
    {
        $this->calls[] = $binding;
        $target = (string) $binding['target'];
        $request = $binding['request'];
        // The visitor sees only what they may (here: `visible`), in a list and in an entry alike.
        $visible = array_values(array_filter($this->records[$target] ?? [], static fn (array $record): bool => $record['values']['visible'] === true));
        if ($binding['kind'] === StorageRecordBlock::KIND) {
            $found = array_values(array_filter($visible, static fn (array $record): bool => $record['record_id'] === $request['record_id']));

            return PageBindingResult::storageEntry(['target' => $target, 'locale' => (string) $request['locale'], 'state' => $found === [] ? 'empty' : 'ready',
                'records' => $found, 'continuation' => null]);
        }
        $filters = StorageListBindingQuery::withCurrent(StorageListBindingQuery::normalize($binding['query'])['filters'], $request['current_record']);
        $found = $filters === null ? [] : array_values(array_filter($visible, static function (array $record) use ($filters): bool {
            foreach ($filters as $field => $condition) {
                if (($record['values'][$field] ?? null) !== $condition['value']) {
                    return false;
                }
            }

            return true;
        }));

        return PageBindingResult::storageList(['target' => $target, 'locale' => (string) $request['locale'], 'state' => $found === [] ? 'empty' : 'ready',
            'records' => $found, 'continuation' => null]);
    }
}

$store = new class implements PageDescriptorStore {
    public function create(array $descriptor, string $actor): PageDescriptorRevision { throw new LogicException('unused'); }
    public function update(array $descriptor, int $expectedRevision, string $actor): PageDescriptorRevision { throw new LogicException('unused'); }
    public function read(string $scopeRef, string $pageId, string $actor): ?PageDescriptorRevision { return null; }
    public function history(string $scopeRef, string $pageId, string $actor): array { return []; }
    public function rollback(string $scopeRef, string $pageId, int $targetRevision, int $expectedRevision, string $actor): PageDescriptorRevision { throw new LogicException('unused'); }
};
$policy = new class implements PageDescriptorAuthorizationPolicy {
    public function assertAllowed(string $actor, string $operation, string $scopeRef): void {}
};
$owner = new SiteNodeBlocksTestOwner();
$resolver = new PageProjectionResolver($store, $owner, $policy);
$reject = static function (callable $call, string $reason): void {
    try {
        $call();
    } catch (LayoutRejected $rejected) {
        assert($rejected->reasonCode === $reason, $rejected->reasonCode);

        return;
    }
    throw new RuntimeException('Expected '.$reason);
};
$titles = static fn (array $list): array => array_map(static fn (array $record): string => $record['values']['title'], $list['records']);

// The node of `/news/компания/` as Storage parses it: the contract's array, or an object with the same public fields.
$nodeArray = ['node_record_id' => 'page-news', 'state' => 'раздел', 'params' => ['раздел' => ['structure_id' => 'news.sections', 'record_id' => 's-company', 'slug' => 'компания']]];
$node = PageNode::of($nodeArray);
assert($node !== null && $node->recordOf('раздел') === 's-company' && $node->recordOf('новость') === null && $node->current() === 's-company');
assert($node->records() === ['раздел' => 's-company']);
$object = new class {
    public string $node_record_id = 'page-news';
    public string $state = 'root';
    /** @var array<string, mixed> */
    public array $params = [];
};
assert(PageNode::of($object)?->current() === null && PageNode::of($object)?->nodeRecordId === 'page-news');
assert(PageNode::of(null) === null && PageNode::of('page') === null);
assert(PageNode::of(['node_record_id' => 'page-news', 'state' => 'новость', 'params' => []]) === null, 'a state without its parameter is no node');
assert(PageNode::of(['node_record_id' => '', 'state' => 'root', 'params' => []]) === null);

// `$node` in a source's filters: kept by the query's shape, refused when malformed.
$query = StorageListBindingQuery::normalize(['filters' => ['section' => ['operator' => 'eq', 'value' => ['$node' => 'раздел']]]]);
assert($query['filters']['section']['value'] === ['$node' => 'раздел']);
assert(StorageListBindingQuery::usesNode($query['filters']));
$reject(static fn () => StorageListBindingQuery::normalize(['filters' => ['section' => ['operator' => 'eq', 'value' => ['$node' => 'a b']]]]), 'layout_storage_list_query_invalid');
$reject(static fn () => StorageListBindingQuery::normalize(['filters' => ['section' => ['operator' => 'eq', 'value' => ['$node' => 'x', 'y' => 1]]]]), 'layout_storage_list_query_invalid');
assert(StorageListBindingQuery::withContext($query['filters'], null, $node) === ['section' => ['operator' => 'eq', 'value' => 's-company']]);
assert(StorageListBindingQuery::withContext($query['filters'], 'page-news', null) === null, 'no node, no list');
assert(StorageListBindingQuery::withCurrent($query['filters'], 'page-news') === null, 'a reader without a node reads such a list empty');
assert(StorageListBindingQuery::forCheck($query['filters'], 'record-0')['section']['value'] === 'record-0');

// A list block on the node: its `$node` filter is the address's section; the owner sees a plain value.
$list = ['id' => 'binding.0', 'kind' => 'storage_list', 'target' => 'news.company', 'selector' => '$',
    'query' => ['filters' => ['section' => ['operator' => 'eq', 'value' => ['$node' => 'раздел']]]]];
$read = $resolver->resolveRequestBinding($list, 'visitor', 'site.main', ['locale' => 'ru', 'node' => $nodeArray]);
assert($read['state'] === 'ready' && $titles($read) === ['Открытие офиса'], 'the hidden record of the section stays hidden');
assert($owner->last()['query']['filters']['section']['value'] === 's-company');
// Without a node (the feature off, or a static page), or with a node whose address lacks the parameter: empty, no error.
$owner->reset();
$read = $resolver->resolveRequestBinding($list, 'visitor', 'site.main', ['locale' => 'ru']);
assert($read['state'] === 'empty' && $read['records'] === [] && $owner->count() === 0, 'without a node the owner is not even asked');
$rootNode = ['node_record_id' => 'page-news', 'state' => 'root', 'params' => []];
assert($resolver->resolveRequestBinding($list, 'visitor', 'site.main', ['locale' => 'ru', 'node' => $rootNode])['state'] === 'empty');
assert($resolver->resolveRequestBinding($list, 'visitor', 'site.main', ['locale' => 'ru', 'node' => 'garbage'])['state'] === 'empty');
// A list with no `$node` is read as before.
$all = ['query' => ['filters' => []]] + $list;
assert($titles($resolver->resolveRequestBinding($all, 'visitor', 'site.main', ['locale' => 'ru'])) === ['Открытие офиса', 'Новый сайт']);

// Scenario 3: the same list block with another source — the block and its query stay, the records change.
$clients = ['target' => 'news.clients'] + $list;
assert($titles($resolver->resolveRequestBinding($clients, 'visitor', 'site.main', ['locale' => 'ru', 'node' => $nodeArray])) === ['Скидки клиентам']);

// The block «Запись»: params checked as a content@1 block's.
$validator = PageContentBlockValidator::of(new PageAssemblyDescriptorNormalizer(new PageDescriptorComponentRegistry()));
assert($validator->knows(StorageRecordBlock::COMPONENT));
assert($validator->validateBlock('larena.record', 1, ['target' => 'news.company']) === []);
assert($validator->validateBlock('larena.record', 1, ['target' => 'news.company', 'record' => ['$node' => 'новость'], 'title_field' => 'title']) === []);
assert($validator->validateBlock('larena.record', 1, ['target' => 'news.company', 'record' => ['$current' => 'record_id']]) === []);
assert($validator->validateBlock('larena.record', 1, ['record' => ['$node' => 'новость']]) === ['layout_block_param_invalid:target']);
assert($validator->validateBlock('larena.record', 1, ['target' => 'news.company', 'record' => 'n-1']) === ['layout_block_param_invalid:record'], 'a fixed record is no source');
assert($validator->validateBlock('larena.record', 1, ['target' => 'news.company', 'record' => ['$node' => '']]) === ['layout_block_param_invalid:record']);
assert($validator->validateBlock('larena.record', 1, ['target' => 'news.company', 'title' => '<b>x</b>']) === ['layout_block_param_invalid:title']);

// It shows one record: the one the address names, read for the visitor as a list is.
$newsNode = ['node_record_id' => 'page-news', 'state' => 'новость', 'params' => [
    'раздел' => ['structure_id' => 'news.sections', 'record_id' => 's-company', 'slug' => 'компания'],
    'новость' => ['structure_id' => 'news.company', 'record_id' => 'n-1', 'slug' => 'открытие-офиса'],
]];
$entry = StorageRecordBlock::binding(['target' => 'news.company', 'record' => ['$node' => 'новость'], 'title' => 'Новость'], 2);
assert($entry === ['id' => 'binding.2', 'kind' => 'storage_entry', 'target' => 'news.company', 'selector' => '$', 'record' => ['$node' => 'новость']]);
$read = $resolver->resolveRequestBinding($entry, 'visitor', 'site.main', ['locale' => 'ru', 'node' => $newsNode]);
assert($read['state'] === 'ready' && $titles($read) === ['Открытие офиса'] && $owner->last()['request']['record_id'] === 'n-1');
// `$current` on a dynamic node is the last parameter's record; a host's own current record wins.
$current = StorageRecordBlock::binding(['target' => 'news.company'], 0);
assert($titles($resolver->resolveRequestBinding($current, 'visitor', 'site.main', ['locale' => 'ru', 'node' => $newsNode])) === ['Открытие офиса']);
assert($titles($resolver->resolveRequestBinding($current, 'visitor', 'site.main', ['locale' => 'ru', 'current_record' => 'n-2'])) === ['Новый сайт']);
// A record the visitor may not read, or none named: empty, no error.
$hiddenNode = $newsNode;
$hiddenNode['params']['новость']['record_id'] = 'n-3';
assert($resolver->resolveRequestBinding($entry, 'visitor', 'site.main', ['locale' => 'ru', 'node' => $hiddenNode])['state'] === 'empty');
$owner->reset();
assert($resolver->resolveRequestBinding($entry, 'visitor', 'site.main', ['locale' => 'ru'])['state'] === 'empty');
assert($resolver->resolveRequestBinding($entry, 'visitor', 'site.main', ['locale' => 'ru', 'node' => $nodeArray])['state'] === 'empty', 'the section state has no news');
assert($resolver->resolveRequestBinding($current, 'visitor', 'site.main', ['locale' => 'ru'])['state'] === 'empty');
assert($owner->count() === 0);
// Scenario 3 for «Запись»: another source, the same block: another record (or none).
assert($resolver->resolveRequestBinding(['target' => 'news.clients'] + $current, 'visitor', 'site.main', ['locale' => 'ru', 'current_record' => 'c-1'])['records'][0]['record_id'] === 'c-1');
assert($resolver->resolveRequestBinding(['target' => 'news.clients'] + $entry, 'visitor', 'site.main', ['locale' => 'ru', 'node' => $newsNode])['state'] === 'empty');
$reject(static fn () => StorageRecordBlock::binding(['record' => ['$node' => 'новость']], 0), 'layout_storage_record_block_invalid');
// An owner that answers an entry with more than one record is refused.
$greedy = new PageProjectionResolver($store, new class implements PageBindingOwnerResolver {
    public function resolve(array $binding, string $actor, string $scopeRef): PageBindingResult
    {
        return PageBindingResult::storageEntry(['target' => 'news.company', 'locale' => 'ru', 'state' => 'ready', 'continuation' => null,
            'records' => [['record_id' => 'n-1', 'values' => []], ['record_id' => 'n-2', 'values' => []]]]);
    }
}, $policy);
$reject(static fn () => $greedy->resolveRequestBinding($current, 'visitor', 'site.main', ['locale' => 'ru', 'current_record' => 'n-1']), 'layout_binding_result_shape_invalid');

// The block «Меню». The structure as SitePageMenu reads it: `/` (home), `/about/`, `/news/` and under it `/news/archive/`,
// `/news/archive/2025/`.
$pages = [
    ['record' => 'home', 'parent' => null, 'title' => 'Главная', 'order' => 0],
    ['record' => 'about', 'parent' => 'home', 'title' => 'О компании', 'order' => 10],
    ['record' => 'news', 'parent' => 'home', 'title' => 'Новости', 'order' => 20],
    ['record' => 'archive', 'parent' => 'news', 'title' => 'Архив', 'order' => 10],
    ['record' => 'y2025', 'parent' => 'archive', 'title' => '2025', 'order' => 10],
];
$addresses = ['home' => '/', 'about' => '/about/', 'news' => '/news/', 'archive' => '/news/archive/', 'y2025' => '/news/archive/2025/'];
$addressOf = static fn (string $record): ?string => $addresses[$record] ?? null;
$shape = static function (array $items) use (&$shape): array {
    return array_map(static fn (array $item): array => $item['items'] === [] ? [$item['title']] : [$item['title'], $shape($item['items'])], $items);
};
// Scenario 4: from the top, depth 1 — the home page's children stand beside it.
$menu = SiteMenuBlock::of(['source' => 'structure', 'root' => 'top', 'depth' => 1, 'title' => 'Разделы'], $pages, $addressOf, 'home', 'home', '/');
assert($menu['title'] === 'Разделы' && $shape($menu['items']) === [['Главная'], ['О компании'], ['Новости']]);
assert($menu['items'][0]['current'] === true && $menu['items'][1]['section'] === false);
// «в меню» off on `/about/`: SitePageMenu no longer gives it, so the link goes (the page itself still opens: the menu
// is not its address).
$withoutAbout = array_values(array_filter($pages, static fn (array $page): bool => $page['record'] !== 'about'));
assert($shape(SiteMenuBlock::of(['depth' => 1], $withoutAbout, $addressOf, 'home', 'home', '/')['items']) === [['Главная'], ['Новости']]);
assert($addressOf('about') === '/about/');
// Depth: 2 and 3 levels; never more than 3.
assert($shape(SiteMenuBlock::of(['depth' => 2], $pages, $addressOf, 'home', 'home', '/')['items']) === [['Главная'], ['О компании'], ['Новости', [['Архив']]]]);
assert($shape(SiteMenuBlock::of(['depth' => 3], $pages, $addressOf, 'home', 'home', '/')['items']) === [['Главная'], ['О компании'], ['Новости', [['Архив', [['2025']]]]]]);
assert($shape(SiteMenuBlock::of(['depth' => 9], $pages, $addressOf, 'home', 'home', '/')['items']) === $shape(SiteMenuBlock::of(['depth' => 3], $pages, $addressOf, 'home', 'home', '/')['items']));
// From the current node: under `/news/` (on its dynamic states the page is the node's record), the visitor at a news item.
$menu = SiteMenuBlock::of(['root' => 'current', 'depth' => 2], $pages, $addressOf, 'news', 'home', '/news/компания/открытие-офиса/');
assert($shape($menu['items']) === [['Архив', [['2025']]]] && $menu['items'][0]['section'] === false);
$menu = SiteMenuBlock::of(['root' => 'current', 'depth' => 1], $pages, $addressOf, 'news', 'home', '/news/archive/2025/');
assert($menu['items'][0]['section'] === true, 'the visitor stands under the archive');
// From the current node on the home page is from the top.
assert($shape(SiteMenuBlock::of(['root' => 'current'], $pages, $addressOf, 'home', 'home', '/')['items']) === [['Главная'], ['О компании'], ['Новости']]);
// The section: `/news/` holds a news item's address; the home page never does.
$menu = SiteMenuBlock::of([], $pages, $addressOf, 'news', 'home', '/news/компания/');
assert($menu['items'][2]['current'] === true && $menu['items'][0]['section'] === false);
$menu = SiteMenuBlock::of([], $pages, $addressOf, 'archive', 'home', '/news/archive/');
assert($menu['items'][2]['section'] === true && $menu['items'][2]['current'] === false);
// A page without an address in the language has no link.
assert($shape(SiteMenuBlock::of([], $pages, static fn (string $record): ?string => $record === 'news' ? null : $addressOf($record), 'home', 'home', '/')['items']) === [['Главная'], ['О компании']]);

// A hand-made list: the rare case, its own links, nested up to 3 levels.
$manual = ['source' => 'manual', 'items' => [
    ['title' => 'Главная', 'url' => '/'],
    ['title' => 'Каталог', 'url' => '/catalog/', 'items' => [['title' => 'Обувь', 'url' => '/catalog/shoes/']]],
    ['title' => 'Блог', 'url' => 'https://blog.example.org/'],
    ['title' => 'Домой', 'url' => '/home/'],
]];
assert($validator->validateBlock('larena.menu', 1, $manual) === [], 'an address such as /home/ is a link');
$menu = SiteMenuBlock::of($manual, $pages, $addressOf, 'home', 'home', '/catalog/shoes/');
assert($shape($menu['items']) === [['Главная'], ['Каталог', [['Обувь']]], ['Блог'], ['Домой']]);
assert($menu['items'][0]['section'] === false && $menu['items'][1]['section'] === true && $menu['items'][1]['items'][0]['current'] === true);
assert($menu['items'][2]['section'] === false && $menu['items'][2]['current'] === false);
assert(SiteMenuBlock::of(['source' => 'manual'], $pages, $addressOf, 'home', 'home', '/')['items'] === []);
// What a hand-made list may not hold.
$bad = static fn (array $items): array => $validator->validateBlock('larena.menu', 1, ['source' => 'manual', 'items' => $items]);
assert($bad([['title' => 'X', 'url' => 'javascript:alert(1)']]) === ['layout_block_param_invalid:items']);
assert($bad([['title' => 'X', 'url' => '//evil.example/']]) === ['layout_block_param_invalid:items']);
assert($bad([['title' => '', 'url' => '/']]) === ['layout_block_param_invalid:items']);
assert($bad([['title' => 'X', 'url' => '/', 'icon' => 'x']]) === ['layout_block_param_invalid:items']);
assert($bad([['title' => 'X', 'url' => '/', 'items' => [['title' => 'Y', 'url' => '/y/', 'items' => [['title' => 'Z', 'url' => '/z/', 'items' => [['title' => 'W', 'url' => '/w/']]]]]]]]) === ['layout_block_param_invalid:items'], 'four levels');
assert($bad(array_fill(0, 51, ['title' => 'X', 'url' => '/'])) === ['layout_block_param_invalid:items']);
assert($validator->validateBlock('larena.menu', 1, ['source' => 'tree']) === ['layout_block_param_invalid:source']);
assert($validator->validateBlock('larena.menu', 1, ['source' => 'structure', 'root' => 'current', 'depth' => 3, 'title' => 'Меню']) === []);

// The strings of the blocks, in both languages, with the same keys.
$keys = static function (array $strings, string $prefix = '') use (&$keys): array {
    $all = [];
    foreach ($strings as $key => $value) {
        $all = [...$all, ...(is_array($value) ? $keys($value, $prefix.$key.'.') : [$prefix.$key])];
    }

    return $all;
};
$ru = require __DIR__.'/../../resources/lang/ru/blocks.php';
$en = require __DIR__.'/../../resources/lang/en/blocks.php';
assert($keys($ru) === $keys($en) && in_array('menu.sources.manual', $keys($ru), true) && in_array('record.name', $keys($ru), true));

echo "SiteNodeBlocksTest passed.\n";
