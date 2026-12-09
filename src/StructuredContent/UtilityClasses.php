<?php

declare(strict_types=1);

namespace Larena\Layout\StructuredContent;

use stdClass;

/**
 * Layout parameters as SIMAI Framework utility classes, as the Framework's utilities.mjs prints them. A Document
 * keeps values, never class strings: `columns: 3`, or a value per screen `{xs: 1, md: 2}`. A property of a type's
 * props schema declares the class it becomes (`x-simai-utility`: a template `gap-{value}` or a class per value,
 * for the block's own element or for a part the renderer marks `data-sf-composition-part`), and the classes are
 * printed mobile first: no prefix for the phone, `md:` and the like for wider screens, a prefix only where the value
 * changes.
 *
 * Every class printed here is one a manifest of the Framework names; a value is only ever put into a template the
 * manifest wrote, after the schema has held it to its list or range. Nothing of a Document becomes a class of its
 * own.
 */
final class UtilityClasses
{
    /** The Framework's breakpoints, narrowest first; xs has no prefix. */
    public const BREAKPOINTS = ['xs', 'sm', 'md', 'lg', 'xl', 'xxl'];

    public const KEYWORD = 'x-simai-utility';

    public const PART_ATTRIBUTE = 'data-sf-composition-part';

    /** The extension a block's own modifiers (classes an author adds) live in. */
    public const MODIFIERS_EXTENSION = 'simai.composition:modifiers';

    private const MODIFIER_CLASS = '/^[a-z0-9][a-z0-9:\/_.-]{0,99}$/uD';

    private const MAX_MODIFIERS = 50;

    /**
     * The utility declarations of a props schema property: one, or a list when the value also reaches parts.
     *
     * @return list<array<string, mixed>>
     */
    public static function declarations(mixed $schema): array
    {
        $value = is_array($schema) ? ($schema[self::KEYWORD] ?? null) : null;
        if (! is_array($value) || $value === []) {
            return [];
        }
        if (! array_is_list($value)) {
            return [$value];
        }

        return array_values(array_filter($value, static fn (mixed $entry): bool => is_array($entry) && ! array_is_list($entry)));
    }

    /** Whether a property takes a value per breakpoint. */
    public static function responsive(mixed $schema): bool
    {
        foreach (self::declarations($schema) as $declaration) {
            if (($declaration['responsive'] ?? null) === true) {
                return true;
            }
        }

        return false;
    }

