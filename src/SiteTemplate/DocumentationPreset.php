<?php

declare(strict_types=1);

namespace Larena\Layout\SiteTemplate;

use Larena\Layout\Runtime\PageContentBlockValidator;
use Larena\Layout\Runtime\PageDescriptorComponentRegistry;

/**
 * The ready-made «Документация» (model of the site, block 8; the model's §7: a preset is copied into the site and is the
 * site's from then on): where a documentation template's parts stand as blocks of its areas.
 *
 * - article: the site bar (`larena.docs.header`) after the header's own blocks, which become its brand and menus; the tree
 *   (`larena.docs.tree`) first in the side column; «На этой странице» (`larena.docs.contents`) in the column at the end;
 *   «Предыдущая / Следующая» (`larena.docs.pager`) under the page's own part;
 * - catalog: the site bar after the header's own blocks.
 *
 * Each area on its own (the model: the template and each common part inherit apart): an area the documentation has not
 * set itself is drawn with the preset around what it inherits, so the site's header (its logo, its menus) shows in the
 * documentation's bar until the documentation's section has a header of its own, and a site made before the blocks looks
 * as it did. An area the documentation set (own()) is drawn as it is, an empty list too; «Вернуть наследование» takes the
 * value away and the preset comes back.
 */
final class DocumentationPreset
{
    /**
     * Whether an area's value is the documentation's own: one that holds a part of it, or one set at a section or a page at
     * or under the place the documentation's template is set. A site's value is the site's, never the documentation's.
     *
     * @param list<string> $chain the place from the top: the site, the page's sections, the page
     * @param array{level: string, object?: ?string} $template where the template's value comes from
     * @param array{level: string, object?: ?string, value?: mixed} $area where the area's value comes from, and the value
     */
    public static function own(array $chain, array $template, array $area): bool
    {
        if (self::holdsParts($area['value'] ?? null)) {
            return true;
        }
        if (!in_array($area['level'], ['section', 'page'], true)) {
            return false;
        }

        return self::position($chain, $area) >= self::position($chain, $template);
    }

    /**
     * The areas with the preset's blocks for this template, each area the documentation has not set ($own) around the
     * blocks it inherits; a template that is no documentation keeps its areas as they are.
     *
     * @param array<string, mixed> $areas the values of the template's areas at a place, by area (content@1, stored or its JSON)
     * @param array<string, bool> $own the areas the documentation set itself (own()), drawn as they are
     * @return array<string, mixed> the same areas, each one the preset touches as a list of blocks
     */
    public static function apply(string $template, array $areas, array $own = []): array
    {
        foreach (self::of($template) as $area => [$before, $after]) {
            if (($own[$area] ?? false) === true || self::holdsParts($areas[$area] ?? null)) {
                continue;
            }
            $areas[$area] = [...array_map(self::block(...), $before), ...self::blocks($areas[$area] ?? null), ...array_map(self::block(...), $after)];
        }

        return $areas;
    }

    /**
     * The blocks the preset puts in each area of a template: those before the area's own blocks and those after them.
     *
     * @return array<string, array{0: list<string>, 1: list<string>}>
     */
    public static function of(string $template): array
    {
        return match ($template) {
            SiteTemplateCatalog::DOCS_ARTICLE => [
                'header' => [[], [PageDescriptorComponentRegistry::DOCS_HEADER]],
                'sidebar' => [[PageDescriptorComponentRegistry::DOCS_TREE], []],
                'aside' => [[PageDescriptorComponentRegistry::DOCS_CONTENTS], []],
                'after' => [[PageDescriptorComponentRegistry::DOCS_PAGER], []],
            ],
            SiteTemplateCatalog::DOCS_CATALOG => [
                'header' => [[], [PageDescriptorComponentRegistry::DOCS_HEADER]],
            ],
            default => [],
        };
    }

    private static function holdsParts(mixed $value): bool
    {
        foreach (self::blocks($value) as $block) {
            if (is_array($block) && in_array($block['type'] ?? null, PageDescriptorComponentRegistry::DOCS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where a value stands on the place's chain, the deeper the greater; a page's own value under its section's.
     *
     * @param list<string> $chain
     * @param array{level: string, object?: ?string} $source
     */
    private static function position(array $chain, array $source): int
    {
        $at = match ($source['level']) {
            'site' => 0,
            'section', 'page' => array_search($source['object'] ?? null, $chain, true),
            default => -1,
        };

        return is_int($at) ? $at * 2 + ($source['level'] === 'page' ? 1 : 0) : -2;
    }

    /** @return array{type: string, version: int, params: array<string, mixed>} */
    private static function block(string $type): array
    {
        return ['type' => $type, 'version' => PageContentBlockValidator::BLOCK_VERSION, 'params' => []];
    }

    /**
     * A content@1 value as stored: a list, or its JSON; anything else is no blocks.
     *
     * @return list<mixed>
     */
    private static function blocks(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            try {
                $value = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return [];
            }
        }

        return is_array($value) && array_is_list($value) ? $value : [];
    }
}
