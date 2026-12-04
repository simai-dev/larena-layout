<?php

declare(strict_types=1);

namespace Larena\Layout\Runtime;

use Larena\Layout\Exceptions\LayoutRejected;

/**
 * The block «Запись» (`larena.record`, site model §4, §10): one published record of a source, the record this request
 * names. A content@1 block (a page's or a node state's `blocks`); its params:
 *
 * - `target` (required): the source, a storage role or schema (StorageListBindingQuery::TARGET_PATTERN), chosen among
 *   the storages of the areas the editor may use, as for `larena.list`; changing it changes the records, not the block;
 * - `record` (optional, `{"$current":"record_id"}` by default): `{"$current":"record_id"}`, the page's current record
 *   (on a dynamic node the record of the last parameter of the address), or `{"$node":"<parameter>"}`, the record a
 *   parameter of the node's address names (PageNode);
 * - its other params are props, as a list's are: `title`, `title_field`, `summary_field`.
 *
 * It is read when the page is shown, as a list is: binding() makes its request-time binding (KIND), which
 * PageProjectionResolver::resolveRequestBinding() reads for the visitor through the host's owner resolver, with the
 * visitor's rights in the source exactly as a list's. A request without the record (no current record, no node, an
 * address without the parameter) shows the block empty, never an error and never another record.
 */
final class StorageRecordBlock
{
    public const COMPONENT = 'larena.record';

    /** The request-time binding of one record: `{id, kind, target, selector, record}`. */
    public const KIND = 'storage_entry';

    /** The params that are its binding; the others are props. */
    public const BINDING_PARAMS = ['record', 'target'];

    /**
     * What is wrong with the binding params of a block; none is right.
     *
     * @param array<string, mixed> $params
     * @return list<string>
     */
    public static function errors(array $params): array
    {
        $errors = [];
        $target = $params['target'] ?? null;
        if (!is_string($target) || preg_match(StorageListBindingQuery::TARGET_PATTERN, $target) !== 1) {
            $errors[] = 'layout_block_param_invalid:target';
        }
        if (array_key_exists('record', $params)) {
            try {
                if (StorageListBindingQuery::reference($params['record']) === null) {
                    $errors[] = 'layout_block_param_invalid:record';
                }
            } catch (LayoutRejected) {
                $errors[] = 'layout_block_param_invalid:record';
            }
        }

        return $errors;
    }

    /**
     * The block's request-time binding, `binding.<position>` as a list's.
     *
     * @param array<string, mixed> $params a valid block's params (errors() is empty)
     * @return array{id: string, kind: string, target: string, selector: string, record: array<string, string>}
     */
    public static function binding(array $params, int|string $position): array
    {
        if (self::errors($params) !== []) {
            throw new LayoutRejected('layout_storage_record_block_invalid');
        }

        return [
            'id' => 'binding.'.$position,
            'kind' => self::KIND,
            'target' => (string) $params['target'],
            'selector' => '$',
            'record' => self::reference($params['record'] ?? null),
        ];
    }

    /**
     * The record reference a binding carries, normalized; `$current` when it carries none.
     *
     * @return array<string, string>
     */
    public static function reference(mixed $record): array
    {
        return $record === null
            ? [StorageListBindingQuery::CURRENT => StorageListBindingQuery::CURRENT_RECORD]
            : (StorageListBindingQuery::reference($record) ?? throw new LayoutRejected('layout_storage_record_block_invalid'));
    }
}
