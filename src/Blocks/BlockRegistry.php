<?php

declare(strict_types=1);

namespace Larena\Layout\Blocks;

use Closure;
use Larena\Layout\Contracts\BlockServerRenderer;
use Larena\Layout\StructuredContent\DocumentHtml;
use Larena\Layout\StructuredContent\Renderer;
use Larena\Layout\StructuredContent\TypeRegistry;
use Larena\Layout\StructuredContent\Validator;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * The program blocks the installed packages declare: each package's blocks.yaml, held to the pinned Framework's type
 * manifest schema and to Larena's rules, joined to the Framework's built-in types.
 *
 *     blocks:
 *       storage.news-list:                 # <package>.<name>: the namespace is the package's name
 *         version: 1.0.0                   # the block's own version, a data field (names carry no version)
 *         category: smart
 *         mode: leaf
 *         profiles: [ui-layout]
 *         data_schema: { type: object, additionalProperties: false, properties: {} }
 *         props_schema: { type: object, additionalProperties: false, properties: { limit: { type: integer, minimum: 1, maximum: 50 } } }
 *         presentation: { views: [default], presets: [], modifiers: [] }
 *         slots: {}
 *         renderer: { kind: custom-element, name: sf-list-feed }   # a ready SIMAI Framework element only
 *         assets: []
 *         capabilities: [html]
 *         catalogue: { group: data, label_key: storage.block.news_list }
 *         data_bindings: { items: { shapes: [cards] } }
 *         server: Larena\Storage\Site\NewsListBlock               # Larena only: BlockServerRenderer of the owner
 *     words:
 *       ru: { storage.block.news_list: Список новостей }
 *       en: { storage.block.news_list: News list }
 *
 * Every key of a block but `server` is a field of the Framework's type manifest (composition-type-manifest schema of
 * the pinned delivery; `schema` and `schema_version` are added here). On top of the schema Larena asks:
 * - the type's namespace is the package's name and no built-in type's namespace; no type is declared twice;
 * - the view is a ready Framework element (renderer kind custom-element, an sf-* tag): a package writes no renderer
 *   of its own in JavaScript (decision 2026-11-10); a site block (composed) is not a package's;
 * - the catalogue names its group (one of the Framework's fixed groups or the namespace) and its word, and every word
 *   a block names is the package's (in its namespace) with an English text in the file;
 * - data bindings and runtime states name the Framework's data shapes (the delivery's composition-blocks data.shapes,
 *   read with the built-in types);
 * - data and props schemas use only the JSON Schema the Framework's renderer reads (as the Validator does), props are
 *   closed and printable as an element's attributes (no event handler, class, style, id, is or slot);
 * - variants are valid nodes of the type;
 * - `server`, when there is one, names a class that implements BlockServerRenderer.
 *
 * A package registers its file where Layout is installed (declare()); files are read once, when the registry is first
 * asked. A file that cannot be read and a block that breaks a rule are left out and listed in problems(): a package's
 * mistake never stops a page or the application.
 */
final class BlockRegistry
{
    public const string PACKAGE_PATTERN = '/\A[a-z0-9][a-z0-9-]*\/([a-z][a-z0-9-]*)\z/D';

    public const string TYPE_PATTERN = '/\A[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+\z/D';

    /** The Framework's fixed catalogue groups (catalogue.mjs CATALOGUE_GROUPS; the manifest schema names them). */
    public const array GROUPS = ['text', 'media', 'elements', 'layout', 'page-parts', 'marketing', 'data', 'forms'];

    /** The JSON Schema keywords the Framework's renderer reads in data and props (JsonSchema), and annotations. */
    private const array SCHEMA_KEYWORDS = ['oneOf', 'const', 'enum', 'type', 'minLength', 'maxLength', 'pattern', 'minimum', 'maximum',
        'minItems', 'maxItems', 'uniqueItems', 'items', 'required', 'minProperties', 'additionalProperties', 'patternProperties',
        'properties', 'default', 'title', 'description', 'examples'];

    /** Props are printed as an element's attributes: no handler, and nothing a page's own rules own. */
    private const array PROP_NAMES_FORBIDDEN = ['class', 'style', 'id', 'is', 'slot'];

    private const string PROP_NAME = '/\A[a-z][a-z0-9_-]{0,63}\z/D';

    private const string WORD_KEY = '/\A[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*\z/D';

    private const string LANGUAGE = '/\A[a-z]{2,8}\z/D';

    private const string ELEMENT = '/\Asf-[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/D';

    private const int MAX_BLOCKS = 200;

