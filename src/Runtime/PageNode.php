<?php

declare(strict_types=1);

namespace Larena\Layout\Runtime;

/**
 * Where a dynamic node of the site stands for this request (prototype of the site model, larena-specs
 * `docs/project-management/site-architecture/site-model-agreed.md` §3, §10): the node's page record, its state and the
 * records its address's parameters name. Storage parses the address and makes it (`Larena\Storage\SitePage\NodeContext`,
 * shown only under the feature `storage.site_dynamic_nodes`); Layout knows no Storage, so it takes the same fields as an
 * array, or as an object that gives them by `toArray()` or carries them as public properties:
 *
 * - `node_record_id`: string, the node's page record;
 * - `state`: string, `root` or the name of the last parameter the address carried;
 * - `params`: name => `{structure_id, record_id, slug}`, one per parameter the address carried.
 *
 * A block's source names a parameter as `{"$node": "<name>"}` (StorageListBindingQuery::NODE): the parameter's
 * `record_id`. No node, or a node whose address did not carry the parameter, gives no record: such a block is empty.
 * Anything not of this shape is no node (of() returns null), never an error: a page shows as without one.
 */
final readonly class PageNode
{
    /** A parameter's name as a node's address template writes it: letters (any script), digits, `_` and `-`. */
    public const NAME_PATTERN = '/^[\p{L}\p{N}_-]{1,64}$/uD';

    private const ID_MAX_BYTES = 255;

    /** @param array<string, array{structure_id: string, record_id: string, slug: string}> $params */
    private function __construct(public string $nodeRecordId, public string $state, public array $params)
    {
    }

    /** The node as the host passes it (the contract's array, or Storage's NodeContext object); null for no node. */
    public static function of(mixed $node): ?self
    {
        if ($node instanceof self || $node === null) {
            return $node;
        }
        if (is_object($node)) {
            // Its toArray() when it has one, else its public properties as seen from outside it; `nodeRecordId` as well.
            $node = method_exists($node, 'toArray') ? $node->toArray() : get_object_vars($node);
            if (is_array($node) && !array_key_exists('node_record_id', $node) && array_key_exists('nodeRecordId', $node)) {
                $node['node_record_id'] = $node['nodeRecordId'];
            }
        }
        if (!is_array($node)) {
            return null;
        }
        $record = $node['node_record_id'] ?? null;
        $state = $node['state'] ?? null;
        $given = $node['params'] ?? [];
        if (!self::id($record) || !is_string($state) || ($state !== 'root' && preg_match(self::NAME_PATTERN, $state) !== 1) || !is_array($given)) {
            return null;
        }
        $params = [];
        foreach ($given as $name => $param) {
            if (!is_string($name) || preg_match(self::NAME_PATTERN, $name) !== 1 || !is_array($param)
                || !self::id($param['structure_id'] ?? null) || !self::id($param['record_id'] ?? null) || !is_string($param['slug'] ?? null)) {
                return null;
            }
            $params[$name] = ['structure_id' => $param['structure_id'], 'record_id' => $param['record_id'], 'slug' => $param['slug']];
        }
        if ($state !== 'root' && !isset($params[$state])) {
            return null;
        }

        return new self($record, $state, $params);
    }

    /** The record a parameter of the address names; null when the address did not carry it. */
    public function recordOf(string $name): ?string
    {
        return $this->params[$name]['record_id'] ?? null;
    }

    /** The record of the last parameter the address carried (the dynamic node's `$current`); null in the state `root`. */
    public function current(): ?string
    {
        return $this->state === 'root' ? null : $this->recordOf($this->state);
    }

    /**
     * The record ids by parameter name, as a binding's request context carries them (PageProjectionResolver).
     *
     * @return array<string, string>
     */
    public function records(): array
    {
        return array_map(static fn (array $param): string => $param['record_id'], $this->params);
    }

    /** @phpstan-assert-if-true non-empty-string $value */
    private static function id(mixed $value): bool
    {
        return is_string($value) && $value !== '' && strlen($value) <= self::ID_MAX_BYTES && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1;
    }
}
