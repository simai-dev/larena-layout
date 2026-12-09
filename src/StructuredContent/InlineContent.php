<?php

declare(strict_types=1);

namespace Larena\Layout\StructuredContent;

/**
 * Inline content as structured content holds it (inline model 1.4.0): text runs with strong, em, code and strike
 * marks, soft line breaks, links whose children are text runs and breaks, the closed list of inline atoms, and the
 * form field. Drawn as the SIMAI Framework's renderer draws it: a run's marks nest in the order listed, the first
 * innermost; an atom draws its element with its declared props as attributes; a key a known entry does not define
 * (extension data) draws nothing.
 */
final class InlineContent
{
    private const TOKEN = '/^[a-z0-9][a-z0-9_\/-]{0,63}$/uD';

    private const MAX_PROP_LENGTH = 1000;

    private const MARK_ELEMENTS = ['strong' => 'strong', 'em' => 'em', 'code' => 'code', 'strike' => 's'];

    /** What a form field without a value and without a label draws: a blank line to fill in. */
    public const FIELD_BLANK = '________';

    private const FIELD_KEYS = ['type', 'ref', 'value', 'label', 'marks'];

    private const FIELD_REF = '/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,199}$/uD';

    private const MAX_FIELD_VALUE = 10000;

    private const MAX_FIELD_LABEL = 200;

    // The name rule of an extension key: lowercase, not one of the model's own names, not on*, not a forbidden name.
    private const EXTENSION_KEY = '/^(?!on)(?!(?:type|value|marks|href|children|name|props|html|innerhtml|script|javascript|php|eval|function|expression|query|sql|graphql|class|classname|rootclass|cssclass|style|secret|password|token|cookie|authorization|request)$)[a-z][a-z0-9_.:]{0,63}$/uD';

    // Dated prop aliases of an atom: the old prop is drawn as the new one; an entry that has both draws the new one.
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
            // A soft line break inside the marks it carries.
            if ($type === 'break' && (! Js::has($inline, 'marks') || is_array(Js::get($inline, 'marks')))) {
                $out .= self::marked('<br>', Js::get($inline, 'marks'));
                continue;
            }
            // The form field: its value in its marks; one not filled draws its label, else a blank line, marked
            // missing.
            if ($type === 'field') {
                if (! self::isField($inline)) {
                    continue;
                }
                $value = Js::get($inline, 'value');
                $filled = is_string($value) && $value !== '';
                $output = self::marked(Js::escapeHtml($filled ? $value : (Js::get($inline, 'label') ?? self::FIELD_BLANK)), Js::get($inline, 'marks'));
                $out .= $filled
                    ? '<span data-sf-field="'.Js::escapeHtml(Js::get($inline, 'ref')).'">'.$output.'</span>'
                    : '<span class="color-on-surface-variant" data-sf-field="'.Js::escapeHtml(Js::get($inline, 'ref')).'" data-sf-field-missing="">'.$output.'</span>';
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

    // A mark outside the closed list (validation refuses it) draws no element.
    private static function marked(string $output, mixed $marks): string
    {
        foreach (is_array($marks) ? $marks : [] as $mark) {
            $element = is_string($mark) ? (self::MARK_ELEMENTS[$mark] ?? null) : null;
            if ($element !== null) {
                $output = '<'.$element.'>'.$output.'</'.$element.'>';
            }
        }

        return $output;
    }

    private static function isField(mixed $node): bool
    {
        $ref = Js::get($node, 'ref');
        if (Js::get($node, 'type') !== 'field' || ! is_string($ref) || preg_match(self::FIELD_REF, $ref) !== 1) {
            return false;
        }
        foreach (array_keys(Js::entries($node)) as $key) {
            if (! in_array((string) $key, self::FIELD_KEYS, true) && preg_match(self::EXTENSION_KEY, (string) $key) !== 1) {
                return false;
            }
        }
        foreach (['value' => self::MAX_FIELD_VALUE, 'label' => self::MAX_FIELD_LABEL] as $key => $max) {
            if (Js::has($node, $key)) {
                $value = Js::get($node, $key);
                if (! is_string($value) || Js::length($value) < 1 || Js::length($value) > $max) {
                    return false;
                }
            }
        }
        if (! Js::has($node, 'marks')) {
            return true;
        }
        $marks = Js::get($node, 'marks');
        if (! is_array($marks)) {
            return false;
        }
        foreach ($marks as $mark) {
            if (! is_string($mark) || ! isset(self::MARK_ELEMENTS[$mark])) {
                return false;
            }
        }

        return true;
    }

    /** @return array{tag: string, attributes: list<array{0: string, 1: mixed}>, text: mixed}|null */
    private static function componentView(mixed $node): ?array
    {
        if (! self::isComponent($node)) {
            return null;
        }
        $entry = self::COMPONENTS[Js::get($node, 'name')];
        $name = Js::get($node, 'name');
        $given = Js::entries(Js::get($node, 'props'));
        // The atom's props under their current names: a dated alias moved to its new prop (the new prop wins).
        $aliases = self::PROP_ALIASES[$name] ?? [];
        $props = [];
        foreach ($given as $key => $value) {
            if (! isset($aliases[$key])) {
                $props[$key] = $value;
            }
        }
        foreach ($given as $key => $value) {
            if (isset($aliases[$key]) && ! array_key_exists($aliases[$key], $props)) {
                $props[$aliases[$key]] = $value;
            }
        }
        if ($name === 'kbd') {
            return ['tag' => $entry['tag'], 'attributes' => [], 'text' => $props['text'] ?? null];
        }
        $attributes = [];
        foreach (array_keys($entry['props']) as $key) {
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
            if (! in_array((string) $key, ['type', 'name', 'props'], true) && preg_match(self::EXTENSION_KEY, (string) $key) !== 1) {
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
