<?php

declare(strict_types=1);

namespace Larena\Layout\Contracts;

use Larena\Layout\Blocks\ServerBlock;

/**
 * The server drawing of a package's program block (blocks.yaml, `server`): Layout calls the owner's class for each
 * node of the block's type on a page it draws.
 *
 * The answer is the block's HTML, or null when the block cannot be drawn now (the page is then refused whole,
 * renderer_unavailable, as for any type a server does not draw). The HTML is one element of the block's view: it
 * opens with the ready SIMAI Framework element the block declares (`renderer.name`, an `sf-*` tag) and closes with
 * it; anything else is refused (block_render_invalid). Every text and attribute value in it is the class's to escape.
 * A package writes no element, class, style or script of its own: the view is the Framework's (decision 2026-11-10).
 *
 * Without a server class the block is drawn as the Framework's renderer draws a custom element in a browser: its tag,
 * the node's props as attributes, its slots inside.
 */
interface BlockServerRenderer
{
    public function render(ServerBlock $block): ?string;
}
