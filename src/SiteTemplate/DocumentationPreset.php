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
 * A documentation whose areas hold none of these blocks has not been assembled: it is drawn with the preset, so a site
 * made before the blocks looks as it did. Once one of them stands in an area, the areas are drawn as they are set, and
 * the preset is no longer asked; the block editor copies the whole preset into the place on its first change.
 */
final class DocumentationPreset
{
    /**
     * @param array<string, mixed> $areas the values of the template's areas at a place, by area (content@1, stored or its JSON)
     */
    public static function assembled(array $areas): bool
    {
        foreach ($areas as $value) {
            foreach (self::blocks($value) as $block) {
                if (is_array($block) && in_array($block['type'] ?? null, PageDescriptorComponentRegistry::DOCS, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The areas with the preset's blocks for this template; a template that is no documentation, or a documentation that
     * is assembled already, keeps its areas as they are.
     *
     * @param array<string, mixed> $areas the values of the template's areas at a place, by area
     * @return array<string, mixed> the same areas, each one the preset touches as a list of blocks
     */
    public static function apply(string $template, array $areas): array
    {
        $preset = self::of($template);
        if ($preset === [] || self::assembled($areas)) {
            return $areas;
        }
        foreach ($preset as $area => [$before, $after]) {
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
