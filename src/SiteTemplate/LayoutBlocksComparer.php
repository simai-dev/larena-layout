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
 *
 * A block and its fields read by the captions of the block's description (review of 2026-12-12: «Текст», not «body»):
 * the words `larena-layout::blocks` give each block type (`types`), each field (`fields`), a choice's values (`options`)
 * and a list's items (`items`); a field the description does not name reads as «Настройка блока», a type as «Блок».
 * No technical name reaches the page.
 */
final class LayoutBlocksComparer implements SettingValueComparer
{
    /** The words of the blocks' description. */
    public const WORDS = 'larena-layout::blocks';

    /** The parts of a block that hold its own fields, read by their names. */
    private const PARTS = ['params', 'props', 'data', 'settings'];

    /** A field read as one value: what it holds is not for the reader field by field (a list's conditions). */
    private const WHOLE = ['query'];

    /** @var \Closure(string): ?string the caption of a key under WORDS, null when the description has none */
    private readonly \Closure $words;

    /** @param (\Closure(string): ?string)|null $words the words of the blocks' description; the package's English ones without */
    public function __construct(?\Closure $words = null)
    {
        $this->words = $words ?? self::packageWords('en');
    }

    /**
     * The words of the package's own description in a language, for a host without a translator (and the tests).
     *
     * @return \Closure(string): ?string
     */
    public static function packageWords(string $locale): \Closure
    {
        $file = dirname(__DIR__, 2).'/resources/lang/'.$locale.'/blocks.php';
        $words = is_file($file) ? require $file : [];

        return static function (string $key) use ($words): ?string {
            if (!str_starts_with($key, self::WORDS.'.')) {
                return null;
            }
            $found = $words;
            foreach (explode('.', substr($key, strlen(self::WORDS) + 1)) as $part) {
                if (!is_array($found) || !array_key_exists($part, $found)) {
                    return null;
                }
                $found = $found[$part];
            }

            return is_string($found) && $found !== '' ? $found : null;
        };
    }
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

