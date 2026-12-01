<?php

declare(strict_types=1);

namespace Larena\Layout\StructuredContent;

/**
 * Inline content as structured content holds it (the SIMAI Framework's inline model 1.2.0, atoms as in 1.3.0): text
 * runs with strong, em, code and strike marks, soft line breaks ({type: break, marks?}), links whose children are
 * text runs and breaks, and the closed list of inline atoms. Drawn as the Framework's renderer draws it: a run's (or a
 * break's) marks nest in the order listed, the first innermost, and a mark outside the list draws no element; an atom
 * draws its element with its declared props as attributes. Extension keys (lowercase names a newer producer adds to a
 * known entry, INLINE_EXTENSION_KEY) ride with the entry and are never drawn.
 */
final class InlineContent
{
    private const TOKEN = '/^[a-z0-9][a-z0-9_\/-]{0,63}$/uD';

    private const MAX_PROP_LENGTH = 1000;

    /** The marks and the element each draws (strike is <s>). */
    public const MARKS = ['strong' => 'strong', 'em' => 'em', 'code' => 'code', 'strike' => 's'];

    /** The model's own names and the Document's forbidden names: an extension key takes none of them. */
    private const RESERVED_KEYS = ['type', 'value', 'marks', 'href', 'children', 'name', 'props'];

    public const FORBIDDEN_KEYS = [
        'html', 'innerhtml', 'script', 'javascript', 'php', 'eval', 'function',
        'expression', 'query', 'sql', 'graphql', 'class', 'classname', 'rootclass',
        'cssclass', 'style', 'secret', 'password', 'token', 'cookie', 'authorization', 'request',
    ];

    // Dated prop aliases of an atom: the badge that shows its icon alone is icon-only (sf-badge 1.6.0); compact is its
    // alias in a Document until 2027-01-01, and an entry with both draws the new one.
    private const PROP_ALIASES = ['badge' => ['compact' => 'icon-only']];

    // Each atom draws one element; its props are a text, a token (a name from a fixed set) or a boolean.
    private const COMPONENTS = [
        'badge' => ['tag' => 'sf-badge', 'required' => [], 'props' => ['text' => 'text', 'icon' => 'token', 'appearance' => 'token', 'scheme' => 'token', 'status' => 'token', 'size' => 'token', 'icon-only' => 'boolean', 'compact' => 'boolean']],
        'kbd' => ['tag' => 'kbd', 'required' => ['text'], 'props' => ['text' => 'text']],
        'icon' => ['tag' => 'sf-icon', 'required' => ['icon'], 'props' => ['icon' => 'token', 'label' => 'text', 'size' => 'token', 'filled' => 'boolean']],
        'button' => ['tag' => 'sf-button', 'required' => [], 'props' => ['text' => 'text', 'icon' => 'token', 'appearance' => 'token', 'scheme' => 'token', 'size' => 'token']],
    ];

    public static function render(mixed $content): string
    {
        if (! is_array($content)) {
            return '';
        }
        $out = '';
        foreach ($content as $inline) {
            $type = Js::get($inline, 'type');
            if ($type === 'link') {
                $out .= '<a href="'.Js::escapeHtml(Js::get($inline, 'href')).'">'.self::render(Js::get($inline, 'children')).'</a>';
                continue;
            }
            if ($type === 'break' && (! Js::has($inline, 'marks') || is_array(Js::get($inline, 'marks')))) {
                // A soft line break inside the marks it carries.
                $out .= self::marked('<br>', Js::get($inline, 'marks'));
                continue;
            }
            if ($type !== 'text') {
                // An atom draws its own element; anything else (validation refuses it) draws nothing.
                $view = self::componentView($inline);
                if ($view === null) {
                    continue;
                }
                $attributes = '';
                foreach ($view['attributes'] as [$name, $value]) {
                    $attributes .= $value === '' ? ' '.$name : ' '.$name.'="'.Js::escapeHtml($value).'"';
                }
                $out .= '<'.$view['tag'].$attributes.'>'.Js::escapeHtml($view['text']).'</'.$view['tag'].'>';
                continue;
            }
            $out .= self::marked(Js::escapeHtml(Js::get($inline, 'value')), Js::get($inline, 'marks'));
        }

        return $out;
    }

