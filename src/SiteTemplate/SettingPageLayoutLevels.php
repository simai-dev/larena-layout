<?php

declare(strict_types=1);

namespace Larena\Layout\SiteTemplate;

use Larena\Layout\Contracts\PageLayoutLevels;
use Larena\Layout\StructuredContent\TypeRegistry;
use Larena\Setting\Contracts\SettingSlot;
use Larena\Setting\Contracts\StoredSettingValue;
use Larena\Setting\Runtime\ScopedSettings;
use Throwable;

/**
 * The levels of a place read from the settings (variant A, owner decision 2026-12-12: the layout is a setting): what
 * one level itself holds of `layout.template` and of each `layout.area.<area>` — the value stored at that level's slot,
 * never the resolved one, so InheritedPageAssembly applies the rule itself. Nothing new is stored: only the settings.
 *
 * - layout: `preset:<template>` for the template key the level holds (SiteTemplateCatalog); null when it holds none —
 *   but the site, which holds the setting's default when it holds nothing (the settings' own default, the level under
 *   every other); a value that names no template is the default template, as the site draws it;
 * - layout_locked / locked: the setting's own lock at that level («Запретить менять ниже», Setting's `locked`) — of the
 *   value the level answers with (the language's own, else the one for every language), as the settings resolve it;
 * - areas: each area the level holds a value for, in the language asked (the language's own value first, else the value
 *   for every language), as nodes; an empty value clears the area; an area the level holds nothing for is left out and
 *   inherits.
 *
 * An area's value stays content@1 (`{type, version, params}`) where it is stored; here each block is read as one node of
 * the place's document (`id` from its area and place, `type` its block type, `props` its params), its type one of
 * types(). layout() answers the template as a document of regions: its areas with their landmarks and the page's main
 * region, each area holding the theme's preset blocks (DocumentationPreset), which act where no level sets the area.
 *
 * Refs: the site `site:<key>` (the site ref itself), a section or a page `<site>#<page id>`; place() builds the chain.
 * Values are read from the site's cached settings entry (ScopedSettings::kept()): a page render asks no query here.
 */
