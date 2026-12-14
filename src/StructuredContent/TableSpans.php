<?php

declare(strict_types=1);

namespace Larena\Layout\StructuredContent;

/**
 * The merged cells of a table that stand (content.table 1.4.0), and the problems of those that do not: the PHP reading
 * of the Framework's contentTableSpans() (core/js/composition/builtins.mjs). A span stands when it covers more than
 * one cell, lies inside the table (its rows, and the longest row's columns), does not cross from a head row into the
 * body, overlaps no other span and every cell it covers besides its anchor is empty. The renderer draws only the spans
 * that stand; the validator reports the rest, in the Framework's words.
 */
final class TableSpans
{
    /**
     * @param mixed $rows the table's rows (lists of inline content)
     * @param mixed $spans its data.spans, each {row, column, rows, columns}
     * @return array{spans: list<array{row: int, column: int, rows: int, columns: int}>, problems: list<array{code: string, index: int, message: string}>}
     */
    public static function of(mixed $rows, mixed $spans, bool $headRow): array
    {
        $grid = is_array($rows) ? array_values($rows) : [];
        $width = max([0, ...array_map(static fn (mixed $row): int => is_array($row) ? count($row) : 0, $grid)]);
        $taken = [];
        $standing = [];
        $problems = [];
        foreach (is_array($spans) ? array_values($spans) : [] as $index => $span) {
            $row = Js::get($span, 'row');
            $column = Js::get($span, 'column');
            $height = Js::get($span, 'rows');
            $breadth = Js::get($span, 'columns');
            if (! Js::isInteger($row) || ! Js::isInteger($column) || ! Js::isInteger($height) || ! Js::isInteger($breadth)
                || $row < 0 || $column < 0 || $height < 1 || $breadth < 1) {
                $problems[] = ['code' => 'table_span_invalid', 'index' => $index, 'message' => 'A span is {row, column, rows, columns}, whole numbers'];
                continue;
            }
            [$row, $column, $height, $breadth] = [(int) $row, (int) $column, (int) $height, (int) $breadth];
            if ($height === 1 && $breadth === 1) {
                $problems[] = ['code' => 'table_span_invalid', 'index' => $index, 'message' => 'A span covers more than one cell'];
                continue;
            }
            if ($row + $height > count($grid) || $column + $breadth > $width) {
                $problems[] = ['code' => 'table_span_outside', 'index' => $index, 'message' => 'A span reaches past the table of '.count($grid).' rows and '.$width.' columns'];
                continue;
            }
            if ($headRow && $row === 0 && $height > 1) {
                $problems[] = ['code' => 'table_span_crosses_head', 'index' => $index, 'message' => 'A span does not cross from the head row into the body'];
                continue;
            }
            $cells = [];
            for ($r = $row; $r < $row + $height; $r++) {
                for ($c = $column; $c < $column + $breadth; $c++) {
                    $cells[] = [$r, $c];
                }
            }
            if (array_filter($cells, static fn (array $cell): bool => isset($taken[$cell[0].':'.$cell[1]])) !== []) {
                $problems[] = ['code' => 'table_span_overlap', 'index' => $index, 'message' => 'Two spans cover one cell'];
                continue;
            }
            $covers = array_filter($cells, static function (array $cell) use ($grid, $row, $column): bool {
                if ($cell[0] === $row && $cell[1] === $column) {
                    return false;
                }
                // As in JavaScript: a cell that is not there (a short row) is empty, an empty list is empty.
                $line = $grid[$cell[0]] ?? null;
                if (! is_array($line) || ! array_key_exists($cell[1], $line)) {
                    return false;
                }

                return $line[$cell[1]] !== [];
            });
            if ($covers !== []) {
                $problems[] = ['code' => 'table_span_covers_content', 'index' => $index, 'message' => 'A span covers a cell that is not empty'];
                continue;
            }
            foreach ($cells as [$r, $c]) {
                $taken[$r.':'.$c] = $index;
            }
            $standing[] = ['row' => $row, 'column' => $column, 'rows' => $height, 'columns' => $breadth];
        }
        usort($standing, static fn (array $left, array $right): int => [$left['row'], $left['column']] <=> [$right['row'], $right['column']]);

        return ['spans' => $standing, 'problems' => $problems];
    }
}
