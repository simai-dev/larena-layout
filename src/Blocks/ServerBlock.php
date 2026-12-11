<?php

declare(strict_types=1);

namespace Larena\Layout\Blocks;

/**
 * One node of a program block, as Layout hands it to the owner's server class (BlockServerRenderer): the node as
 * the Document holds it (checked against the block's manifest before), its slots already drawn, the page's language.
 *
 * The data of the block's bindings (its manifest's data_bindings) is here when the host that draws the page reads them
 * (Sources\SourcePort::drawing(): the page's reader, published records and public fields only): `bindings` the data of
 * each bound target in its Framework data shape, `states` each target's state as the Framework names it — `ready`,
 * `empty` (a list shape's data is then its empty list, any other shape's null) or `error` (the source could not be
 * read: no data). A target the node does not bind, or a page drawn with no reader of data, is in neither.
 */
final readonly class ServerBlock
{
    /**
     * @param array<string, mixed> $data the node's data, objects as arrays
     * @param array<string, mixed> $props the node's props, objects as arrays
     * @param array<string, string> $slots each slot's children drawn, by slot name
     * @param array<string, mixed> $bindings each bound target's data in its shape, by target
     * @param array<string, 'ready'|'empty'|'error'> $states each bound target's state, by target
     */
    public function __construct(
        public string $type,
        public string $id,
        public string $element,
        public array $data,
        public array $props,
        public array $slots,
        public string $locale,
        public bool $embedded,
        public array $bindings = [],
        public array $states = [],
    ) {
    }
}
