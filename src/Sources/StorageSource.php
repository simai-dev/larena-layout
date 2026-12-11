<?php

declare(strict_types=1);

namespace Larena\Layout\Sources;

use Closure;
use Larena\Layout\Contracts\CompositionSource;
use Larena\Layout\Contracts\StorageListTargets;
use Larena\Layout\Runtime\PageProjectionResolver;
use Larena\Layout\Runtime\StorageListBindingQuery;
use Larena\Layout\StructuredContent\TypeRegistry;
use Throwable;

/**
 * The storages of a site as sources of blocks with data: a list of records (`cards`) or one record (`item`).
 *
 * The sources are the storages the host offers a site page's list (StorageListTargets): those the person may list,
 * with their public fields only. A source's id is `storage:<target>` (a storage role or schema id); a binding's owner
 * is `larena/storage`.
 *
 * Reading is the `storage_list` binding a page already has (StorageListBindingQuery, PageProjectionResolver): the
 * settings' `filter` is its filters (`{field: {operator, value}}`, `{"$current":"record_id"}` and `{"$node":"…"}`
 * included), `sort` its sort, `limit` its limit (at most 100; one for `item`). The host reads the published records
 * as the reader reads them: a record hidden from them is not in the answer. When an editor chooses (preview), the
 * source must also be one the person may choose; a page's reader reads any storage of the site the page names.
 *
 * The record's fields go into the shape by the settings' `mapping`, else the preset the settings name, else the
 * storage's own preset: `title` from a field named title, name or label, `text` from a summary, `date` from a date.
 * Only public fields are mapped. A record's address (`url`) is the host's to give (the address closure).
 */