    private const int MAX_WORD = 200;

    /** @var array<string, string> package => blocks.yaml */
    private array $sources = [];

    private ?TypeRegistry $types = null;

    /** @var array<string, stdClass> type => manifest as JSON writes it */
    private array $manifests = [];

    /** @var array<string, array{package: string, server: ?string}> */
    private array $owners = [];

    /** @var array<string, array<string, string>> language => key => text */
    private array $words = [];

    /** @var list<string> */
    private array $problems = [];

    /** @var array<string, BlockServerRenderer|null> */
    private array $servers = [];

    /** @var Closure(class-string): object */
    private readonly Closure $make;

    /** @var array<string, mixed>|null */
    private ?array $schema = null;

    /** The Framework's own name of the type manifest format, as its schema lists it. */
    private const string MANIFEST_FORMAT = 'simai.composition.type-manifest';

    /** The reasons a program block is not drawn by its server class, as the log names them. */
    public const array NOT_DRAWN = ['server_unavailable', 'failed', 'empty', 'wrong_element'];

    /**
     * @param (Closure(class-string): object)|null $make how a block's server class is made (the container)
     * @param LoggerInterface|null $log where a block its server class did not draw is told (report())
     */
    public function __construct(private readonly ?TypeRegistry $base = null, ?Closure $make = null, private readonly ?string $schemaPath = null,
        private readonly ?LoggerInterface $log = null)
    {
        $this->make = $make ?? static fn (string $class): object => new $class();
    }

    /** A package's blocks.yaml. Declaring again replaces the package's file. */
    public function declare(string $package, string $path): void
    {
        $this->sources[$package] = $path;
        $this->types = null;
    }

    /** @return array<string, string> package => file */
    public function sources(): array
    {
        return $this->sources;
    }

    /** The Framework's built-in types with every valid program block. */
    public function types(): TypeRegistry
    {
        if ($this->types === null) {
            $this->load();
        }

        return $this->types ?? $this->baseTypes();
    }

    /**
     * The valid program blocks' manifests, as a host gives them to the block editor (its `types`): JSON objects
     * where the Framework writes objects, in type order.
     *
     * @return array<string, stdClass>
     */
    public function manifests(): array
    {
        $this->types();

        return $this->manifests;
    }

    /** @return array{package: string, server: ?string}|null who declared a type, and its server class */
    public function owner(string $type): ?array
    {
        $this->types();

        return $this->owners[$type] ?? null;
    }

    /** @return array<string, array<string, string>> the blocks' words, by language (the editor's `words`) */
    public function words(): array
    {
        $this->types();

        return $this->words;
    }

    /** @return list<string> what was left out: `package:code` or `package:type:code[:path]` */
    public function problems(): array
    {
        $this->types();

        return $this->problems;
    }

    /** The server drawing of a program block, null for a type that has none (it is drawn as its element). */
    public function server(string $type): ?BlockServerRenderer
    {
        $class = $this->owner($type)['server'] ?? null;
        if ($class === null) {
            return null;
        }
        if (! array_key_exists($type, $this->servers)) {
            try {
                $made = ($this->make)($class);
            } catch (Throwable) {
                $made = null;
            }
            $this->servers[$type] = $made instanceof BlockServerRenderer ? $made : null;
        }

        return $this->servers[$type];
    }

    /**
     * A program block its server class did not draw (the page is refused whole): one log entry naming the block, its
     * package, the class and the reason — server_unavailable (the class could not be made), failed (it threw; only the
     * exception's class is told), empty (it answered null), wrong_element (its answer is not one element of the
     * declared tag). Nothing of the page, the node or the exception's message is written.
     */
    public function report(string $type, string $reason, ?Throwable $failure = null): void
    {
        $owner = $this->owner($type);
        $this->log?->error('layout_program_block_not_drawn', ['block' => $type, 'package' => $owner['package'] ?? '',
            'renderer' => $owner['server'] ?? '', 'reason' => $reason, ...($failure !== null ? ['failure' => $failure::class] : [])]);
    }

    /** A page drawer over these types: the Document's blocks, the Framework's and the packages'. */
    public function documents(): DocumentHtml
    {
        return new DocumentHtml(new Renderer(blocks: $this), $this->types());
    }

    private function baseTypes(): TypeRegistry
    {
        return $this->base ?? TypeRegistry::builtIn();
    }