    /** Whether a key is accepted as extension data on a known inline entry (the Framework's INLINE_EXTENSION_KEY). */
    public static function isExtensionKey(string $key): bool
    {
        return preg_match('/^[a-z][a-z0-9_.:]{0,63}$/D', $key) === 1 && ! str_starts_with($key, 'on')
            && ! in_array($key, self::RESERVED_KEYS, true) && ! in_array($key, self::FORBIDDEN_KEYS, true);
    }

    // A mark outside the closed list (validation refuses it) draws no element.
    private static function marked(string $output, mixed $marks): string
    {
        foreach (is_array($marks) ? $marks : [] as $mark) {
            $element = is_string($mark) ? (self::MARKS[$mark] ?? null) : null;
            if ($element !== null) {
                $output = '<'.$element.'>'.$output.'</'.$element.'>';
            }
        }

        return $output;
    }

    /**
     * The atom's props under their current names: a dated alias moved to its new prop (the new prop wins).
     *
     * @param array<string, mixed> $props
     * @return array<string, mixed>
     */
    private static function currentProps(string $name, array $props): array
    {
        $aliases = self::PROP_ALIASES[$name] ?? [];
        $out = array_diff_key($props, $aliases);
        foreach ($aliases as $from => $to) {
            if (array_key_exists($from, $props) && ! array_key_exists($to, $out)) {
                $out[$to] = $props[$from];
            }
        }

        return $out;
    }

    /** @return array{tag: string, attributes: list<array{0: string, 1: mixed}>, text: mixed}|null */
    private static function componentView(mixed $node): ?array
    {
        if (! self::isComponent($node)) {
            return null;
        }
        $entry = self::COMPONENTS[Js::get($node, 'name')];
        $props = self::currentProps((string) Js::get($node, 'name'), Js::entries(Js::get($node, 'props')));
        if (Js::get($node, 'name') === 'kbd') {
            return ['tag' => $entry['tag'], 'attributes' => [], 'text' => $props['text'] ?? null];
        }
        $attributes = [];
        foreach (array_keys($entry['props']) as $key) {
            if (isset(self::PROP_ALIASES[Js::get($node, 'name')][$key])) {
                continue;
            }
            if (array_key_exists($key, $props) && $props[$key] !== false) {
                $attributes[] = [$key, $props[$key] === true ? '' : $props[$key]];
            }
        }

        return ['tag' => $entry['tag'], 'attributes' => $attributes, 'text' => ''];
    }

    private static function isComponent(mixed $node): bool
    {
        $name = Js::get($node, 'name');
        if (Js::get($node, 'type') !== 'component' || ! is_string($name) || ! array_key_exists($name, self::COMPONENTS)) {
            return false;
        }
        $entry = self::COMPONENTS[$name];
        foreach (array_keys(Js::entries($node)) as $key) {
            if (! in_array($key, ['type', 'name', 'props'], true) && ! self::isExtensionKey((string) $key)) {
                return false;
            }
        }
        $props = Js::get($node, 'props') ?? new \stdClass();
        if (! Js::isObject($props)) {
            return false;
        }
        $values = Js::entries($props);
        foreach ($entry['required'] as $key) {
            if (! array_key_exists($key, $values)) {
                return false;
            }
        }
        foreach ($values as $key => $value) {
            $kind = $entry['props'][$key] ?? null;
            $ok = match ($kind) {
                'boolean' => is_bool($value),
                'token' => is_string($value) && preg_match(self::TOKEN, $value) === 1,
                'text' => is_string($value) && Js::length($value) <= self::MAX_PROP_LENGTH,
                default => false,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }
}
