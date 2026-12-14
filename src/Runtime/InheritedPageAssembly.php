<?php

declare(strict_types=1);

namespace Larena\Layout\Runtime;

use Larena\Layout\Contracts\PageLayoutLevels;
use Larena\Layout\StructuredContent\DocumentHtml;
use Larena\Layout\StructuredContent\TypeRegistry;
use Larena\Layout\StructuredContent\Validator;

/**
 * Page assembly with inheritance: the layout of a place, the areas its levels set and the published page document
 * become one ui-layout document.
 *
 * The place is its chain of levels from the site down to the target (site, section…, page). Each level is asked once
 * through PageLayoutLevels; the rule is the one of the Framework's document port (composition-regions-v1 levels):
 * a value a level sets replaces the one above, a value it leaves out inherits, an empty value clears, and a lock on a
 * level forbids the levels below to change it (their value is left out and named in `refused`). The layout itself is
 * inherited by the same rule.
 *
 * The main region (landmark main, else the region named main) holds the page document's own nodes; no level may set
 * it. What the layout itself holds in a region is its preset (the theme's ready-made parts, state `preset`): it stands
 * where no level sets the area, and a level's own version — an empty one too — replaces it. Every other region gets the nodes its area resolves to. The marks (which level an area came from, its state and
 * whether a level above locked it) are answered beside the document, never written into it.
 *
 * It writes nothing and connects to nothing: the caller gives the levels and the page, and draws the answer.
 */
final class InheritedPageAssembly
{
    public const NAME = '/^[a-z][a-z0-9-]{0,31}$/D';

    public function __construct(
        private readonly PageLayoutLevels $levels,
        private readonly ?TypeRegistry $types = null,
    ) {
    }

    /** The same assembly over other levels (a host's own over its settings, such as a page's state with a template of its own). */
    public function withLevels(PageLayoutLevels $levels): self
    {
        return new self($levels, $this->types);
    }

    /**
     * @param  list<array{level: string, ref: string}>  $place  From the site down to the target.
     * @param  array<string, mixed>  $page  The published page document for this language.
     * @return array{
     *     document: ?array<string, mixed>,
     *     layout: ?array{ref: string, origin: string, origin_ref: string, state: string, locked: bool},
     *     areas: array<string, array{origin: ?string, origin_ref: ?string, state: string, locked: bool}>,
     *     refused: list<array{area: string, level: string, ref: string, reason: string}>,
     *     unplaced: list<string>,
     *     problems: list<array{code: string, path: string, message: string}>
     * }
     */
    public function assemble(array $place, string $language, array $page): array
    {
        $answer = ['document' => null, 'layout' => null, 'areas' => [], 'refused' => [], 'unplaced' => [], 'problems' => []];
        if (! self::validPlace($place)) {
            return self::fail($answer, 'place_invalid', 'The place is a list of levels with refs, from the site down');
        }
        $root = self::root($page);
        if ($root === null) {
            return self::fail($answer, 'page_invalid', 'The page is a document with a root node');
        }

        $target = count($place) - 1;
        $levels = [];
        foreach ($place as $index => $step) {
            $levels[$index] = self::levelValues($this->levels->level($step['level'], $step['ref'], $language));
        }

        [$layout, $answer['refused']] = $this->resolveLayout($place, $levels, $target);
        if ($layout === null) {
            return self::fail($answer, 'layout_missing', 'No level of the place sets a layout');
        }
        $answer['layout'] = $layout;
        $skeleton = $this->levels->layout($layout['ref']);
        $regions = is_array($skeleton) ? self::regionPaths($skeleton) : null;
        if ($skeleton === null || $regions === null || $regions === []) {
            return self::fail($answer, 'layout_unknown', 'The layout '.$layout['ref'].' is not a document with regions');
        }
        $names = [];
        $main = null;
        foreach ($regions as $path) {
            $region = self::at($skeleton, $path);
            $name = $region['props']['name'] ?? null;
            if (! is_string($name)) {
                return self::fail($answer, 'layout_unknown', 'A region of '.$layout['ref'].' has no name');
            }
            $names[$name] = $path;
            if (($region['props']['landmark'] ?? null) === 'main') {
                $main ??= $name;
            }
        }
        $main ??= isset($names['main']) ? 'main' : null;
        if ($main === null) {
            return self::fail($answer, 'layout_without_main', 'The layout '.$layout['ref'].' has no main region for the page');
        }

        // What the layout itself holds in a region is its preset (a theme's ready-made parts): it stands where no level
        // sets the area, and goes where one does.
        $presets = [];
        foreach ($names as $name => $path) {
            $held = self::at($skeleton, $path)['slots']['default'] ?? [];
            $presets[$name] = is_array($held) && array_is_list($held) ? array_values(array_filter($held, 'is_array')) : [];
            $skeleton = self::fill($skeleton, $path, []);
        }
        $ids = [];
        $clash = false;
        self::collectIds($skeleton['root'], $ids, $clash);
        $pageNodes = is_array($root['slots']['default'] ?? null) ? array_values($root['slots']['default']) : [];
        self::collectIds($pageNodes, $ids, $clash);

        $document = $skeleton;
        foreach ($names as $name => $path) {
            if ($name === $main) {
                $answer['areas'][$name] = ['origin' => $place[$target]['level'], 'origin_ref' => $place[$target]['ref'], 'state' => 'replaced', 'locked' => false];
                $document = self::fill($document, $path, $pageNodes);

                continue;
            }
            [$nodes, $mark, $refused] = self::resolveArea($name, $place, $levels, $target);
            array_push($answer['refused'], ...$refused);
            if ($mark['state'] === 'unset' && ($presets[$name] ?? []) !== []) {
                $nodes = $presets[$name];
                $mark['state'] = 'preset';
            }
            $taken = $ids;
            $clash = false;
            self::collectIds($nodes, $taken, $clash);
            if ($clash) {
                $answer['refused'][] = ['area' => $name, 'level' => (string) $mark['origin'], 'ref' => (string) $mark['origin_ref'], 'reason' => 'id_clash'];
                $mark['state'] = 'dropped';
                $nodes = [];
            } else {
                $ids = $taken;
            }
            $answer['areas'][$name] = $mark;
            $document = self::fill($document, $path, $nodes);
        }
        foreach ($place as $index => $step) {
            foreach (array_keys($levels[$index]['areas']) as $name) {
                if ($name === $main && isset($names[$name])) {
                    $answer['refused'][] = ['area' => $name, 'level' => $step['level'], 'ref' => $step['ref'], 'reason' => 'main_is_the_page'];
                } elseif (! isset($names[$name]) && ! in_array($name, $answer['unplaced'], true)) {
                    $answer['unplaced'][] = $name;
                }
            }
        }

        $document['id'] = is_string($page['id'] ?? null) ? $page['id'] : ($document['id'] ?? 'page');
        $document['locale'] = $language;
        $problems = Validator::validate(DocumentHtml::objects($document), $this->types);
        if ($problems !== []) {
            $answer['problems'] = $problems;

            return $answer;
        }
        $answer['document'] = $document;

        return $answer;
    }