final readonly class StorageSource implements CompositionSource
{
    public const OWNER = 'larena/storage';

    public const PREFIX = 'storage:';

    public const SHAPES = ['cards', 'item'];

    public const PRESET = 'default';

    private const TITLE_FIELDS = ['title', 'name', 'label', 'heading'];

    private const TEXT_FIELDS = ['summary', 'description', 'excerpt', 'lead', 'text'];

    private const DATE_FIELDS = ['published_at', 'date', 'event_date', 'starts_at'];

    /**
     * @param (Closure(string, string, string): ?string)|null $address a record's address on the site:
     *        (target, locale, record id) => the path, or null when it has none
     * @param TypeRegistry|null $types the delivery's data shapes (the built-in contracts when none is given)
     */
    public function __construct(
        private StorageListTargets $targets,
        private PageProjectionResolver $lists,
        private ?Closure $address = null,
        private ?TypeRegistry $types = null,
    ) {
    }

    public function owner(): string
    {
        return self::OWNER;
    }

    public function owns(string $source): bool
    {
        return str_starts_with($source, self::PREFIX);
    }

    public function sources(string $actor): array
    {
        $sources = [];
        foreach ($this->targets->targets($actor) as $target) {
            $mapping = self::preset($target['fields']);
            $source = ['id' => self::PREFIX.$target['target'], 'label' => $target['label'], 'shapes' => self::SHAPES];
            if ($mapping !== []) {
                $source['presets'] = array_map(static fn (string $shape): array => ['id' => self::PRESET, 'shape' => $shape, 'mapping' => $mapping], self::SHAPES);
            }
            $sources[] = $source;
        }

        return $sources;
    }

    public function fields(string $actor, string $source): ?array
    {
        $target = $this->target($actor, $source);
        if ($target === null) {
            return null;
        }

        return array_map(static fn (array $field): array => ['key' => $field['key'], 'label' => $field['label']]
            + ($field['type'] !== '' ? ['type' => $field['type']] : []), $target['fields']);
    }

    public function read(string $actor, string $source, string $shape, array $settings, array $context = []): array
    {
        $unavailable = ['state' => 'unavailable', 'data' => null];
        $name = substr($source, strlen(self::PREFIX));
        $scope = $this->targets->pageScope();
        if (! $this->owns($source) || ! in_array($shape, self::SHAPES, true) || $scope === null
            || preg_match(StorageListBindingQuery::TARGET_PATTERN, $name) !== 1) {
            return $unavailable;
        }
        // An editor chooses among their own sources; the fields it may map are the public ones.
        $target = $this->target($actor, $source);
        if (($context['preview'] ?? false) === true && $target === null) {
            return $unavailable;
        }
        try {
            $query = StorageListBindingQuery::normalize([
                'filters' => $settings['filter'] ?? [],
                'sort' => $settings['sort'] ?? [],
                'limit' => $shape === 'item' ? 1 : min(is_int($settings['limit'] ?? null) ? $settings['limit'] : StorageListBindingQuery::DEFAULT_LIMIT, StorageListBindingQuery::MAX_LIMIT),
            ]);
            $list = $this->lists->resolveRequestBinding(
                ['id' => 'binding.source', 'kind' => StorageListBindingQuery::KIND, 'target' => $name, 'selector' => '$', 'query' => $query],
                $actor,
                $scope,
                [
                    'locale' => is_string($context['locale'] ?? null) ? $context['locale'] : null,
                    'cursor' => null,
                    'current_record' => is_string($context['current_record'] ?? null) ? $context['current_record'] : null,
                    'node' => is_array($context['node'] ?? null) ? $context['node'] : [],
                ],
            );
        } catch (Throwable) {
            return $unavailable;
        }
        if (! in_array($list['state'], ['ready', 'empty'], true)) {
            return $unavailable;
        }
        $mapping = $this->mapping($settings, $target['fields'] ?? null, $list['records']);
        $records = [];
        foreach ($list['records'] as $record) {
            $url = null;
            if ($this->address !== null) {
                try {
                    $url = ($this->address)($name, $list['locale'], $record['record_id']);
                } catch (Throwable) {
                    $url = null;
                }
            }
            $records[] = $record + ['url' => $url];
        }
        $definition = ($this->types ?? TypeRegistry::builtIn())->dataShapes()[$shape] ?? null;
        if (! is_array($definition)) {
            return $unavailable;
        }
        $data = ShapeData::fromRecords($definition, $records, $mapping);

        return ['state' => $records === [] || $data === null ? 'empty' : 'ready', 'data' => $data];
    }

    /**
     * The mapping a read uses: the settings' own, else their preset's, else the storage's preset; only fields the
     * person sees in the source (its public fields, or the fields the records carry when a page's reader reads).
     *
     * @param array<string, mixed> $settings
     * @param list<array{key: string, label: string, type: string, sortable: bool, filterable: bool, searchable: bool}>|null $fields
     * @param list<array{record_id: string, values: array<string, mixed>}> $records
     * @return array<string, string>
     */
    private function mapping(array $settings, ?array $fields, array $records): array
    {
        $known = $fields !== null ? array_column($fields, 'key') : array_keys(array_merge(...array_map(static fn (array $record): array => $record['values'], $records ?: [['values' => []]])));
        $known = array_map('strval', $known);
        $mapping = is_array($settings['mapping'] ?? null) ? $settings['mapping'] : null;
        if ($mapping === null && ($settings['preset'] ?? self::PRESET) === self::PRESET) {
            $mapping = self::preset(array_map(static fn (string $key): array => ['key' => $key, 'type' => ''], $known));
        }

        return array_filter(array_map('strval', $mapping ?? []), static fn (string $field): bool => in_array($field, $known, true));
    }

    /**
     * The storage's own preset: the usual names of a title, a summary and a date among its fields.
     *
     * @param list<array{key: string, type: string}|array<string, mixed>> $fields
     * @return array<string, string>
     */
    private static function preset(array $fields): array
    {
        $keys = array_map(static fn (array $field): string => (string) $field['key'], $fields);
        $mapping = [];
        foreach (['title' => self::TITLE_FIELDS, 'text' => self::TEXT_FIELDS, 'date' => self::DATE_FIELDS] as $field => $names) {
            foreach ($names as $name) {
                if (in_array($name, $keys, true)) {
                    $mapping[$field] = $name;
                    break;
                }
            }
        }

        return isset($mapping['title']) ? $mapping : [];
    }

    /**
     * One of the actor's sources, with its public fields; null when it is not one of them.
     *
     * @return array{target: string, label: string, fields: list<array{key: string, label: string, type: string, sortable: bool, filterable: bool, searchable: bool}>}|null
     */
    private function target(string $actor, string $source): ?array
    {
        if (! $this->owns($source)) {
            return null;
        }
        try {
            foreach ($this->targets->targets($actor) as $target) {
                if (self::PREFIX.$target['target'] === $source) {
                    return $target;
                }
            }
        } catch (Throwable) {
        }

        return null;
    }
}
