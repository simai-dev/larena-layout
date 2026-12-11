<?php

declare(strict_types=1);

namespace Larena\Layout\Sources;

/**
 * Data in one of the Framework's data shapes, made on a server: the demo data an editor shows when a source cannot be
 * read (demoData of the pinned delivery's data.mjs), and a source's records put into a shape by a mapping of the
 * shape's fields to the records' fields.
 */
final class ShapeData
{
    private const DEMO_KEYS = ['title', 'text', 'alt', 'label', 'url', 'src'];

    /**
     * Demo data of a shape: each required field filled, the usual ones too, a list with `count` records, addresses `#`
     * and pictures `/example.webp`.
     *
     * @param array<string, mixed> $shape one shape (schema, list?)
     */
    public static function demo(array $shape, int $count = 3): mixed
    {
        $schema = is_array($shape['schema'] ?? null) ? $shape['schema'] : [];
        $data = self::fill($schema, 1, $count);
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                if (is_string($value) && preg_match('/(?:url|src)$/u', (string) $key) === 1) {
                    $data[$key] = '#';
                }
            }
            $data = self::addresses($data);
        }

        return $data;
    }

    /**
     * A source's records in a shape: a list shape lists one entry per record (up to the list's maxItems), any other
     * shape is the first record, or null when there is none.
     *
     * Each field of the mapping takes the record's value of the field it names, as the shape's schema takes it: text cut
     * to its length, a picture `{src}` from an address, a number or a yes/no as it is. A record's `id` is its id unless the
     * mapping names another field; a required text the record does not give (a title) is the record's id; a record that
     * still misses a required field is left out.
     *
     * @param array<string, mixed> $shape one shape (schema, list?)
     * @param list<array{record_id: string, values: array<string, mixed>, url?: ?string}> $records
     * @param array<string, string> $mapping the shape's field => the record's field
     */
    public static function fromRecords(array $shape, array $records, array $mapping): mixed
    {
        $schema = is_array($shape['schema'] ?? null) ? $shape['schema'] : [];
        $list = is_string($shape['list'] ?? null) ? $shape['list'] : null;
        $listSchema = $list !== null && is_array($schema['properties'][$list] ?? null) ? $schema['properties'][$list] : null;
        $item = $listSchema !== null && is_array($listSchema['items'] ?? null) ? $listSchema['items'] : $schema;
        $entries = [];
        $max = $listSchema !== null && is_int($listSchema['maxItems'] ?? null) ? $listSchema['maxItems'] : PHP_INT_MAX;
        foreach ($records as $record) {
            if (count($entries) >= ($listSchema !== null ? $max : 1)) {
                break;
            }
            $entry = self::entry($item, $record, $mapping);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }
        if ($listSchema !== null) {
            return [$list => $entries];
        }

        return $entries[0] ?? null;
    }

    /**
     * @param array<string, mixed> $schema
     * @param array{record_id: string, values: array<string, mixed>, url?: ?string} $record
     * @param array<string, string> $mapping
     * @return array<string, mixed>|null
     */
    private static function entry(array $schema, array $record, array $mapping): ?array
    {
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $entry = [];
        foreach ($properties as $field => $property) {
            $field = (string) $field;
            if (! is_array($property)) {
                continue;
            }
            $raw = isset($mapping[$field]) ? ($record['values'][$mapping[$field]] ?? null) : null;
            if ($raw === null && $field === 'id') {
                $raw = $record['record_id'];
            }
            if ($raw === null && $field === 'url' && is_string($record['url'] ?? null)) {
                $raw = $record['url'];
            }
            $value = self::value($property, $raw);
            if ($value !== null) {
                $entry[$field] = $value;
            }
        }
        foreach (is_array($schema['required'] ?? null) ? $schema['required'] : [] as $required) {
            if (isset($entry[$required])) {
                continue;
            }
            $value = is_array($properties[$required] ?? null) ? self::value($properties[$required], $record['record_id']) : null;
            if ($value === null || ! in_array($required, ['title', 'label'], true)) {
                return null;
            }
            $entry[$required] = $value;
        }

        return $entry;
    }

    /** @param array<string, mixed> $property */
    private static function value(array $property, mixed $raw): mixed
    {
        $type = $property['type'] ?? null;
        if ($type === 'string') {
            if (! is_string($raw) && ! is_int($raw) && ! (is_float($raw) && is_finite($raw))) {
                return null;
            }
            $text = trim((string) $raw);
            if (is_int($property['maxLength'] ?? null)) {
                $text = mb_substr($text, 0, $property['maxLength']);
            }

            return mb_strlen($text) < (is_int($property['minLength'] ?? null) ? $property['minLength'] : 0) ? null : $text;
        }
        if ($type === 'object' && is_array($property['properties']['src'] ?? null)) {
            $src = self::value($property['properties']['src'], $raw);

            return is_string($src) && $src !== '' ? ['src' => $src] : null;
        }
        if ($type === 'integer') {
            return is_int($raw) && $raw >= (is_int($property['minimum'] ?? null) ? $property['minimum'] : PHP_INT_MIN)
                && $raw <= (is_int($property['maximum'] ?? null) ? $property['maximum'] : PHP_INT_MAX) ? $raw : null;
        }
        if ($type === 'boolean') {
            return is_bool($raw) ? $raw : null;
        }

        return null;
    }

    /** @param array<string, mixed> $schema */
    private static function fill(array $schema, int $index, int $count): mixed
    {
        if (is_array($schema['enum'] ?? null) && $schema['enum'] !== []) {
            return $schema['enum'][0];
        }
        $type = $schema['type'] ?? null;
        if ($type === 'object') {
            $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
            $keys = [];
            foreach (is_array($schema['required'] ?? null) ? $schema['required'] : [] as $key) {
                $keys[(string) $key] = true;
            }
            foreach (array_keys($properties) as $key) {
                if (in_array((string) $key, self::DEMO_KEYS, true)) {
                    $keys[(string) $key] = true;
                }
            }
            $object = [];
            foreach (array_keys($keys) as $key) {
                if (is_array($properties[$key] ?? null)) {
                    $object[$key] = self::fill($properties[$key], $index, $count);
                }
            }

            return $object;
        }
        if ($type === 'array') {
            $items = is_array($schema['items'] ?? null) ? $schema['items'] : [];
            $length = min($count, is_int($schema['maxItems'] ?? null) ? $schema['maxItems'] : $count);
            $list = [];
            for ($at = 0; $at < $length; $at++) {
                $list[] = self::fill($items, $at + 1, $count);
            }

            return $list;
        }
        if ($type === 'integer' || $type === 'number') {
            return max(is_int($schema['minimum'] ?? null) ? $schema['minimum'] : 1, 1);
        }
        if ($type === 'boolean') {
            return false;
        }

        return 'Example '.($index ?: 1);
    }

    private static function addresses(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $list = array_is_list($value);
        foreach ($value as $key => $item) {
            if (! $list && in_array($key, ['url', 'src'], true)) {
                $value[$key] = $key === 'src' ? '/example.webp' : '#';
            } else {
                $value[$key] = self::addresses($item);
            }
        }

        return $value;
    }
}