    private function load(): void
    {
        $base = $this->baseTypes();
        $this->manifests = [];
        $this->owners = [];
        $this->words = [];
        $this->problems = [];
        $this->servers = [];
        $reserved = [];
        foreach ($base->types() as $type) {
            $reserved[explode('.', $type)[0]] = true;
        }
        $accepted = [];
        ksort($this->sources, SORT_STRING);
        foreach ($this->sources as $package => $path) {
            if (preg_match(self::PACKAGE_PATTERN, $package, $match) !== 1) {
                $this->problems[] = $package.':package_invalid';

                continue;
            }
            $namespace = $match[1];
            if (isset($reserved[$namespace])) {
                $this->problems[] = $package.':namespace_reserved';

                continue;
            }
            try {
                $parsed = is_file($path) ? Yaml::parseFile($path, Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE) : null;
            } catch (Throwable) {
                $parsed = null;
            }
            if (! $parsed instanceof stdClass) {
                $this->problems[] = $package.':blocks_unreadable';

                continue;
            }
            foreach (array_keys(get_object_vars($parsed)) as $key) {
                if (! in_array($key, ['blocks', 'words'], true)) {
                    $this->problems[] = $package.':field_unknown:'.$key;
                }
            }
            $words = $this->fileWords($package, $namespace, $parsed->words ?? null);
            $blocks = $parsed->blocks ?? null;
            if (! $blocks instanceof stdClass) {
                $this->problems[] = $package.':blocks_section_invalid';

                continue;
            }
            $entries = get_object_vars($blocks);
            if (count($entries) > self::MAX_BLOCKS) {
                $this->problems[] = $package.':blocks_too_many';

                continue;
            }
            $kept = false;
            foreach ($entries as $type => $entry) {
                $type = (string) $type;
                if (isset($accepted[$type])) {
                    $this->problems[] = $package.':'.$type.':declared_twice';

                    continue;
                }
                $made = $this->block($package, $namespace, $type, $entry, $words, $base);
                if ($made === null) {
                    continue;
                }
                $accepted[$type] = $made;
                $this->owners[$type] = ['package' => $package, 'server' => $made['server']];
                $this->manifests[$type] = $made['manifest'];
                $kept = true;
            }
            if ($kept) {
                foreach ($words as $language => $texts) {
                    $this->words[$language] = [...($this->words[$language] ?? []), ...$texts];
                }
            }
        }
        ksort($this->manifests, SORT_STRING);
        ksort($this->owners, SORT_STRING);
        $types = $base->withTypes(array_values(array_map(static fn (array $made): array => $made['array'], $accepted)), $this->words);
        // A variant is a node of its type: held to the joined registry, as the Framework validates a manifest's
        // variants against the registry it joins.
        foreach ($accepted as $type => $made) {
            $wrong = self::variantProblems($made['array'], $types);
            if ($wrong !== null) {
                $this->problems[] = $made['package'].':'.$type.':variant_invalid:'.$wrong;
                unset($accepted[$type], $this->manifests[$type], $this->owners[$type]);
            }
        }
        $this->types = $accepted === [] ? $base
            : $base->withTypes(array_values(array_map(static fn (array $made): array => $made['array'], $accepted)), $this->words);
    }

    /**
     * One block of a file: its manifest (JSON form and array form) and server class, or null with the problem told.
     *
     * @param array<string, array<string, string>> $words
     * @return array{package: string, manifest: stdClass, array: array<string, mixed>, server: ?string}|null
     */
    private function block(string $package, string $namespace, string $type, mixed $entry, array $words, TypeRegistry $base): ?array
    {
        $at = $package.':'.$type.':';
        if (preg_match(self::TYPE_PATTERN, $type) !== 1 || explode('.', $type)[0] !== $namespace) {
            $this->problems[] = $at.'type_not_in_namespace';

            return null;
        }
        if ($base->manifest($type) !== null) {
            $this->problems[] = $at.'declared_twice';

            return null;
        }
        if (! $entry instanceof stdClass) {
            $this->problems[] = $at.'block_invalid';

            return null;
        }
        $server = $entry->server ?? null;
        $manifest = new stdClass();
        $manifest->schema = self::MANIFEST_FORMAT;
        $manifest->schema_version = 1;
        $manifest->type = $type;
        foreach (get_object_vars($entry) as $key => $value) {
            if ($key !== 'server') {
                $manifest->{$key} = $value;
            }
        }
        if (property_exists($entry, 'type') && $entry->type !== $type) {
            $this->problems[] = $at.'type_mismatch';

            return null;
        }
        /** @var array<string, mixed> $array */
        $array = json_decode((string) json_encode($manifest, JSON_PRESERVE_ZERO_FRACTION), true);
        $found = ContractSchema::validate($array, $this->schema());
        if ($found !== []) {
            $this->problems[] = $at.'manifest_invalid:'.$found[0]['code'].':'.$found[0]['path'];

            return null;
        }
        $wrong = self::larenaRule($array, $namespace, $words, array_keys($base->dataShapes()));
        if ($wrong !== null) {
            $this->problems[] = $at.$wrong;

            return null;
        }
        if ($server !== null && (! is_string($server) || ! class_exists($server) || ! is_subclass_of($server, BlockServerRenderer::class))) {
            $this->problems[] = $at.'server_invalid';

            return null;
        }

        return ['package' => $package, 'manifest' => $manifest, 'array' => $array, 'server' => is_string($server) ? $server : null];
    }

