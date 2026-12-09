<?php

declare(strict_types=1);

namespace Larena\Layout\StructuredContent;

/**
 * The host's answer to a media reference. A Document stores a picture's source or a file's address as media:<id>
 * when the host keeps the file itself; such a reference is no address, and the Renderer asks the host for one where
 * it draws the block.
 *
 * The host decides for the reader the page is drawn for: it gives an address only for a file that reader may see,
 * and null for any other (a file it does not know, one of another site, one that is not public). Null draws the
 * block's placeholder and tells nothing about why. An address given here is still held to the Document's URL rule.
 */
interface MediaAddresses
{
    /**
     * @param string $reference the stored reference, media:<id>
     * @param string $field where it stands in the node's data: src (a picture), href (a file), or a signature's
     *                      picture (parties[0].signature.src)
     */
    public function address(string $reference, string $field): ?string;
}
