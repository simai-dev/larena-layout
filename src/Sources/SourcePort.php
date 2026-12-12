<?php

declare(strict_types=1);

namespace Larena\Layout\Sources;

use Larena\Layout\Contracts\CompositionSource;
use Larena\Layout\Exceptions\LayoutRejected;
use Closure;
use Larena\Layout\StructuredContent\TypeRegistry;
use Throwable;

/**
 * Larena's side of the Framework's source port (`simai.composition.source-port`, edition 1): the three things an
 * editor asks about data, and the data of a binding when a page is drawn.
 *
 * - sources(shape): the sources the person may choose that give the shape, up to 200;
 * - fields(source): the fields of one of them, up to 500;
 * - preview(binding, settings, shape): the binding's data for the editor, read as the person reads the source; demo
 *   data when it cannot be read (or is not theirs);
 * - resolve(): the same read for a page's reader, with the Framework's state (ready, empty, error); drawing() is that
 *   read as the page renderer asks it (Renderer::render(), DocumentHtml::of()), never throwing;
 * - refusals(): what of a page's document its author may not keep — a block bound to a source that is not among the
 *   author's sources, or a binding or settings of the wrong form (a host asks it before a document is saved).
 *
 * The kinds of source (Contracts\CompositionSource) are registered with add(); a binding finds its kind by its
 * `owner` and its source id: one owner may have several kinds (a storage's lists and its trees), each owning its own
 * ids, and the first registered that owns an id answers it. The Framework's editor names a source it was offered
 * with the owner `host` (HOST): such a binding's kind is the one whose sources(actor) holds exactly that id for the
 * person asking, nothing else — a source that is not theirs or not offered stays refused, as any other. canonical()
 * puts the real owner into a document before it is kept. Every answer is held to the Framework's rules (SourceAnswers) before it leaves: an entry that breaks them is
 * left out, data that is not its shape is an error, never shown. A kind that fails is left out of the answer.
 *
 * A binding is the node's `{owner, ref, target, revision?}`, `ref` the source's id; its settings are the node's
 * `simai.composition:data` entry for the target: shape, preset, mapping, filter, sort, limit, page_param, params,
 * empty_text (the kind reads the ones it knows).
 */
final class SourcePort
{
    public const SCHEMA = 'simai.composition.source-port';

    public const SCHEMA_VERSION = 1;

    public const REQUESTS = ['sources', 'fields', 'preview'];

    private const SETTINGS = ['shape', 'preset', 'mapping', 'filter', 'sort', 'limit', 'page_param', 'params', 'empty_text'];

    private const BINDING = ['owner', 'ref', 'target', 'revision'];

    /** The owner the Framework's editor writes for a source the host offered (sf-editor, `{owner: "host", ref}`). */
    public const HOST = 'host';

    /** @var list<CompositionSource> in the order they were added */
    private array $kinds = [];

    /** @param iterable<CompositionSource> $kinds */
    public function __construct(private readonly TypeRegistry $types, iterable $kinds = [])
    {
        foreach ($kinds as $kind) {
            $this->add($kind);
        }
    }

    /** A kind of source; a kind already added is not added again, and an id owned by two kinds of one owner is the first's. */
    public function add(CompositionSource $kind): void
    {
        if (! in_array($kind, $this->kinds, true)) {
            $this->kinds[] = $kind;
        }
    }

    /**
     * One request as an editor sends it: `sources` {shape?}, `fields` {source}, `preview` {binding, settings?, shape,
     * locale?} (the locale is the host's: the language of the document being edited).
     *
     * @param array<string, mixed> $input
     */
    public function answer(string $actor, string $request, array $input): mixed
    {
        return match ($request) {
            'sources' => $this->sources($actor, is_string($input['shape'] ?? null) ? $input['shape'] : null),
            'fields' => is_string($input['source'] ?? null) ? $this->fields($actor, $input['source']) : throw new LayoutRejected('layout_source_request_invalid'),
            'preview' => is_array($input['binding'] ?? null) && is_string($input['shape'] ?? null)
                ? $this->preview($actor, $input['binding'], is_array($input['settings'] ?? null) ? $input['settings'] : [], $input['shape'],
                    is_string($input['locale'] ?? null) ? $input['locale'] : null)
                : throw new LayoutRejected('layout_source_request_invalid'),
            default => throw new LayoutRejected('layout_source_request_unknown'),
        };
    }

