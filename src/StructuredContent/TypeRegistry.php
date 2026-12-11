<?php

declare(strict_types=1);

namespace Larena\Layout\StructuredContent;

use RuntimeException;

/**
 * The SIMAI Framework's built-in Composition types: their manifests (data and props schemas, slots, presentation,
 * renderer, assets) as the Framework ships them in its delivery's contract files: composition-types.v1.json (the
 * manifests) and composition-blocks.v1.json (the parameter sets a manifest names).
 *
 * builtIn() reads the copies of those two files in resources/structured-content: the delivery's own files, byte for
 * byte, of the pair Larena pins (tests/Fixtures/structured-content-conformance/PIN.json names the delivery, the
 * ui-source revision and the hashes). Layout has no path of its own to an installed delivery; fromContracts() reads
 * the same two files from any directory, so a host that knows where the delivery lies can read them there.
 *
 * TEMPORARY: the copies in resources/structured-content stay until Root hands Layout the path to the manifests of
 * the installed delivery (an open method for the delivery root in larena/ui, the next batch); from then on the
 * registry is read from the delivery itself and the copies go.
 *
 * A type's parameter sets (parameter_sets: background, spacing, width, grid, alignment, breakout, visibility) join
 * its props here, as the Framework's createRegistry joins them: a property the type declares itself wins, and the
 * properties stand in key order, which is the order their classes are printed in.
 */
final class TypeRegistry
{
    // An item type and the one parent it stands in: the Framework's CONTENT_ITEM_PARENTS (builtins.mjs), which no
    // contract file carries. TEMPORARY: a copy of Layout's own, removed when the Framework publishes the required
    // parents in its contract; from then on they are read with the manifests.
    private const ITEM_PARENTS = ['content.list-item' => 'content.list', 'content.tab' => 'content.tabs', 'content.step' => 'content.steps'];

    /** @var array<string, array<string, mixed>> */
    private array $types;

    /** @var array<string, string> an item type and the one parent it stands in */
    private array $itemParents;

    private static ?self $builtIn = null;

    /** @var array<string, array<string, string>>|null the editor's words by language, read when first asked */
    private ?array $words = null;

    private string $directory = '';

    /** @var array<string, mixed> the parameter sets of composition-blocks, for the types joined later */
    private array $sets = [];

    /** @var array<string, array<string, mixed>> the Framework's data shapes (composition-blocks data.shapes), by name */
    private array $shapes = [];

    /** @var array<string, array<string, string>> the joined types' words by language (withTypes) */
    private array $ownWords = [];

    /**
     * @param array<string, array<string, mixed>> $types
     * @param array<string, string> $itemParents
     */
    private function __construct(array $types, array $itemParents)
    {
        $this->types = $types;
        $this->itemParents = $itemParents;
    }

    public static function builtIn(): self
    {
        return self::$builtIn ??= self::fromContracts(dirname(__DIR__, 2).'/resources/structured-content');
    }