    /**
     * Larena's rules on top of the Framework's schema: the first broken one, or null.
     *
     * @param array<string, mixed> $manifest
     * @param array<string, array<string, string>> $words
     * @param list<string> $shapes the Framework's data shapes (composition-blocks data.shapes)
     */
    private static function larenaRule(array $manifest, string $namespace, array $words, array $shapes): ?string
    {
        $renderer = $manifest['renderer'];
        if ($renderer['kind'] !== 'custom-element' || preg_match(self::ELEMENT, (string) $renderer['name']) !== 1) {
            return 'renderer_not_framework_element';
        }
        if (array_key_exists('composed', $manifest) || array_key_exists('exposed', $manifest)) {
            return 'composed_not_a_package_block';
        }
        $catalogue = $manifest['catalogue'] ?? null;
        if (! is_array($catalogue) || ! is_string($catalogue['label_key'] ?? null)) {
            return 'catalogue_word_missing';
        }
        foreach ([$catalogue['group'], ...(is_array($catalogue['also_in'] ?? null) ? $catalogue['also_in'] : [])] as $group) {
            if (! in_array($group, self::GROUPS, true) && $group !== $namespace) {
                return 'catalogue_group_unknown';
            }
        }
        foreach (self::wordKeys($manifest) as $key) {
            if (! str_starts_with($key, $namespace.'.')) {
                return 'word_not_in_namespace:'.$key;
            }
            if (! isset($words['en'][$key])) {
                return 'word_missing:'.$key;
            }
        }
        foreach (is_array($manifest['data_bindings'] ?? null) ? $manifest['data_bindings'] : [] as $target => $binding) {
            if (preg_match('/\A[a-z][a-z0-9_]{0,31}\z/D', (string) $target) !== 1) {
                return 'data_binding_target_invalid';
            }
            foreach ($binding['shapes'] as $shape) {
                if (! in_array($shape, $shapes, true)) {
                    return 'data_shape_unknown:'.$shape;
                }
            }
        }
        $runtime = is_array($manifest['runtime'] ?? null) ? $manifest['runtime'] : [];
        foreach (['publishes', 'accepts'] as $side) {
            foreach (is_array($runtime[$side] ?? null) ? $runtime[$side] : [] as $state) {
                if (! in_array($state['shape'], $shapes, true)) {
                    return 'data_shape_unknown:'.$state['shape'];
                }
            }
        }
        foreach (['data_schema', 'props_schema'] as $key) {
            $wrong = self::schemaKeywords($manifest[$key], 0);
            if ($wrong !== null) {
                return $key.'_keyword_unsupported:'.$wrong;
            }
        }
        $props = $manifest['props_schema'];
        if (($props['type'] ?? null) !== 'object' || ($props['additionalProperties'] ?? null) !== false) {
            return 'props_schema_open';
        }
        foreach (array_keys(is_array($props['properties'] ?? null) ? $props['properties'] : []) as $name) {
            $name = (string) $name;
            if (preg_match(self::PROP_NAME, $name) !== 1 || str_starts_with($name, 'on') || in_array($name, self::PROP_NAMES_FORBIDDEN, true)) {
                return 'prop_name_not_an_attribute:'.$name;
            }
        }
        if (isset($props['patternProperties'])) {
            return 'props_schema_open';
        }

        return null;
    }