    /**
     * @param  list<array{level: string, ref: string}>  $place
     * @param  array<int, array{layout: ?string, layout_locked: bool, areas: array<string, list<array<string, mixed>>>, locked: list<string>}>  $levels
     * @return array{0: ?array{ref: string, origin: string, origin_ref: string, state: string, locked: bool}, 1: list<array{area: string, level: string, ref: string, reason: string}>}
     */
    private function resolveLayout(array $place, array $levels, int $target): array
    {
        $found = null;
        $lockedAt = null;
        $refused = [];
        foreach ($place as $index => $step) {
            $ref = $levels[$index]['layout'];
            if ($ref !== null && $lockedAt !== null) {
                $refused[] = ['area' => '', 'level' => $step['level'], 'ref' => $step['ref'], 'reason' => 'locked_above'];
            } elseif ($ref !== null) {
                $found = ['ref' => $ref, 'index' => $index];
            }
            if ($levels[$index]['layout_locked'] && $lockedAt === null) {
                $lockedAt = $index;
            }
        }
        if ($found === null) {
            return [null, $refused];
        }

        return [[
            'ref' => $found['ref'],
            'origin' => $place[$found['index']]['level'],
            'origin_ref' => $place[$found['index']]['ref'],
            'state' => $found['index'] === $target ? 'replaced' : 'inherited',
            'locked' => $lockedAt !== null && $lockedAt < $target,
        ], $refused];
    }

    /**
     * @param  list<array{level: string, ref: string}>  $place
     * @param  array<int, array{layout: ?string, layout_locked: bool, areas: array<string, list<array<string, mixed>>>, locked: list<string>}>  $levels
     * @return array{0: list<array<string, mixed>>, 1: array{origin: ?string, origin_ref: ?string, state: string, locked: bool}, 2: list<array{area: string, level: string, ref: string, reason: string}>}
     */
    private static function resolveArea(string $name, array $place, array $levels, int $target): array
    {
        $nodes = [];
        $from = null;
        $lockedAt = null;
        $refused = [];
        foreach ($place as $index => $step) {
            if (array_key_exists($name, $levels[$index]['areas'])) {
                if ($lockedAt !== null) {
                    $refused[] = ['area' => $name, 'level' => $step['level'], 'ref' => $step['ref'], 'reason' => 'locked_above'];
                } else {
                    $nodes = $levels[$index]['areas'][$name];
                    $from = $index;
                }
            }
            if ($lockedAt === null && in_array($name, $levels[$index]['locked'], true)) {
                $lockedAt = $index;
            }
        }
        $state = match (true) {
            $from === null => 'unset',
            $from !== $target => 'inherited',
            $nodes === [] => 'cleared',
            default => 'replaced',
        };

        return [$nodes, [
            'origin' => $from === null ? null : $place[$from]['level'],
            'origin_ref' => $from === null ? null : $place[$from]['ref'],
            'state' => $state,
            'locked' => $lockedAt !== null && $lockedAt < $target,
        ], $refused];
    }

