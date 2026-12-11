<?php

declare(strict_types=1);

namespace Larena\Layout\Blocks;

/**
 * One node of a program block, as Layout hands it to the owner's server class (BlockServerRenderer): the node as
 * the Document holds it (checked against the block's manifest before), its slots already drawn, the page's language.
 * Data a host resolves for the block's bindings (data_bindings) is not here yet: sources come with the source port.
 */
final readonly class ServerBlock
{
    /**
     * @param array<string, mixed> $data the node's data, objects as arrays
     * @param array<string, mixed> $props the node's props, objects as arrays
     * @param array<string, string> $slots each slot's children drawn, by slot name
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
    ) {
    }
}