    /** A value held per breakpoint: an object whose keys are breakpoint names. */
    public static function isBreakpointValue(mixed $value): bool
    {
        $keys = array_keys(Js::entries($value));
        if (! Js::isObject($value) || $keys === []) {
            return false;
        }
        foreach ($keys as $key) {
            if (! in_array((string) $key, self::BREAKPOINTS, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A node's props with its type's parameter defaults under them: a property the node leaves unset takes the
     * type's default, the node's own value wins.
     *
     * @param array<string, mixed> $manifest
     * @return array<string, mixed>
     */
    public static function effectiveProps(stdClass $node, array $manifest): array
    {
        $own = Js::entries(Js::get($node, 'props'));
        $defaults = is_array($manifest['parameter_defaults'] ?? null) ? $manifest['parameter_defaults'] : [];
        foreach ($defaults as $key => $value) {
            // A default per screen is an object, as a Document's value per screen is.
            $defaults[$key] = is_array($value) && $value !== [] && ! array_is_list($value) ? (object) $value : $value;
        }

        return [...$defaults, ...$own];
    }

    /**
     * The classes a node's layout parameters print, by part: '' is the block's own element, any other key an inner
     * element the renderer marks. At the phone a value equal to the property's default prints nothing when no wider
     * screen differs; at a wider breakpoint a class is printed only where the value differs from the narrower one,
     * and a class already in force is not printed again.
     *
     * @param array<string, mixed> $manifest
     * @return array<string, list<string>>
     */
    public static function byPart(stdClass $node, array $manifest): array
    {
        $properties = $manifest['props_schema']['properties'] ?? null;
        if (! is_array($properties)) {
            return [];
        }
        $props = self::effectiveProps($node, $manifest);
        $none = new NoContent();
        $same = static fn (mixed $left, mixed $right): bool => $left instanceof NoContent || $right instanceof NoContent ? $left === $right : Js::same($left, $right);
        $parts = [];
        foreach ($properties as $key => $schema) {
            $key = (string) $key;
            if (! array_key_exists($key, $props) || ! is_array($schema)) {
                continue;
            }
            foreach (self::declarations($schema) as $declaration) {
                $part = is_string($declaration['part'] ?? null) ? $declaration['part'] : '';
                $parts[$part] ??= [];
                // A parameter that is not responsive holds one value for every screen.
                $given = ($declaration['responsive'] ?? null) === true ? $props[$key] : (Js::isObject($props[$key]) ? $none : $props[$key]);
                $values = [];
                $current = array_key_exists('default', $schema) ? $schema['default'] : $none;
                foreach (self::BREAKPOINTS as $breakpoint) {
                    if (self::isBreakpointValue($given)) {
                        if (Js::has($given, $breakpoint)) {
                            $current = Js::get($given, $breakpoint);
                        }
                    } elseif (! $given instanceof NoContent) {
                        $current = $given;
                    }
                    $values[$breakpoint] = $current;
                }
                $varies = false;
                foreach (self::BREAKPOINTS as $breakpoint) {
                    $varies = $varies || ! $same($values[$breakpoint], $values['xs']);
                }
                $previous = $none;
                $effective = [];
                foreach (self::BREAKPOINTS as $index => $breakpoint) {
                    $value = $values[$breakpoint];
                    if ($index === 0) {
                        if ($varies || ! (array_key_exists('default', $schema) && $same($value, $schema['default']))) {
                            $effective = self::tokens(self::classOf($declaration, $value));
                            array_push($parts[$part], ...$effective);
                        }
                    } elseif (! $same($value, $previous)) {
                        $next = self::tokens(self::classOf($declaration, $value));
                        foreach ($next as $token) {
                            if (! in_array($token, $effective, true)) {
                                $parts[$part][] = $breakpoint.':'.$token;
                            }
                        }
                        $effective = $next;
                    }
                    $previous = $value;
                }
            }
        }

        return array_map(static fn (array $classes): array => array_values(array_unique($classes)), $parts);
    }

    /**
     * The class (or space-separated classes) one value becomes, without a prefix; '' when it becomes none.
     *
     * @param array<string, mixed> $declaration
     */
    private static function classOf(array $declaration, mixed $value): string
    {
        if ($value === null || $value instanceof NoContent) {
            return '';
        }
        $name = Js::string($value);
        if (is_array($declaration['values'] ?? null) && array_key_exists($name, $declaration['values'])) {
            return Js::string($declaration['values'][$name]);
        }
        if (is_string($declaration['class'] ?? null)) {
            return str_replace('{value}', $name, $declaration['class']);
        }

        return '';
    }

    /** @return list<string> */
    private static function tokens(string $value): array
    {
        return array_values(array_filter(explode(' ', $value), static fn (string $token): bool => $token !== ''));
    }

    /**
     * The classes a declared modifier of the type prints on the block's element (presentation.modifier_utilities).
     *
     * @param array<string, mixed> $manifest
     * @return list<string>
     */
    public static function ofModifiers(stdClass $node, array $manifest): array
    {
        $table = $manifest['presentation']['modifier_utilities'] ?? null;
        $modifiers = Js::get(Js::get($node, 'presentation'), 'modifiers');
        if (! is_array($table) || ! is_array($modifiers)) {
            return [];
        }
        $classes = [];
        foreach ($modifiers as $modifier) {
            $entry = is_string($modifier) ? ($table[$modifier] ?? null) : null;
            foreach (is_array($entry) ? $entry : [] as $class) {
                if (is_string($class)) {
                    $classes[] = $class;
                }
            }
        }

        return $classes;
    }

    /**
     * What a block's own modifiers (classes an author added, the extension simai.composition:modifiers) give on a
     * server: nothing is printed, and each class is reported. The Framework prints such a class only after its
     * utility rules (the browser's RuleLoader) know it; a server has no such rules, so none is printed unchecked.
     *
     * @return list<array{code: string, path: string, message: string}>
     */
    public static function ownModifierNotices(stdClass $node): array
    {
        $extensions = Js::get($node, 'extensions');
        if (! Js::has($extensions, self::MODIFIERS_EXTENSION)) {
            return [];
        }
        $at = 'node:'.Js::string(Js::get($node, 'id'));
        $entry = Js::get($extensions, self::MODIFIERS_EXTENSION);
        $classes = Js::get($entry, 'utilities');
        if (! Js::isObject($entry) || ! is_array($classes)) {
            return [['code' => 'modifiers_invalid', 'path' => $at, 'message' => self::MODIFIERS_EXTENSION.' holds {utilities: [classes]}']];
        }
        $notices = [];
        $seen = [];
        foreach ($classes as $class) {
            if (! is_string($class) || preg_match(self::MODIFIER_CLASS, $class) !== 1) {
                $notices[] = ['code' => 'modifier_invalid', 'path' => $at, 'message' => 'A class is left out of the HTML'];
                continue;
            }
            if (isset($seen[$class])) {
                continue;
            }
            $seen[$class] = true;
            $notices[] = ['code' => 'modifier_rules_unavailable', 'path' => $at, 'message' => $class.' cannot be checked without the utility rules; it is left out of the HTML'];
        }
        if (count($classes) > self::MAX_MODIFIERS) {
            $notices[] = ['code' => 'modifier_limit', 'path' => $at, 'message' => 'More classes than a block takes are left out of the HTML'];
        }

        return $notices;
    }

    /**
     * Adds classes to the element that carries data-sf-composition-id="<id>": the one element each renderer draws for
     * its node. The classes join the element's own, once each; HTML without that element is returned as it came.
     *
     * @param list<string> $classes
     */
    public static function onElement(string $html, mixed $id, array $classes): string
    {
        if ($classes === []) {
            return $html;
        }
        $at = strpos($html, 'data-sf-composition-id="'.Js::escapeHtml($id).'"');
        if ($at === false) {
            return $html;
        }

        return self::intoTag($html, $at, $classes) ?? $html;
    }

    /**
     * Adds classes to the inner element a renderer marks data-sf-composition-part="<part>": the first one after the
     * node's own element and before any other node's.
     *
     * @param list<string> $classes
     * @return array{html: string, found: bool}
     */
    public static function onPart(string $html, mixed $id, string $part, array $classes): array
    {
        $at = strpos($html, 'data-sf-composition-id="'.Js::escapeHtml($id).'"');
        if ($at === false) {
            return ['html' => $html, 'found' => false];
        }
        $marker = strpos($html, self::PART_ATTRIBUTE.'="'.Js::escapeHtml($part).'"', $at);
        // The part belongs to this node only if no other node's element comes first.
        $next = strpos($html, 'data-sf-composition-id="', $at + 1);
        if ($marker === false || ($next !== false && $next < $marker)) {
            return ['html' => $html, 'found' => false];
        }
        if ($classes === []) {
            return ['html' => $html, 'found' => true];
        }
        $placed = self::intoTag($html, $marker, $classes);

        return $placed === null ? ['html' => $html, 'found' => false] : ['html' => $placed, 'found' => true];
    }

    /**
     * The HTML with the classes written into the start tag that holds position $at.
     *
     * @param list<string> $classes
     */
    private static function intoTag(string $html, int $at, array $classes): ?string
    {
        $start = strrpos(substr($html, 0, $at), '<');
        $end = strpos($html, '>', $at);
        if ($start === false || $end === false) {
            return null;
        }
        $tag = substr($html, $start, $end - $start);
        if (preg_match('/\sclass="([^"]*)"/u', $tag, $existing, PREG_OFFSET_CAPTURE) === 1) {
            $own = array_values(array_filter((array) preg_split('/\s+/u', $existing[1][0]), static fn (mixed $name): bool => is_string($name) && $name !== ''));
            $merged = [...$own, ...array_values(array_filter($classes, static fn (string $name): bool => ! in_array($name, $own, true)))];
            $replaced = substr_replace($tag, ' class="'.Js::escapeHtml(implode(' ', $merged)).'"', $existing[0][1], strlen($existing[0][0]));
        } elseif (preg_match('/^<[A-Za-z][A-Za-z0-9-]*/', $tag, $name) === 1) {
            $replaced = $name[0].' class="'.Js::escapeHtml(implode(' ', $classes)).'"'.substr($tag, strlen($name[0]));
        } else {
            return null;
        }

        return substr($html, 0, $start).$replaced.substr($html, $end);
    }
}