    /**
     * What a level answered, kept to its shape: a malformed area or lock is left out rather than trusted.
     *
     * @param  array<string, mixed>  $value
     * @return array{layout: ?string, layout_locked: bool, areas: array<string, list<array<string, mixed>>>, locked: list<string>}
     */
    private static function levelValues(array $value): array
    {
        $areas = [];
        foreach (is_array($value['areas'] ?? null) ? $value['areas'] : [] as $name => $nodes) {
            if (is_string($name) && preg_match(self::NAME, $name) === 1 && is_array($nodes) && array_is_list($nodes)
                && array_filter($nodes, static fn (mixed $node): bool => ! is_array($node)) === []) {
                $areas[$name] = $nodes;
            }
        }
        $layout = $value['layout'] ?? null;

        return [
            'layout' => is_string($layout) && $layout !== '' ? $layout : null,
            'layout_locked' => ($value['layout_locked'] ?? false) === true,
            'areas' => $areas,
            'locked' => array_values(array_filter(is_array($value['locked'] ?? null) ? $value['locked'] : [], 'is_string')),
        ];
    }

    /** @param  array<mixed>  $place */
    private static function validPlace(array $place): bool
    {
        if ($place === [] || ! array_is_list($place)) {
            return false;
        }
        foreach ($place as $step) {
            if (! is_array($step) || ! is_string($step['level'] ?? null) || $step['level'] === ''
                || ! is_string($step['ref'] ?? null) || $step['ref'] === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>|null
     */
    private static function root(array $document): ?array
    {
        $root = $document['root'] ?? null;

        return is_array($root) && is_string($root['type'] ?? null) ? $root : null;
    }

    /**
     * The paths of the regions of the first layout.regions in the layout, in document order.
     *
     * @param  array<string, mixed>  $layout
     * @return list<list<string|int>>|null
     */
    private static function regionPaths(array $layout): ?array
    {
        if (self::root($layout) === null) {
            return null;
        }
        $queue = [[['root'], $layout['root']]];
        while ($queue !== []) {
            [$path, $node] = array_shift($queue);
            if (($node['type'] ?? null) === 'layout.regions') {
                $paths = [];
                foreach (is_array($node['slots']['regions'] ?? null) ? $node['slots']['regions'] : [] as $index => $region) {
                    if (is_array($region) && ($region['type'] ?? null) === 'layout.region') {
                        $paths[] = [...$path, 'slots', 'regions', $index];
                    }
                }

                return $paths;
            }
            foreach (is_array($node['slots'] ?? null) ? $node['slots'] : [] as $slot => $children) {
                foreach (is_array($children) ? $children : [] as $index => $child) {
                    if (is_array($child)) {
                        $queue[] = [[...$path, 'slots', $slot, $index], $child];
                    }
                }
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  list<string|int>  $path
     * @return array<string, mixed>
     */
    private static function at(array $document, array $path): array
    {
        $node = $document;
        foreach ($path as $key) {
            $node = $node[$key];
        }

        return $node;
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  list<string|int>  $path
     * @param  list<array<string, mixed>>  $nodes
     * @return array<string, mixed>
     */
    private static function fill(array $document, array $path, array $nodes): array
    {
        $node = &$document;
        foreach ($path as $key) {
            $node = &$node[$key];
        }
        $node['slots']['default'] = $nodes;
        unset($node);

        return $document;
    }

    /** @param  array<string, true>  $ids */
    private static function collectIds(mixed $node, array &$ids, ?bool &$clash): void
    {
        if (! is_array($node)) {
            return;
        }
        if (array_is_list($node)) {
            foreach ($node as $child) {
                self::collectIds($child, $ids, $clash);
            }

            return;
        }
        $id = $node['id'] ?? null;
        if (is_string($id)) {
            if (isset($ids[$id])) {
                $clash = true;
            }
            $ids[$id] = true;
        }
        foreach (is_array($node['slots'] ?? null) ? $node['slots'] : [] as $children) {
            self::collectIds($children, $ids, $clash);
        }
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private static function fail(array $answer, string $code, string $message): array
    {
        $answer['problems'][] = ['code' => $code, 'path' => '', 'message' => $message];

        return $answer;
    }
}
