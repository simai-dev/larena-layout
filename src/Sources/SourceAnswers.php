<?php

declare(strict_types=1);

namespace Larena\Layout\Sources;

use Larena\Layout\Blocks\ContractSchema;

/**
 * The Framework's rules for a host's answer to one source-port request (checkSourceAnswer of the pinned delivery's
 * core/js/composition/data.mjs), on a server: an editor refuses an answer that breaks them whole, so the port holds
 * its answers to them before they leave.
 *
 * - sources: a list of up to 200 objects {id, label, shapes, presets?, revision?}: an id of 1 to 200 characters, a
 *   label, the data shapes it gives (each a known shape); a preset is {id, label?, shape, mapping} whose mapping
 *   names only fields of its shape (the record's fields for a list shape);
 * - fields: a list of up to 500 {key, label, type?}, the key not empty, the label a string;
 * - preview: the data in the binding's shape (the shape's JSON Schema).
 *
 * Values are decoded JSON with objects as arrays; an empty array is taken for an empty object. Each finding is
 * {code, path, message}, as the Framework names them.
 */
final class SourceAnswers
{
    public const MAX_SOURCES = 200;

    public const MAX_FIELDS = 500;

    public const MAX_SOURCE_ID = 200;

    private const SOURCE_FIELDS = ['id', 'label', 'shapes', 'presets', 'revision'];

    private const PRESET_FIELDS = ['id', 'label', 'shape', 'mapping'];

    private const FIELD_FIELDS = ['key', 'label', 'type'];

    /**
     * @param array<string, array<string, mixed>> $shapes the data shapes by name (TypeRegistry::dataShapes())
     * @return list<array{code: string, path: string, message: string}>
     */
    public static function check(string $request, mixed $answer, array $shapes, ?string $shape = null): array
    {
        $found = [];
        $push = static function (string $code, string $path, string $message) use (&$found): void {
            $found[] = ['code' => $code, 'path' => $path, 'message' => $message];
        };
        if ($request === 'sources') {
            if (! is_array($answer) || ! array_is_list($answer) || count($answer) > self::MAX_SOURCES) {
                $push('source_answer_invalid', '$', 'sources is a list of up to 200');

                return $found;
            }
            foreach ($answer as $index => $source) {
                self::source($source, '$['.$index.']', $shapes, $push);
            }
        } elseif ($request === 'fields') {
            if (! is_array($answer) || ! array_is_list($answer) || count($answer) > self::MAX_FIELDS) {
                $push('source_answer_invalid', '$', 'fields is a list of up to 500');

                return $found;
            }
            foreach ($answer as $index => $field) {
                if (! self::isObject($field) || ! is_string($field['key'] ?? null) || $field['key'] === '' || ! is_string($field['label'] ?? null)
                    || array_diff(array_map('strval', array_keys($field)), self::FIELD_FIELDS) !== []) {
                    $push('source_answer_invalid', '$['.$index.']', 'A field is {key, label, type?}');
                }
            }
        } elseif ($request === 'preview') {
            $schema = $shape !== null ? ($shapes[$shape]['schema'] ?? null) : null;
            if (! is_array($schema)) {
                $push('source_shape_unknown', '$', ($shape ?? 'null').' is not a data shape');
            } else {
                foreach (ContractSchema::validate($answer, $schema) as $problem) {
                    $found[] = $problem;
                }
            }
        } else {
            $push('source_request_unknown', '$', $request.' is not a request of the source port');
        }

        return $found;
    }

    /**
     * The fields of a shape a mapping may name: the record's fields for a list shape, else the shape's own
     * (shapeFields of the Framework).
     *
     * @param array<string, mixed>|null $shape
     * @return list<string>
     */
    public static function shapeFields(?array $shape): array
    {
        $own = is_array($shape['schema']['properties'] ?? null) ? $shape['schema']['properties'] : [];
        $list = is_string($shape['list'] ?? null) ? $shape['list'] : null;
        $listed = $list !== null && is_array($own[$list]['items']['properties'] ?? null) ? $own[$list]['items']['properties'] : null;

        return array_map('strval', array_keys($listed ?? $own));
    }

    /** An object of decoded JSON: an array with string keys, or an empty one. */
    public static function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }

    /**
     * @param array<string, array<string, mixed>> $shapes
     * @param callable(string, string, string): void $push
     */
    private static function source(mixed $source, string $at, array $shapes, callable $push): void
    {
        if (! self::isObject($source)) {
            $push('source_answer_invalid', $at, 'A source is an object');

            return;
        }
        foreach (array_keys($source) as $key) {
            if (! in_array((string) $key, self::SOURCE_FIELDS, true)) {
                $push('source_answer_invalid', $at.'.'.$key, 'Unknown source field '.$key);
            }
        }
        $id = $source['id'] ?? null;
        if (! is_string($id) || $id === '' || self::length($id) > self::MAX_SOURCE_ID) {
            $push('source_answer_invalid', $at.'.id', 'A source has an id');
        }
        if (! is_string($source['label'] ?? null) || $source['label'] === '') {
            $push('source_answer_invalid', $at.'.label', 'A source has a label');
        }
        $given = $source['shapes'] ?? null;
        if (! is_array($given) || ! array_is_list($given) || array_filter($given, static fn (mixed $shape): bool => ! is_string($shape) || ! isset($shapes[$shape])) !== []) {
            $push('source_shape_unknown', $at.'.shapes', 'A source names the shapes it gives');
        }
        $presets = is_array($source['presets'] ?? null) && array_is_list($source['presets']) ? $source['presets'] : [];
        foreach ($presets as $index => $preset) {
            $presetAt = $at.'.presets['.$index.']';
            if (! self::isObject($preset) || array_diff(array_map('strval', array_keys($preset)), self::PRESET_FIELDS) !== []
                || ! is_string($preset['id'] ?? null) || ! self::isObject($preset['mapping'] ?? null)) {
                $push('source_preset_invalid', $presetAt, 'A preset is {id, label, shape, mapping}');

                continue;
            }
            $shape = is_string($preset['shape'] ?? null) ? ($shapes[$preset['shape']] ?? null) : null;
            $fields = self::shapeFields($shape);
            foreach (array_keys($preset['mapping']) as $field) {
                if (! in_array((string) $field, $fields, true)) {
                    $push('source_preset_invalid', $presetAt.'.mapping.'.$field, $field.' is no field of '.(is_string($preset['shape'] ?? null) ? $preset['shape'] : 'undefined'));
                }
            }
        }
    }

    /** A string's length as JavaScript counts it (UTF-16 code units). */
    private static function length(string $value): int
    {
        return intdiv(strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')), 2);
    }
}