    /**
     * Every word key a manifest names.
     *
     * @param array<string, mixed> $manifest
     * @return list<string>
     */
    private static function wordKeys(array $manifest): array
    {
        $keys = [];
        foreach (['label_key', 'help_key'] as $key) {
            if (is_string($manifest['catalogue'][$key] ?? null)) {
                $keys[] = $manifest['catalogue'][$key];
            }
        }
        foreach (is_array($manifest['slots'] ?? null) ? $manifest['slots'] : [] as $slot) {
            foreach (['label_key', 'empty_key'] as $key) {
                if (is_string($slot[$key] ?? null)) {
                    $keys[] = $slot[$key];
                }
            }
        }
        foreach (is_array($manifest['data_bindings'] ?? null) ? $manifest['data_bindings'] : [] as $binding) {
            if (is_string($binding['empty_key'] ?? null)) {
                $keys[] = $binding['empty_key'];
            }
        }
        foreach (is_array($manifest['variants'] ?? null) ? $manifest['variants'] : [] as $variant) {
            $keys[] = (string) $variant['label_key'];
        }

        return array_values(array_unique($keys));
    }

    /** The first keyword of a data or props schema the shared reader does not read, or null. */
    private static function schemaKeywords(mixed $schema, int $depth): ?string
    {
        if (! is_array($schema) || $depth > 32) {
            return $depth > 32 ? 'depth' : null;
        }
        foreach ($schema as $keyword => $value) {
            $keyword = (string) $keyword;
            if (! in_array($keyword, self::SCHEMA_KEYWORDS, true) && ! str_starts_with($keyword, 'x-')) {
                return $keyword;
            }
            if ($keyword === 'additionalProperties' && ! is_bool($value)) {
                return 'additionalProperties';
            }
            $children = match ($keyword) {
                'properties', 'patternProperties' => is_array($value) ? array_values($value) : [],
                'items' => [$value],
                'oneOf' => is_array($value) ? $value : [],
                default => [],
            };
            foreach ($children as $child) {
                $wrong = self::schemaKeywords($child, $depth + 1);
                if ($wrong !== null) {
                    return $wrong;
                }
            }
        }

        return null;
    }

    /**
     * The first variant of a type that is not a valid node of it, by id; null when all are.
     *
     * @param array<string, mixed> $manifest
     */
    private static function variantProblems(array $manifest, TypeRegistry $types): ?string
    {
        foreach (is_array($manifest['variants'] ?? null) ? $manifest['variants'] : [] as $variant) {
            $node = ['id' => 'variant-'.$variant['id'], 'type' => $manifest['type']];
            foreach (['data', 'props', 'presentation', 'slots'] as $key) {
                if (array_key_exists($key, $variant)) {
                    $node[$key] = $variant[$key];
                }
            }
            $document = ['schema' => 'simai.composition.document', 'schema_version' => 1, 'id' => 'variant-probe',
                'profile' => $manifest['profiles'][0], 'root' => $node];
            if (Validator::validate(DocumentHtml::objects($document), $types) !== []) {
                return (string) $variant['id'];
            }
        }

        return null;
    }

    /**
     * A file's words: language => key => text, each key in the package's namespace.
     *
     * @return array<string, array<string, string>>
     */
    private function fileWords(string $package, string $namespace, mixed $words): array
    {
        if ($words === null) {
            return [];
        }
        if (! $words instanceof stdClass) {
            $this->problems[] = $package.':words_invalid';

            return [];
        }
        $kept = [];
        foreach (get_object_vars($words) as $language => $texts) {
            $language = (string) $language;
            if (preg_match(self::LANGUAGE, $language) !== 1 || ! $texts instanceof stdClass) {
                $this->problems[] = $package.':words_invalid:'.$language;

                continue;
            }
            foreach (get_object_vars($texts) as $key => $text) {
                $key = (string) $key;
                if (preg_match(self::WORD_KEY, $key) !== 1 || ! str_starts_with($key, $namespace.'.')
                    || ! is_string($text) || trim($text) === '' || mb_strlen($text, 'UTF-8') > self::MAX_WORD) {
                    $this->problems[] = $package.':word_invalid:'.$language.':'.$key;

                    continue;
                }
                $kept[$language][$key] = $text;
            }
        }

        return $kept;
    }

    /** @return array<string, mixed> the pinned delivery's composition-type-manifest schema */
    private function schema(): array
    {
        if ($this->schema === null) {
            $path = $this->schemaPath ?? dirname(__DIR__, 2).'/resources/structured-content/composition-type-manifest.v1.schema.json';
            $schema = json_decode((string) @file_get_contents($path), true);
            // Without the schema no block passes: a manifest is never a JSON null.
            $formats = is_array($schema) ? ($schema['properties']['schema']['enum'] ?? null) : null;
            $this->schema = is_array($schema) && is_array($formats) && in_array(self::MANIFEST_FORMAT, $formats, true) ? $schema : ['type' => 'null'];
        }

        return $this->schema;
    }
}
