<?php

declare(strict_types=1);

namespace Larena\Layout\SiteTemplate;

use Larena\Setting\Contracts\SettingDefinition;
use Larena\Setting\Contracts\SettingValueComparer;
use Larena\Setting\Contracts\SettingValueDifference;
use Larena\Setting\Runtime\SettingListDiff;
use Larena\Setting\Runtime\SettingValueDiff;
use Larena\Setting\Runtime\SettingValueText;

/**
 * Two versions of a page's layout in words (owner decision 2026-12-12: the layout is a setting, `layout.template` and
 * `layout.area.<area>`). An area's blocks are compared block by block: a block is found again by its id (a block
 * without one by what it holds, or, changed, by its type at the same turn), so the comparison says which block was
 * added, which removed, which moved from which place to which, and which fields of a block changed, each «было →
 * стало» in plain words. The template, a choice, reads as its options' labels. Never the stored form.
 */
final class LayoutBlocksComparer implements SettingValueComparer
{
    public function supports(SettingDefinition $definition): bool
    {
        return $definition->key === LayoutSettingDefinitions::TEMPLATE || str_starts_with($definition->key, LayoutSettingDefinitions::AREA_PREFIX);
    }

    public function compare(SettingDefinition $definition, mixed $before, mixed $after, array $constraints = []): array
    {
        $beforeBlocks = self::blocks($before);
        $afterBlocks = self::blocks($after);
        if ($beforeBlocks === null || $afterBlocks === null) {
            return SettingValueDiff::values($before, $after, '', $definition->label, $constraints);
        }

        return self::blockChanges($beforeBlocks, $afterBlocks, $definition->label);
    }

    /**
     * The differences between two lists of blocks.
     *
     * @param list<mixed> $before
     * @param list<mixed> $after
     * @return list<SettingValueDifference>
     */
    public static function blockChanges(array $before, array $after, string $label = ''): array
    {
        return SettingListDiff::compare(
            $before,
            $after,
            static fn (mixed $block): ?string => is_array($block) && (is_string($block['id'] ?? null) || is_int($block['id'] ?? null)) && (string) $block['id'] !== ''
                ? (string) $block['id'] : null,
            static fn (mixed $old, mixed $new): array => self::fields($old, $new),
            static fn (mixed $block): ?string => self::describe($block),
            $label,
            static fn (mixed $block): ?string => is_array($block) && is_string($block['type'] ?? null) ? $block['type'] : null,
        );
    }

    /**
     * What changed inside a block found again: its type, and its fields (params, props, data, settings) one by one.
     *
     * @return list<SettingValueDifference>
     */
    private static function fields(mixed $before, mixed $after): array
    {
        if (!is_array($before) || !is_array($after)) {
            return SettingValueDiff::values($before, $after, '', '');
        }
        $assoc = static fn (mixed $part): bool => $part === null || $part === [] || (is_array($part) && !array_is_list($part));
        $changes = [];
        if (($before['type'] ?? null) !== ($after['type'] ?? null)) {
            $changes[] = new SettingValueDifference('changed', 'type', 'type', SettingValueText::plain($before['type'] ?? null), SettingValueText::plain($after['type'] ?? null));
        }
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $part) {
            if (in_array($part, ['id', 'type'], true)) {
                continue;
            }
            $old = $before[$part] ?? null;
            $new = $after[$part] ?? null;
            if ($old === $new) {
                continue;
            }
            // A block's own fields read by their names (title, body), not under the part that holds them.
            if (in_array($part, ['params', 'props', 'data', 'settings'], true) && $assoc($old) && $assoc($new)) {
                array_push($changes, ...SettingValueDiff::values($old ?? [], $new ?? [], '', '', [], 1));
                continue;
            }
            array_push($changes, ...SettingValueDiff::values($old, $new, (string) $part, (string) $part, [], 1));
        }

        return $changes;
    }

    /** What a block is, for the reader: its title or text, else its type. */
    private static function describe(mixed $block): ?string
    {
        return SettingValueText::summary($block);
    }

    /** @return list<mixed>|null */
    private static function blocks(mixed $value): ?array
    {
        if ($value === null) {
            return [];
        }

        return is_array($value) && array_is_list($value) ? $value : null;
    }
}