        return $this->changes($beforeBlocks, $afterBlocks, $definition->label);
    }

    /**
     * The differences between two lists of blocks, read by the blocks' description.
     *
     * @param list<mixed> $before
     * @param list<mixed> $after
     * @return list<SettingValueDifference>
     */
    public function changes(array $before, array $after, string $label = ''): array
    {
        return SettingListDiff::compare(
            $before,
            $after,
            static fn (mixed $block): ?string => is_array($block) && (is_string($block['id'] ?? null) || is_int($block['id'] ?? null)) && (string) $block['id'] !== ''
                ? (string) $block['id'] : null,
            fn (mixed $old, mixed $new): array => $this->fields($old, $new),
            fn (mixed $block): ?string => $this->describe($block),
            $label,
            static fn (mixed $block): ?string => is_array($block) && is_string($block['type'] ?? null) ? $block['type'] : null,
        );
    }

    /**
     * What changed inside a block found again: its type, and its fields (params, props, data, settings) one by one, by
     * the captions of its description.
     *
     * @return list<SettingValueDifference>
     */
    private function fields(mixed $before, mixed $after): array
    {
        if (!is_array($before) || !is_array($after)) {
            return SettingValueDiff::values($before, $after, '', $this->word('field'));
        }
        $assoc = static fn (mixed $part): bool => $part === null || $part === [] || (is_array($part) && !array_is_list($part));
        $type = is_string($after['type'] ?? null) ? $after['type'] : (is_string($before['type'] ?? null) ? $before['type'] : '');
        $changes = [];
        if (($before['type'] ?? null) !== ($after['type'] ?? null)) {
            $changes[] = new SettingValueDifference('changed', 'type', $this->word('kind'), $this->typeName($before['type'] ?? null), $this->typeName($after['type'] ?? null));
        }
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $part) {
            if (in_array($part, ['id', 'type', 'version'], true)) {
                continue;
            }
            $old = $before[$part] ?? null;
            $new = $after[$part] ?? null;
            if ($old === $new) {
                continue;
            }
            // A block's own fields read by their captions (Текст, Заголовок), not under the part that holds them.
            if (in_array($part, self::PARTS, true) && $assoc($old) && $assoc($new)) {
                array_push($changes, ...$this->ownFields($type, $old ?? [], $new ?? []));
                continue;
            }
            array_push($changes, ...SettingValueDiff::values($old, $new, (string) $part, $this->fieldName($type, (string) $part), [], 1));
        }

        return $changes;
    }

    /**
     * A block's own fields, each by its caption, a choice by its values' captions, a list's items by theirs.
     *
     * @param array<array-key, mixed> $before
     * @param array<array-key, mixed> $after
     * @return list<SettingValueDifference>
     */
    private function ownFields(string $type, array $before, array $after): array
    {
        $changes = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            $key = (string) $key;
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;
            if ($old === $new && array_key_exists($key, $before) === array_key_exists($key, $after)) {
                continue;
            }
            $caption = $this->fieldName($type, $key);
            if (in_array($key, self::WHOLE, true)) {
                $changes[] = new SettingValueDifference('changed', $key, $caption, $old === null ? null : $this->word('set'), $new === null ? null : $this->word('changed'));
                continue;
            }
            $constraints = ['options' => $this->options($key, [$old, $new]), 'items' => ['fields' => $this->itemFields($key, [$old, $new])]];
            if (!array_key_exists($key, $before)) {
                $changes[] = new SettingValueDifference('added', $key, $caption, after: SettingValueText::plain($new, $constraints['options']));
            } elseif (!array_key_exists($key, $after)) {
                $changes[] = new SettingValueDifference('removed', $key, $caption, before: SettingValueText::plain($old, $constraints['options']));
            } else {
                array_push($changes, ...SettingValueDiff::values($old, $new, $key, $caption, $constraints, 1));
            }
        }

        return $changes;
    }

    /**
     * The captions of a choice's values the description gives (`options.<field>.<value>`).
     *
     * @param list<mixed> $values
     * @return array<string, string>
     */
    private function options(string $field, array $values): array
    {
        $options = [];
        foreach ($values as $value) {
            if (is_scalar($value) && ($caption = ($this->words)(self::WORDS.'.options.'.$field.'.'.$value)) !== null) {
                $options[(string) $value] = $caption;
            }
        }

        return $options;
    }

    /**
     * The captions of a list's items' fields (`items.<field>.<key>`), every key the items hold.
     *
     * @param list<mixed> $values
     * @return array<string, array{label: string}>
     */
    private function itemFields(string $field, array $values): array
    {
        $fields = [];
        foreach ($values as $value) {
            foreach (is_array($value) ? $value : [] as $item) {
                foreach (is_array($item) ? array_keys($item) : [] as $key) {
                    $fields[(string) $key] = ['label' => ($this->words)(self::WORDS.'.items.'.$field.'.'.$key) ?? $this->word('field')];
                }
            }
        }

        return $fields;
    }

    /** A field's caption: the block type's own, else the common one, else «Настройка блока». */
    private function fieldName(string $type, string $field): string
    {
        return ($this->words)(self::WORDS.'.fields.'.str_replace('.', '_', $type).'.'.$field)
            ?? ($this->words)(self::WORDS.'.fields.common.'.$field)
            ?? $this->word('field');
    }

    /** A block type's caption, else «Блок». */
    private function typeName(mixed $type): string
    {
        return is_string($type) && $type !== '' ? (($this->words)(self::WORDS.'.types.'.str_replace('.', '_', $type)) ?? $this->word('block')) : '—';
    }

    private function word(string $key): string
    {
        return ($this->words)(self::WORDS.'.words.'.$key) ?? $key;
    }

    /** What a block is, for the reader: its title or text, else its type's caption. */
    private function describe(mixed $block): ?string
    {
        if (!is_array($block)) {
            return SettingValueText::summary($block);
        }
        $said = SettingValueText::summary(array_diff_key($block, ['type' => true]));

        return $said ?? $this->typeName($block['type'] ?? null);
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