    /**
     * The sources the actor may choose that give the shape (every shape they give when none is asked).
     *
     * @return list<array<string, mixed>>
     */
    public function sources(string $actor, ?string $shape = null): array
    {
        $shapes = $this->types->dataShapes();
        if ($shape !== null && ! isset($shapes[$shape])) {
            return [];
        }
        $answer = [];
        $ids = [];
        foreach ($this->kinds as $kind) {
            try {
                $given = $kind->sources($actor);
            } catch (Throwable) {
                continue;
            }
            foreach ($given as $source) {
                if (count($answer) >= SourceAnswers::MAX_SOURCES) {
                    break 2;
                }
                if (! is_string($source['id'] ?? null) || isset($ids[$source['id']]) || ! $kind->owns($source['id'])) {
                    continue;
                }
                $source['shapes'] = array_values(array_filter(is_array($source['shapes'] ?? null) ? $source['shapes'] : [],
                    static fn (mixed $name): bool => is_string($name) && isset($shapes[$name])));
                if ($shape !== null && ! in_array($shape, $source['shapes'], true)) {
                    continue;
                }
                if (isset($source['presets'])) {
                    $presets = array_values(array_filter(is_array($source['presets']) ? $source['presets'] : [],
                        static fn (mixed $preset): bool => SourceAnswers::check('sources', [['id' => 'x', 'label' => 'x', 'shapes' => [], 'presets' => [$preset]]], $shapes) === []
                            && ($shape === null || ($preset['shape'] ?? null) === $shape)));
                    if ($presets === []) {
                        unset($source['presets']);
                    } else {
                        $source['presets'] = $presets;
                    }
                }
                if (SourceAnswers::check('sources', [$source], $shapes) === []) {
                    $ids[$source['id']] = true;
                    $answer[] = $source;
                }
            }
        }

        return $answer;
    }

    /**
     * The fields of one of the actor's sources; none for a source that is not theirs.
     *
     * @return list<array{key: string, label: string, type?: string}>
     */
    public function fields(string $actor, string $source): array
    {
        $kind = $this->kindOf($source);
        if ($kind === null) {
            return [];
        }
        try {
            $given = $kind->fields($actor, $source) ?? [];
        } catch (Throwable) {
            return [];
        }
        $answer = [];
        $keys = [];
        foreach ($given as $field) {
            if (count($answer) >= SourceAnswers::MAX_FIELDS) {
                break;
            }
            if (SourceAnswers::check('fields', [$field], []) === [] && ! isset($keys[$field['key']])) {
                $keys[$field['key']] = true;
                $answer[] = $field;
            }
        }

        return $answer;
    }

    /**
     * A binding's data for the editor, in its shape: what the actor reads in the source, or the shape's demo data when
     * it cannot be read, is not theirs or is not the shape. A list that matches nothing is an empty list. The language
     * is the document's (the host knows it; the source's default language when none is given).
     *
     * @param array<string, mixed> $binding
     * @param array<string, mixed> $settings
     */
    public function preview(string $actor, array $binding, array $settings, string $shape, ?string $locale = null): mixed
    {
        $read = $this->resolve($actor, $binding, $settings, $shape, ['preview' => true, 'locale' => $locale]);
        if ($read['state'] === 'ready' || ($read['state'] === 'empty' && $read['data'] !== null)) {
            return $read['data'];
        }

        return ShapeData::demo($this->types->dataShapes()[$shape]);
    }

    /**
     * A binding's data for a page's reader: `ready` with data in the shape, `empty` (a list shape's data is then an
     * empty list, any other shape's is null), `error` when the source cannot be read or answered data that is not the
     * shape. The binding and its settings are checked first; a malformed one is refused.
     *
     * @param array<string, mixed> $binding
     * @param array<string, mixed> $settings
     * @param array{preview?: bool, locale?: ?string, current_record?: ?string, node?: array<string, string>, page?: ?string} $context
     * @return array{state: 'ready'|'empty'|'error', data: mixed}
     */
    public function resolve(string $actor, array $binding, array $settings, string $shape, array $context = []): array
    {
        $offered = null;

        return $this->read($actor, $binding, $settings, $shape, $context, $offered);
    }