    /** The registry of the contract files in a directory: a delivery's distr/core/contracts, or a copy of it. */
    public static function fromContracts(string $directory): self
    {
        $read = static function (string $name, string $schema) use ($directory): array {
            $data = json_decode((string) @file_get_contents(rtrim($directory, '/').'/'.$name), true);
            if (! is_array($data) || ($data['schema'] ?? null) !== $schema || ($data['schema_version'] ?? null) !== 1) {
                throw new RuntimeException('structured_content_types_unreadable:'.$name);
            }

            return $data;
        };
        $entries = $read('composition-types.v1.json', 'simai.composition.type-registry')['entries'] ?? null;
        $blocks = $read('composition-blocks.v1.json', 'simai.composition.blocks');
        $sets = $blocks['parameter_sets']['sets'] ?? null;
        $shapes = $blocks['data']['shapes'] ?? null;
        if (! is_array($entries) || ! is_array($sets) || ! is_array($shapes)) {
            throw new RuntimeException('structured_content_types_invalid');
        }
        $types = [];
        foreach ($entries as $manifest) {
            if (! is_array($manifest) || ! is_string($manifest['type'] ?? null) || isset($types[$manifest['type']])) {
                throw new RuntimeException('structured_content_types_invalid');
            }
            $types[$manifest['type']] = self::withParameterSets($manifest, $sets);
        }

        $registry = new self($types, self::ITEM_PARENTS);
        $registry->directory = rtrim($directory, '/');
        $registry->sets = $sets;
        $registry->shapes = $shapes;

        return $registry;
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, mixed> $sets
     * @return array<string, mixed>
     */
    private static function withParameterSets(array $manifest, array $sets): array
    {
        $schema = is_array($manifest['props_schema'] ?? null) ? $manifest['props_schema'] : [];
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $added = false;
        foreach (is_array($manifest['parameter_sets'] ?? null) ? $manifest['parameter_sets'] : [] as $name) {
            $set = is_string($name) ? ($sets[$name]['properties'] ?? null) : null;
            foreach (is_array($set) ? $set : [] as $key => $property) {
                if (! array_key_exists($key, $properties)) {
                    $properties[$key] = $property;
                    $added = true;
                }
            }
        }
        if ($added) {
            $schema = ['type' => 'object', 'additionalProperties' => false, ...$schema];
        }
        if (is_array($manifest['props_schema'] ?? null) || $added) {
            // The Framework keeps a manifest canonical: the properties in key order.
            ksort($properties, SORT_STRING);
            $schema['properties'] = $properties;
            $manifest['props_schema'] = $schema;
        }

        return $manifest;
    }

    /**
     * This registry with types of a host's joined (the program blocks packages declare, Blocks\BlockRegistry, each
     * checked there against the Framework's manifest schema): their parameter sets are joined as the built-in
     * types' are, and their words name them in label(). A type already here is never replaced.
     *
     * @param list<array<string, mixed>> $manifests
     * @param array<string, array<string, string>> $words language => word key => text
     */
    public function withTypes(array $manifests, array $words = []): self
    {
        $joined = clone $this;
        foreach ($manifests as $manifest) {
            $type = $manifest['type'] ?? null;
            if (! is_string($type) || isset($joined->types[$type])) {
                throw new RuntimeException('structured_content_type_joined_twice');
            }
            $joined->types[$type] = self::withParameterSets($manifest, $this->sets);
        }
        foreach ($words as $language => $texts) {
            $joined->ownWords[$language] = [...($joined->ownWords[$language] ?? []), ...$texts];
        }

        return $joined;
    }

    /**
     * The Framework's data shapes a block's data_bindings and runtime states name (composition-blocks data.shapes:
     * each with its JSON Schema), by name.
     *
     * @return array<string, array<string, mixed>>
     */
    public function dataShapes(): array
    {
        return $this->shapes;
    }

    /** @return list<string> every type, in the order the contract and the host gave them */
    public function types(): array
    {
        return array_keys($this->types);
    }

    /** @return array<string, mixed>|null */
    public function manifest(mixed $type): ?array
    {
        return is_string($type) ? ($this->types[$type] ?? null) : null;
    }

    public function itemParent(mixed $type): ?string
    {
        return is_string($type) ? ($this->itemParents[$type] ?? null) : null;
    }

    /**
     * A type's name as the block editor shows it to a person (the manifest's catalogue.label_key in the delivery's
     * composition-editor-words.v1.json), in the language asked, else in English; a type the editor's catalogue does
     * not name, and any type where the words file is not there, is named by its type id.
     */
    public function label(mixed $type, string $locale = 'en'): string
    {
        if (! is_string($type)) {
            return '';
        }
        $key = $this->types[$type]['catalogue']['label_key'] ?? null;
        if (! is_string($key)) {
            return $type;
        }
        if ($this->words === null) {
            $data = json_decode((string) @file_get_contents($this->directory.'/composition-editor-words.v1.json'), true);
            $words = is_array($data) && ($data['schema'] ?? null) === 'simai.composition.editor-words' ? ($data['words'] ?? null) : null;
            $this->words = is_array($words) ? $words : [];
        }
        $language = strtolower(explode('-', str_replace('_', '-', $locale))[0]);
        foreach ([$language, 'en'] as $one) {
            $label = $this->ownWords[$one][$key] ?? $this->words[$one][$key] ?? null;
            if (is_string($label) && trim($label) !== '') {
                return $label;
            }
        }

        return $type;
    }
}
