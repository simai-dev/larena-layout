<?php

declare(strict_types=1);

namespace Larena\Layout\Runtime;

use Larena\Layout\Exceptions\LayoutRejected;

final readonly class PageDescriptorComponentRegistry
{
    /** A block of rich text: its `body`, made safe when the site shows it. */
    public const TEXT = 'larena.text';

    /** A block of links to the site's pages: `root` (`top` or `current`), `depth` (1 to 3) and a `title`. */
    public const MENU = 'larena.menu';

    /**
     * One state of a dynamic node in its field «Состояния» (model of the site, block 5): `state`, its name, optionally
     * `template`, its layout, and `blocks`, its content (PageContentStates).
     */
    public const STATE = 'larena.state';

    /**
     * The parts of a documentation (model of the site, block 8), each a block of an area at the documentation's section:
     * the site bar sf-header-site with the area's other blocks as its brand and menus, the documentation's tree (sf-menu,
     * documentation-tree), «На этой странице» (sf-contents) and «Предыдущая / Следующая» (sf-pager). No params: what they
     * show comes from the documentation the page is in; outside a documentation template they show nothing.
     */
    public const DOCS_HEADER = 'larena.docs.header';

    public const DOCS_TREE = 'larena.docs.tree';

    public const DOCS_CONTENTS = 'larena.docs.contents';

    public const DOCS_PAGER = 'larena.docs.pager';

    /** @var list<string> */
    public const DOCS = [self::DOCS_HEADER, self::DOCS_TREE, self::DOCS_CONTENTS, self::DOCS_PAGER];

    /**
     * @param list<string> $sectionComponents
     * @param list<string> $blockComponents
     */
    public function __construct(
        private array $sectionComponents = ['larena.section'],
        private array $blockComponents = ['larena.content', 'larena.asset', 'larena.record', 'larena.tree', 'larena.list', self::TEXT, self::MENU, self::STATE, ...self::DOCS],
    ) {
    }

    public function assertSection(string $component): void
    {
        if (!in_array($component, $this->sectionComponents, true)) {
            throw new LayoutRejected('layout_descriptor_section_component_unknown');
        }
    }

    public function assertBlock(string $component): void
    {
        if (!$this->hasBlock($component)) {
            throw new LayoutRejected('layout_descriptor_block_component_unknown');
        }
    }

    /** Whether a page may hold a block of this component (a content@1 block type, PageContentBlockValidator). */
    public function hasBlock(string $component): bool
    {
        return in_array($component, $this->blockComponents, true);
    }
}