    /**
     * resolve() with the actor's offered sources remembered by the caller for as long as it asks (one page drawn).
     *
     * @param array<string, mixed> $binding
     * @param array<string, mixed> $settings
     * @param array{preview?: bool, locale?: ?string, current_record?: ?string, node?: array<string, string>, page?: ?string} $context
     * @param array<string, CompositionSource>|null $offered
     * @return array{state: 'ready'|'empty'|'error', data: mixed}
     */
    private function read(string $actor, array $binding, array $settings, string $shape, array $context, ?array &$offered): array
    {
        $shapes = $this->types->dataShapes();
        if (! isset($shapes[$shape]) || (isset($settings['shape']) && $settings['shape'] !== $shape)) {
            throw new LayoutRejected('layout_source_shape_unknown');
        }
        self::checkBinding($binding);
        self::checkSettings($settings, SourceAnswers::shapeFields($shapes[$shape]));
        $list = is_string($shapes[$shape]['list'] ?? null) ? $shapes[$shape]['list'] : null;
        $kind = $this->kindFor($binding['owner'], $binding['ref'], $actor, $offered);
        if ($kind === null) {
            return ['state' => 'error', 'data' => null];
        }
        try {
            $read = $kind->read($actor, $binding['ref'], $shape, $settings, $context);
        } catch (Throwable) {
            return ['state' => 'error', 'data' => null];
        }
        $state = $read['state'] ?? null;
        $data = $read['data'] ?? null;
        if ($state === 'empty' || ($state === 'ready' && $data === null)) {
            return ['state' => 'empty', 'data' => $list !== null ? [$list => []] : null];
        }
        if ($state !== 'ready' || SourceAnswers::check('preview', $data, $shapes, $shape) !== []) {
            return ['state' => 'error', 'data' => null];
        }
        if ($list !== null && is_array($data[$list] ?? null) && $data[$list] === []) {
            return ['state' => 'empty', 'data' => $data];
        }

        return ['state' => 'ready', 'data' => $data];
    }

    /**
     * The reader of a page's block data as the page renderer asks it: a binding, its settings and its shape in,
     * `{state, data}` out — resolve() for the actor with the page's context (language, record, address parameters). A
     * malformed binding or settings, or a source that fails, is `error`; it never throws, so a page is drawn whatever
     * its sources answer. A host passes the page's reader (the site's public reader for a site page).
     *
     * @param array{locale?: ?string, current_record?: ?string, node?: array<string, string>, page?: ?string} $context
     * @return Closure(array<string, mixed>, array<string, mixed>, string): array<string, mixed>
     */
    public function drawing(string $actor, array $context = []): Closure
    {
        $context = ['preview' => false] + $context;

        // The sources the reader is offered are asked once for the page, not once per `host` block.
        $offered = null;

        return function (array $binding, array $settings, string $shape) use ($actor, $context, &$offered): array {
            try {
                return $this->read($actor, $binding, $settings, $shape, $context, $offered);
            } catch (Throwable) {
                return ['state' => 'error', 'data' => null];
            }
        };
    }

    /**
     * What of a page's document its author may not keep, before it is saved: every binding of a block to a host's
     * source (a runtime binding, owner `section`, is the browser's and is not asked) must be of the right form (its
     * settings, the node's `simai.composition:data` entry for its target, too) and name one of the author's sources —
     * one of its kind's sources(actor), the same list the editor offers, and one that gives the shape the settings name.
     * A binding the document already held with the same node, source, target and settings is the author's to keep
     * whoever chose it: it is not asked again (an editor who may not choose that source still edits the page's text).
     * Where the node stands is not in that key, by choice: such an editor may move the block within the page, and a
     * block copied to another language of the same page (the page's other documents are $current) keeps its source.
     * Neither shows more than the page showed: the binding, its settings and so its query are the same, and a page
     * draws its blocks' data as its visitor reads it. A new node, another source or other settings are asked.
     *
     * @param array<array-key, mixed> $document the document as it would be kept (a stored Composition Document)
     * @param array<array-key, mixed> $current the documents the page holds now (any number: one per language)
     * @return list<array{code: string, path: string, node: string, target: string}> one entry per binding the author
     *         may not keep; `path` a JSON Pointer into the document. Codes: `layout_source_not_allowed`,
     *         `layout_source_binding_invalid`, `layout_source_settings_invalid`, `layout_source_shape_unknown`
     */
    public function refusals(string $actor, array $document, array $current = []): array
    {
        $kept = [];
        foreach ($current as $held) {
            if (is_array($held)) {
                foreach (self::bindingsOf($held) as $entry) {
                    $kept[$entry['key']] = true;
                }
            }
        }
        $shapes = $this->types->dataShapes();
        /** @var array<int, array<string, list<string>>> $offered by kind: the shapes of each source id */
        $offered = [];
        $hosted = null;
        $found = [];
        foreach (self::bindingsOf($document) as $entry) {
            if (isset($kept[$entry['key']])) {
                continue;
            }
            $binding = $entry['binding'];
            $settings = $entry['settings'];
            $refuse = static fn (string $code): array => ['code' => $code, 'path' => $entry['path'], 'node' => $entry['node'], 'target' => is_string($binding['target'] ?? null) ? $binding['target'] : ''];
            try {
                self::checkBinding($binding);
                if (isset($settings['shape']) && (! is_string($settings['shape']) || ! isset($shapes[$settings['shape']]))) {
                    throw new LayoutRejected('layout_source_shape_unknown');
                }
                // The shape the block reads: the settings' own, else the first its type takes for the target.
                $shape = $settings['shape'] ?? ($this->types->manifest($entry['type'])['data_bindings'][$binding['target']]['shapes'][0] ?? null);
                self::checkSettings($settings, SourceAnswers::shapeFields(is_string($shape) && isset($shapes[$shape]) ? $shapes[$shape] : null));
            } catch (LayoutRejected $rejected) {
                $found[] = $refuse($rejected->reasonCode);
                continue;
            }
            $kind = $this->kindFor($binding['owner'], $binding['ref'], $actor, $hosted);
            if ($kind === null) {
                $found[] = $refuse('layout_source_not_allowed');
                continue;
            }
            $asked = spl_object_id($kind);
            if (! array_key_exists($asked, $offered)) {
                $offered[$asked] = [];
                try {
                    foreach ($kind->sources($actor) as $source) {
                        if (is_string($source['id'] ?? null)) {
                            $offered[$asked][$source['id']] = array_values(array_filter(is_array($source['shapes'] ?? null) ? $source['shapes'] : [], 'is_string'));
                        }
                    }
                } catch (Throwable) {
                    $offered[$asked] = [];
                }
            }
            $given = $offered[$asked][$binding['ref']] ?? null;
            if ($given === null) {
                $found[] = $refuse('layout_source_not_allowed');
            } elseif (is_string($shape) && ! in_array($shape, $given, true)) {
                $found[] = $refuse('layout_source_shape_unknown');
            }
        }

        return $found;
    }

