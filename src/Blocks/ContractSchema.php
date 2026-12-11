<?php

declare(strict_types=1);

namespace Larena\Layout\Blocks;

use Larena\Layout\StructuredContent\Js;

/**
 * A JSON Schema reader for the Framework's contract schemas (draft 2020-12 as they are written: $ref to #/$defs,
 * anyOf, type, const, enum, string, number, list and object bounds, required, properties, additionalProperties as
 * false or a schema, propertyNames, maxProperties). It holds a package's program block to the delivery's own
 * composition-type-manifest schema; a node's data and props are held to their type's schemas by the Validator, which
 * reads the narrower subset the Framework's renderer reads.
 *
 * A value is a decoded JSON value with objects as arrays (assoc), as a YAML declaration is read: an empty array is
 * taken for whatever the schema asks at that place (an empty object or an empty list). Each finding is
 * {code, path, message}, the path a JSON path from $.
 */
final class ContractSchema
{
    private const MAX_DEPTH = 64;

    /** @param array<string, mixed> $root the whole schema, for $ref */
    private function __construct(private readonly array $root)
    {
    }

    /**
     * @param array<string, mixed> $schema
     * @return list<array{code: string, path: string, message: string}>
     */
    public static function validate(mixed $value, array $schema, string $path = '$'): array
    {
        $found = [];
        (new self($schema))->check($value, $schema, $path, $found, 0);

        return $found;
    }

