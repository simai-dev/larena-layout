<?php

declare(strict_types=1);

namespace Larena\Layout\Runtime;

use Closure;

/**
 * The block «Меню» (`larena.menu`, site model §5, §10 scenario 4): links, as the host's view draws them with the
 * Framework's menu (component `menu`). Pure: it builds the items from what the host reads and writes nothing. Params:
 *
 * - `source`: `structure` (default) — the site's structure: its pages that show in menus, as Storage's SitePageMenu
 *   reads them (a page with «в меню» off is not among them, and so neither are the pages under it), from the top
 *   (`root` `top`, default) or from under the page being shown (`root` `current`; on a dynamic node, the node's page),
 *   `depth` 1 (default) to 3 levels; or `manual` — the list `items` the block itself holds (the rare case);
 * - `items` (manual): up to MAX_ITEMS links `{title, url, items?}`, nested up to MAX_DEPTH levels; `url` an address of
 *   the site (`/…`) or of the web (`http(s)://…`);
 * - `title`: the menu's own heading.
 *
 * Every item is `{title, url, current, section, items}`: `current` on the page shown (its address), `section` on an
 * item whose address the visitor's address lies under (the home page `/` never: it holds every address).
 *
 * @phpstan-type MenuItem array{title: string, url: string, current: bool, section: bool, items: list<mixed>}
 */
final class SiteMenuBlock
{
    public const COMPONENT = PageDescriptorComponentRegistry::MENU;

    public const SOURCE_STRUCTURE = 'structure';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCES = [self::SOURCE_STRUCTURE, self::SOURCE_MANUAL];

    public const MAX_DEPTH = 3;

    /** The most links a hand-made menu holds, at every level together. */
    public const MAX_ITEMS = 50;

    public const TITLE_MAX_LENGTH = 160;

    public const URL_MAX_LENGTH = 500;

    /**
     * What is wrong with a block's params; none is right. Its `title` and other props are the props rules' to check.
     *
     * @param array<string, mixed> $params
     * @return list<string>
     */
    public static function errors(array $params): array
    {
        $errors = [];
        $source = $params['source'] ?? self::SOURCE_STRUCTURE;
        if (!in_array($source, self::SOURCES, true)) {
            $errors[] = 'layout_block_param_invalid:source';
        }
        if (!in_array($params['root'] ?? 'top', ['top', 'current'], true)) {
            $errors[] = 'layout_block_param_invalid:root';
        }
        if (!in_array($params['depth'] ?? 1, range(1, self::MAX_DEPTH), true)) {
            $errors[] = 'layout_block_param_invalid:depth';
        }
        if (array_key_exists('items', $params) || $source === self::SOURCE_MANUAL) {
            $count = 0;
            if (!self::validItems($params['items'] ?? [], 1, $count)) {
                $errors[] = 'layout_block_param_invalid:items';
            }
        }

        return $errors;
    }

    /**
     * The menu of a block for the page shown.
     *
     * @param array<string, mixed> $params a valid block's params (errors() is empty)
     * @param list<array{record: string, parent: ?string, title: string, order: int}> $pages the site's pages that show in
     *        menus in the page's language, in their order (Storage's SitePageMenu::pages(), read from its cache)
     * @param Closure(string): ?string $addressOf a page's address in the language; null when it has none there
     * @param string $page the page shown (on a dynamic node, the node's page record)
     * @param ?string $home the home page's record (`/`): the pages under it stand at the top with it
     * @param ?string $here the visitor's address, for `current` and `section`
     * @return array{title: ?string, items: list<MenuItem>}
     */
    public static function of(array $params, array $pages, Closure $addressOf, string $page, ?string $home, ?string $here): array
    {
        $title = is_string($params['title'] ?? null) && $params['title'] !== '' ? $params['title'] : null;
        if (($params['source'] ?? self::SOURCE_STRUCTURE) === self::SOURCE_MANUAL) {
            return ['title' => $title, 'items' => self::manual(is_array($params['items'] ?? null) ? $params['items'] : [], 1, $here)];
        }
        $children = [];
        foreach ($pages as $item) {
            $children[$item['parent'] === null || $item['parent'] === $home ? '' : $item['parent']][] = $item;
        }
        $depth = is_int($params['depth'] ?? null) ? max(1, min(self::MAX_DEPTH, $params['depth'])) : 1;
        $from = ($params['root'] ?? 'top') === 'current' && $page !== $home ? $page : '';

        return ['title' => $title, 'items' => self::level($children, $from, $depth, $page, $addressOf, $here, $home)];
    }

    /**
     * @param array<string, list<array{record: string, parent: ?string, title: string, order: int}>> $children
     * @param Closure(string): ?string $addressOf
     * @return list<MenuItem>
     */
    private static function level(array $children, string $parent, int $depth, string $page, Closure $addressOf, ?string $here, ?string $home): array
    {
        $items = [];
        foreach ($children[$parent] ?? [] as $item) {
            $url = $addressOf($item['record']);
            if ($url !== null) {
                $items[] = ['title' => $item['title'], 'url' => $url, 'current' => $item['record'] === $page,
                    'section' => $item['record'] !== $page && $item['record'] !== $home && self::under($here, $url),
                    'items' => $depth > 1 ? self::level($children, $item['record'], $depth - 1, $page, $addressOf, $here, $home) : []];
            }
        }

        return $items;
    }

    /**
     * @param array<array-key, mixed> $items valid items
     * @return list<MenuItem>
     */
    private static function manual(array $items, int $level, ?string $here): array
    {
        $menu = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['title'] ?? null) || !is_string($item['url'] ?? null)) {
                continue;
            }
            $url = $item['url'];
            $current = $here !== null && rtrim($url, '/') === rtrim($here, '/');
            $menu[] = ['title' => $item['title'], 'url' => $url, 'current' => $current,
                'section' => !$current && $url !== '/' && self::under($here, $url),
                'items' => $level < self::MAX_DEPTH && is_array($item['items'] ?? null) ? self::manual($item['items'], $level + 1, $here) : []];
        }

        return $menu;
    }

    private static function under(?string $here, string $url): bool
    {
        return $here !== null && str_starts_with($url, '/') && str_starts_with($here, rtrim($url, '/').'/');
    }

    private static function validItems(mixed $items, int $level, int &$count): bool
    {
        if (!is_array($items) || ($items !== [] && !array_is_list($items))) {
            return false;
        }
        foreach ($items as $item) {
            $count++;
            if (!is_array($item) || $count > self::MAX_ITEMS || array_diff(array_keys($item), ['items', 'title', 'url']) !== []) {
                return false;
            }
            $title = $item['title'] ?? null;
            if (!is_string($title) || trim($title) === '' || mb_strlen($title) > self::TITLE_MAX_LENGTH || !self::validUrl($item['url'] ?? null)) {
                return false;
            }
            if (array_key_exists('items', $item) && ($level >= self::MAX_DEPTH ? $item['items'] !== [] : !self::validItems($item['items'], $level + 1, $count))) {
                return false;
            }
        }

        return true;
    }

    private static function validUrl(mixed $url): bool
    {
        return is_string($url) && strlen($url) <= self::URL_MAX_LENGTH && preg_match('/[\x00-\x20\x7F"<>\\\\]/', $url) !== 1
            && (preg_match('#^/(?!/)#', $url) === 1 || preg_match('#^https?://[^/]#i', $url) === 1);
    }
}