    /**
     * Every binding of a document's blocks to a host's source, with its settings, where it stands and what makes it
     * the same binding (node, binding and settings).
     *
     * @param array<array-key, mixed> $document
     * @return list<array{binding: array<array-key, mixed>, settings: array<array-key, mixed>, node: string, type: mixed, path: string, key: string}>
     */
    private static function bindingsOf(array $document): array
    {
        $found = [];
        $visit = static function (mixed $node, string $path, int $depth) use (&$visit, &$found): void {
            if (! is_array($node) || $depth > 64) {
                return;
            }
            $id = is_string($node['id'] ?? null) ? $node['id'] : '';
            $data = is_array($node['extensions'] ?? null) && is_array($node['extensions']['simai.composition:data'] ?? null) ? $node['extensions']['simai.composition:data'] : [];
            foreach (is_array($node['bindings'] ?? null) ? $node['bindings'] : [] as $index => $binding) {
                if (is_array($binding) && ($binding['owner'] ?? null) === 'section') {
                    continue;
                }
                $binding = is_array($binding) ? $binding : [];
                $target = is_string($binding['target'] ?? null) ? $binding['target'] : '';
                $settings = $target !== '' && is_array($data[$target] ?? null) ? $data[$target] : [];
                $found[] = ['binding' => $binding, 'settings' => $settings, 'node' => $id, 'type' => $node['type'] ?? null, 'path' => $path.'/bindings/'.$index,
                    'key' => hash('sha256', (string) json_encode([$id, self::sorted($binding), self::sorted($settings)]))];
            }
            foreach (is_array($node['slots'] ?? null) ? $node['slots'] : [] as $slot => $children) {
                foreach (is_array($children) ? $children : [] as $index => $child) {
                    $visit($child, $path.'/slots/'.str_replace(['~', '/'], ['~0', '~1'], (string) $slot).'/'.$index, $depth + 1);
                }
            }
        };
        $visit($document['root'] ?? null, '/root', 0);

        return $found;
    }