final readonly class SettingPageLayoutLevels implements PageLayoutLevels
{
    public const PRESET = 'preset:';

    /** The landmark of each area's region; an area without one stands as a plain region. */
    private const LANDMARKS = ['header' => 'banner', 'footer' => 'contentinfo', 'sidebar' => 'complementary', 'aside' => 'complementary', 'after' => 'none'];

    /** The areas' names for a host without a translator (larena-layout::settings.areas in English). */
    private const NAMES = ['header' => 'Header', 'footer' => 'Footer', 'sidebar' => 'Sidebar', 'aside' => 'Right column', 'after' => 'Below the content', 'main' => 'Content'];

    /** The content@1 block types an area may hold (PageDescriptorComponentRegistry's block components). */
    public const BLOCK_TYPES = ['larena.content', 'larena.asset', 'larena.record', 'larena.tree', 'larena.list', 'larena.text', 'larena.menu',
        'larena.state', 'larena.docs.header', 'larena.docs.tree', 'larena.docs.contents', 'larena.docs.pager'];

    /** @param (\Closure(string): ?string)|null $areaName an area's name for its region's label, in the reader's language */
    public function __construct(private ScopedSettings $settings, private SiteTemplateCatalog $templates, private ?\Closure $areaName = null)
    {
    }

    /**
     * The chain of a page's place for InheritedPageAssembly, as the settings resolve it: the site, its sections from the
 * top, the page as a section (a section's value reaches the section itself and the pages under it), the page.
     *
     * @param list<string> $sections
     * @return list<array{level: string, ref: string}>
     */
    public static function place(string $site, array $sections, ?string $page): array
    {
        $place = [['level' => 'site', 'ref' => $site]];
        foreach ($sections as $section) {
            $place[] = ['level' => 'section', 'ref' => $site.'#'.$section];
        }
        if ($page !== null) {
            // As the settings resolve a page (SettingResolver::chain()): its own section value, then its page value.
            $place[] = ['level' => 'section', 'ref' => $site.'#'.$page];
            $place[] = ['level' => 'page', 'ref' => $site.'#'.$page];
        }

        return $place;
    }

    public function level(string $level, string $ref, string $language): array
    {
        $answer = ['layout' => null, 'layout_locked' => false, 'areas' => [], 'locked' => []];
        $slot = self::slot($level, $ref, null);
        if ($slot === null) {
            return $answer;
        }
        $template = $this->stored(LayoutSettingDefinitions::TEMPLATE, $slot);
        if ($template !== null) {
            $answer['layout'] = self::PRESET.(is_string($template->value) ? $this->templates->find($template->value)['key'] : SiteTemplateCatalog::DEFAULT);
            $answer['layout_locked'] = $template->locked;
        } elseif ($level === 'site') {
            $default = $this->settings->definitionOf(LayoutSettingDefinitions::TEMPLATE)?->default;
            $answer['layout'] = self::PRESET.$this->templates->find($default)['key'];
        }
        foreach (SiteTemplateCatalog::AREAS as $area) {
            $value = $this->held($level, $ref, $language, $area);
            if ($value !== null) {
                $answer['areas'][$area] = self::nodes($area, $ref, $value->value);
                if ($value->locked) {
                    $answer['locked'][] = $area;
                }
            }
        }

        return $answer;
    }

    /**
     * What a level itself keeps for an area, in the language asked: the language's own value, else the value for every
     * language (as the settings resolve a level); null when it keeps none. The value as stored (content@1).
     */
    public function held(string $level, string $ref, string $language, string $area): ?StoredSettingValue
    {
        $key = LayoutSettingDefinitions::area($area);
        $own = self::slot($level, $ref, $language);
        $slot = self::slot($level, $ref, null);

        return ($own !== null ? $this->stored($key, $own) : null) ?? ($slot !== null ? $this->stored($key, $slot) : null);
    }

    public function layout(string $ref): ?array
    {
        if (!str_starts_with($ref, self::PRESET)) {
            return null;
        }
        $key = substr($ref, strlen(self::PRESET));
        $template = null;
        foreach ($this->templates->all() as $declared) {
            if ($declared['key'] === $key) {
                $template = $declared;
            }
        }
        if ($template === null) {
            return null;
        }
        $preset = class_exists(DocumentationPreset::class) ? DocumentationPreset::apply($key, array_fill_keys($template['areas'], null)) : [];
        // Every landmark region says what it is (two complementary columns need their own labels); a plain one carries none.
        $region = fn (string $name, string $landmark, array $nodes): array => ['id' => 'region-'.$name, 'type' => 'layout.region',
            'props' => ['name' => $name, 'landmark' => $landmark]
                + ($landmark === 'none' ? [] : ['label' => ($this->areaName !== null ? ($this->areaName)($name) : null) ?? self::NAMES[$name] ?? $name]),
            'slots' => ['default' => $nodes]];
        $regions = [];
        $main = false;
        foreach ($template['areas'] as $area) {
            // The page's own part stands before what comes under it and before the footer.
            if (!$main && in_array($area, ['after', 'footer'], true)) {
                $regions[] = $region('main', 'main', []);
                $main = true;
            }
            $regions[] = $region($area, self::LANDMARKS[$area] ?? 'region', self::nodes($area, 'preset', $preset[$area] ?? null));
        }
        if (!$main) {
            $regions[] = $region('main', 'main', []);
        }

        return ['schema' => 'simai.composition.document', 'schema_version' => 1, 'id' => 'layout-'.$key, 'profile' => 'ui-layout', 'locale' => 'en',
            'root' => ['id' => 'layout-'.$key.'-shell', 'type' => 'layout.regions', 'slots' => ['regions' => $regions]]];
    }

    /**
     * The registry the place's document is checked with: the given one with the area block types joined (each a leaf whose
     * props are its params), so InheritedPageAssembly takes the nodes this reads.
     */
    public static function types(?TypeRegistry $base = null): TypeRegistry
    {
        $base ??= TypeRegistry::builtIn();
        $manifests = [];
        foreach (self::BLOCK_TYPES as $type) {
            if ($base->manifest($type) === null) {
                $manifests[] = ['type' => $type, 'version' => '1.0.0', 'category' => 'content', 'mode' => 'leaf', 'profiles' => ['ui-layout'],
                    'props_schema' => ['type' => 'object'], 'data_schema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) []],
                    'slots' => (object) []];
            }
        }

        return $manifests === [] ? $base : $base->withTypes($manifests);
    }

    /**
     * An area's content@1 value as nodes: one node a block, in order; anything else is no node.
     *
     * @return list<array<string, mixed>>
     */
    public static function nodes(string $area, string $ref, mixed $value): array
    {
        $nodes = [];
        foreach (is_array($value) && array_is_list($value) ? $value : [] as $index => $block) {
            if (!is_array($block) || !is_string($block['type'] ?? null)) {
                continue;
            }
            $node = ['id' => 'area-'.$area.'-'.substr(hash('sha256', $ref), 0, 12).'-'.$index, 'type' => $block['type']];
            if (is_array($block['params'] ?? null) && $block['params'] !== []) {
                $node['props'] = $block['params'];
            }
            $nodes[] = $node;
        }

        return $nodes;
    }

    private function stored(string $key, SettingSlot $slot): ?StoredSettingValue
    {
        try {
            return $this->settings->definitionOf($key) === null ? null : $this->settings->kept($key, $slot);
        } catch (Throwable) {
            return null;
        }
    }

    private static function slot(string $level, string $ref, ?string $locale): ?SettingSlot
    {
        try {
            if ($level === 'site') {
                return SettingSlot::site($ref, $locale);
            }
            [$site, $page] = array_pad(explode('#', $ref, 2), 2, '');
            if ($site === '' || $page === '') {
                return null;
            }

            return match ($level) {
                'section' => SettingSlot::section($site, $page, $locale),
                'page' => SettingSlot::page($site, $page, $locale),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }
}
