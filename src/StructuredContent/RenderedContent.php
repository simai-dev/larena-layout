<?php

declare(strict_types=1);

namespace Larena\Layout\StructuredContent;

/**
 * What drawing a Document gives: its HTML, the assets the drawn types need, and what drawing found. A diagnostic is
 * something that kept a block (or the Document) from being drawn as written; a notice is something left out on
 * purpose that the page is whole without (a preserved block that is not shown, an author's own class a server
 * cannot check).
 */
final class RenderedContent
{
    /**
     * @param list<string> $assets
     * @param list<array{code: string, path: string, message: string}> $diagnostics
     * @param list<array{code: string, path: string, message: string}> $notices
     */
    public function __construct(
        public readonly string $html,
        public readonly array $assets,
        public readonly array $diagnostics,
        public readonly array $notices = [],
    ) {
    }
}