    /** A value with its objects' keys in order, so that the same binding is the same whatever order it was written in. */
    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::sorted(...), $value);
    }

    /**
     * A page's document as it is kept: every block bound with the owner `host` (the editor's word) bound with the real
     * owner of the source, where the source is one the actor is offered (exactly its id in a kind's sources(actor));
     * any other binding, and a `host` one naming no source of theirs, is left as it is (refusals() refuses it).
     *
     * @param array<array-key, mixed> $document
     * @return array<array-key, mixed>
     */
    public function canonical(string $actor, array $document): array
    {
        if (! is_array($document['root'] ?? null)) {
            return $document;
        }
        $offered = null;
        $visit = function (array $node, int $depth) use (&$visit, &$offered, $actor): array {
            if ($depth > 64) {
                return $node;
            }
            if (is_array($node['bindings'] ?? null)) {
                foreach ($node['bindings'] as $index => $binding) {
                    if (! is_array($binding) || ($binding['owner'] ?? null) !== self::HOST || ! is_string($binding['ref'] ?? null)) {
                        continue;
                    }
                    $offered ??= $this->offered($actor);
                    if (isset($offered[$binding['ref']])) {
                        $binding['owner'] = $offered[$binding['ref']]->owner();
                        $node['bindings'][$index] = $binding;
                    }
                }
            }
            if (is_array($node['slots'] ?? null)) {
                foreach ($node['slots'] as $slot => $children) {
                    if (! is_array($children)) {
                        continue;
                    }
                    foreach ($children as $index => $child) {
                        if (is_array($child)) {
                            $children[$index] = $visit($child, $depth + 1);
                        }
                    }
                    $node['slots'][$slot] = $children;
                }
            }

            return $node;
        };
        $document['root'] = $visit($document['root'], 0);

        return $document;
    }

    /**
     * The kind of a binding: of its owner, owning its source id; the first added when two do. The owner `host` is the
     * kind that offers the actor exactly this id, else none.
     *
     * @param array<string, CompositionSource>|null $offered the actor's offered sources, asked at the first `host` binding
     *        and remembered by the caller (one document checked, one page drawn)
     */
    private function kindFor(string $owner, string $source, string $actor, ?array &$offered): ?CompositionSource
    {
        if ($owner === self::HOST) {
            $offered ??= $this->offered($actor);

            return $offered[$source] ?? null;
        }
        foreach ($this->kinds as $kind) {
            if ($kind->owner() === $owner && $kind->owns($source)) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * The sources the actor is offered, by id, with the kind that offers each: the first kind that gives an id it owns,
     * as sources() answers; a kind that fails offers nothing.
     *
     * @return array<string, CompositionSource>
     */
    private function offered(string $actor): array
    {
        $offered = [];
        foreach ($this->kinds as $kind) {
            try {
                $given = $kind->sources($actor);
            } catch (Throwable) {
                continue;
            }
            foreach ($given as $source) {
                $id = $source['id'] ?? null;
                if (is_string($id) && ! isset($offered[$id]) && $kind->owns($id)) {
                    $offered[$id] = $kind;
                }
            }
        }

        return $offered;
    }

    private function kindOf(string $source): ?CompositionSource
    {
        foreach ($this->kinds as $kind) {
            if ($kind->owns($source)) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $binding
     * @phpstan-assert array{owner: string, ref: string, target: string} $binding
     */
    private static function checkBinding(array $binding): void
    {
        foreach (['owner', 'ref', 'target'] as $key) {
            if (! is_string($binding[$key] ?? null) || $binding[$key] === '' || strlen($binding[$key]) > 200) {
                throw new LayoutRejected('layout_source_binding_invalid');
            }
        }
        if (array_diff(array_map('strval', array_keys($binding)), self::BINDING) !== []
            || (array_key_exists('revision', $binding) && (! is_string($binding['revision']) || $binding['revision'] === ''))) {
            throw new LayoutRejected('layout_source_binding_invalid');
        }
    }

    /**
     * The settings' form, as the Framework checks it when a Document is saved: known keys, a mapping from the shape's
     * fields to source field names, a filter object, up to five sorts, a limit of 1 to 500.
     *
     * @param array<string, mixed> $settings
     * @param list<string> $fields the shape's fields
     */
    private static function checkSettings(array $settings, array $fields): void
    {
        $valid = array_diff(array_map('strval', array_keys($settings)), self::SETTINGS) === [];
        if (isset($settings['mapping'])) {
            $valid = $valid && SourceAnswers::isObject($settings['mapping']);
            foreach (is_array($settings['mapping']) ? $settings['mapping'] : [] as $field => $name) {
                $valid = $valid && in_array((string) $field, $fields, true) && is_string($name) && $name !== '' && strlen($name) <= 120;
            }
        }
        if (isset($settings['preset'])) {
            $valid = $valid && is_string($settings['preset']) && preg_match('/^[a-z][a-z0-9._-]{0,63}$/D', $settings['preset']) === 1;
        }
        if (isset($settings['filter'])) {
            $valid = $valid && SourceAnswers::isObject($settings['filter']);
        }
        if (isset($settings['sort'])) {
            $valid = $valid && is_array($settings['sort']) && array_is_list($settings['sort']) && count($settings['sort']) <= 5;
        }
        if (isset($settings['limit'])) {
            $valid = $valid && is_int($settings['limit']) && $settings['limit'] >= 1 && $settings['limit'] <= 500;
        }
        if (! $valid) {
            throw new LayoutRejected('layout_source_settings_invalid');
        }
    }
}
