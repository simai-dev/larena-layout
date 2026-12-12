<?php

declare(strict_types=1);

namespace Larena\Layout\Contracts;

/**
 * Where the layout and the areas of a place come from, one level at a time (site, section, page).
 *
 * The narrow seam of page assembly with inheritance: InheritedPageAssembly asks it and applies the rule itself, so
 * the store behind it may be the settings system (layout.template and layout.area.<name> on each level) or a storage
 * of layouts, and either plugs in without touching the assembly. It only reads; it never decides what inherits.
 *
 * level() answers what one level itself carries for one language:
 * - layout: the layout this level sets (a preset of the theme or an own version), null when it sets none;
 * - layout_locked: whether this level forbids the levels below to set another layout;
 * - areas: area name => the nodes this level sets for that area; an empty list clears the area, a name left out
 *   inherits from the level above;
 * - locked: the area names this level forbids the levels below to change.
 *
 * layout() answers the layout document behind a ref: a simai.composition.document whose root holds one
 * layout.regions with its layout.region children, or null when there is no such layout.
 */
interface PageLayoutLevels
{
    /**
     * @return array{layout: ?string, layout_locked: bool, areas: array<string, list<array<string, mixed>>>, locked: list<string>}
     */
    public function level(string $level, string $ref, string $language): array;

    /** @return array<string, mixed>|null */
    public function layout(string $ref): ?array;
}