    /**
     * @param array<array-key, mixed> $schema
     * @param list<array{code: string, path: string, message: string}> $found
     */
    private function check(mixed $value, array $schema, string $path, array &$found, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            $found[] = ['code' => 'contract_depth', 'path' => $path, 'message' => 'The value is nested too deeply'];

            return;
        }
        if (is_string($schema['$ref'] ?? null)) {
            $target = $this->resolve($schema['$ref']);
            if ($target === null) {
                $found[] = ['code' => 'contract_ref_unknown', 'path' => $path, 'message' => 'The schema names '.$schema['$ref'].', which it does not hold'];

                return;
            }
            $this->check($value, $target, $path, $found, $depth + 1);
        }
        if (is_array($schema['anyOf'] ?? null)) {
            $matched = false;
            foreach ($schema['anyOf'] as $candidate) {
                $local = [];
                $this->check($value, is_array($candidate) ? $candidate : [], $path, $local, $depth + 1);
                $matched = $matched || $local === [];
            }
            if (! $matched) {
                $found[] = ['code' => 'contract_any_of', 'path' => $path, 'message' => 'The value matches none of the allowed shapes'];
            }
        }
        if (array_key_exists('const', $schema) && ! self::same($value, $schema['const'])) {
            $found[] = ['code' => 'contract_const', 'path' => $path, 'message' => 'The value must be '.Js::string($schema['const'])];

            return;
        }
        if (is_array($schema['enum'] ?? null)) {
            $in = false;
            foreach ($schema['enum'] as $allowed) {
                $in = $in || self::same($value, $allowed);
            }
            if (! $in) {
                $found[] = ['code' => 'contract_enum', 'path' => $path, 'message' => 'The value is not one of the allowed values'];

                return;
            }
        }
        $kind = self::kind($value);
        if (isset($schema['type'])) {
            $types = is_array($schema['type']) ? $schema['type'] : [$schema['type']];
            if (! in_array($kind, $types, true) && ! ($kind === 'integer' && in_array('number', $types, true))
                && ! ($value === [] && (in_array('object', $types, true) || in_array('array', $types, true)))) {
                $found[] = ['code' => 'contract_type', 'path' => $path, 'message' => 'Expected '.implode(' or ', array_map('strval', $types))];

                return;
            }
            if ($value === []) {
                $kind = in_array('object', $types, true) ? 'object' : 'array';
            }
        }
        if (is_string($value)) {
            $length = mb_strlen($value, 'UTF-8');
            if (isset($schema['minLength']) && $length < $schema['minLength']) {
                $found[] = ['code' => 'contract_min_length', 'path' => $path, 'message' => 'The text is too short'];
            }
            if (isset($schema['maxLength']) && $length > $schema['maxLength']) {
                $found[] = ['code' => 'contract_max_length', 'path' => $path, 'message' => 'The text is too long'];
            }
            if (is_string($schema['pattern'] ?? null) && preg_match(self::pattern($schema['pattern']), $value) !== 1) {
                $found[] = ['code' => 'contract_pattern', 'path' => $path, 'message' => 'The text has an invalid format'];
            }
        }
        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $found[] = ['code' => 'contract_minimum', 'path' => $path, 'message' => 'The number is too small'];
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                $found[] = ['code' => 'contract_maximum', 'path' => $path, 'message' => 'The number is too large'];
            }
        }
        if ($kind === 'array' && is_array($value)) {
            $count = count($value);
            if (isset($schema['minItems']) && $count < $schema['minItems']) {
                $found[] = ['code' => 'contract_min_items', 'path' => $path, 'message' => 'The list has too few items'];
            }
            if (isset($schema['maxItems']) && $count > $schema['maxItems']) {
                $found[] = ['code' => 'contract_max_items', 'path' => $path, 'message' => 'The list has too many items'];
            }
            if (($schema['uniqueItems'] ?? false) === true && count(array_unique(array_map(static fn (mixed $entry): string => (string) json_encode($entry), $value))) !== $count) {
                $found[] = ['code' => 'contract_unique_items', 'path' => $path, 'message' => 'The list holds an item twice'];
            }
            if (is_array($schema['items'] ?? null)) {
                foreach ($value as $index => $entry) {
                    $this->check($entry, $schema['items'], $path.'['.$index.']', $found, $depth + 1);
                }
            }
        }
        if ($kind === 'object' && is_array($value)) {
            $this->object($value, $schema, $path, $found, $depth);
        }
    }

    /**
     * @param array<array-key, mixed> $value
     * @param array<array-key, mixed> $schema
     * @param list<array{code: string, path: string, message: string}> $found
     */
    private function object(array $value, array $schema, string $path, array &$found, int $depth): void
    {
        if (isset($schema['maxProperties']) && count($value) > $schema['maxProperties']) {
            $found[] = ['code' => 'contract_max_properties', 'path' => $path, 'message' => 'The object has too many fields'];
        }
        foreach (is_array($schema['required'] ?? null) ? $schema['required'] : [] as $key) {
            if (! array_key_exists($key, $value)) {
                $found[] = ['code' => 'contract_required', 'path' => $path.'.'.$key, 'message' => 'The field '.$key.' is required'];
            }
        }
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $additional = $schema['additionalProperties'] ?? true;
        foreach ($value as $key => $entry) {
            $key = (string) $key;
            if (is_array($schema['propertyNames'] ?? null)) {
                $local = [];
                $this->check($key, $schema['propertyNames'], $path.'.'.$key, $local, $depth + 1);
                if ($local !== []) {
                    $found[] = ['code' => 'contract_property_name', 'path' => $path.'.'.$key, 'message' => 'The field name '.$key.' is not allowed'];
                }
            }
            if (array_key_exists($key, $properties)) {
                $this->check($entry, is_array($properties[$key]) ? $properties[$key] : [], $path.'.'.$key, $found, $depth + 1);
            } elseif ($additional === false) {
                $found[] = ['code' => 'contract_additional_property', 'path' => $path.'.'.$key, 'message' => 'The field '.$key.' is not allowed'];
            } elseif (is_array($additional)) {
                $this->check($entry, $additional, $path.'.'.$key, $found, $depth + 1);
            }
        }
    }

    /** @return array<array-key, mixed>|null */
    private function resolve(string $reference): ?array
    {
        if (! str_starts_with($reference, '#/')) {
            return null;
        }
        $at = $this->root;
        foreach (explode('/', substr($reference, 2)) as $step) {
            $step = str_replace(['~1', '~0'], ['/', '~'], $step);
            if (! is_array($at) || ! array_key_exists($step, $at)) {
                return null;
            }
            $at = $at[$step];
        }

        return is_array($at) ? $at : null;
    }

    /**
     * The JSON kind of a value read as assoc arrays: a list is an array, a keyed array an object; an empty array is
     * left to the schema (kind 'empty').
     */
    private static function kind(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => floor($value) === $value && is_finite($value) ? 'integer' : 'number',
            is_string($value) => 'string',
            $value === [] => 'empty',
            is_array($value) && array_is_list($value) => 'array',
            is_array($value) => 'object',
            default => 'unknown',
        };
    }

    private static function same(mixed $left, mixed $right): bool
    {
        if ((is_int($left) || is_float($left)) && (is_int($right) || is_float($right))) {
            return (float) $left === (float) $right;
        }

        return $left === $right;
    }

    /** A schema's pattern is a JavaScript regular expression: \uXXXX is PCRE's \x{XXXX}. */
    private static function pattern(string $pattern): string
    {
        return '~'.str_replace('~', '\~', (string) preg_replace('/\\\\u([0-9a-fA-F]{4})/', '\\x{$1}', $pattern)).'~uD';
    }
}
