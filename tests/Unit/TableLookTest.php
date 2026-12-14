<?php

declare(strict_types=1);

use Larena\Layout\StructuredContent\DocumentHtml;

/**
 * A table's look and its merged cells (content.table 1.4.0, Framework pair GB34): no frame with stripes
 * (props.look = stripe, the look Docara gives its tables) and data.spans, drawn as the Framework's own renderer draws
 * them. The expected markup is what SF.Composition.render of the pinned delivery (ui-56abd2750024,
 * core/js/composition/index.mjs) gives for the same Documents, copied by hand; the spans that do not stand are named
 * with the Framework's codes at the Framework's paths.
 */
function runTableLookTest(): void
{
    $html = new DocumentHtml();
    $text = static fn (string $value): array => [['type' => 'text', 'value' => $value]];
    $page = static fn (array $table): array => ['schema' => 'simai.composition.document', 'schema_version' => 1, 'id' => 'page',
        'profile' => 'ui-layout', 'locale' => 'en', 'root' => ['id' => 'root', 'type' => 'layout.page', 'slots' => ['default' => [$table]]]];
    $drawn = static function (array $document) use ($html): string {
        $answer = $html->of($document);
        assert(DocumentHtml::refusals($answer->diagnostics) === [], json_encode($answer->diagnostics));
        assert($answer->assets === ['utility/table-frame'], json_encode($answer->assets));

        return $answer->html;
    };

    // No frame, with stripes: a block that scrolls sideways, the table's own margin the flow's gap.
    $stripe = $drawn($page(['id' => 't', 'type' => 'content.table', 'props' => ['look' => 'stripe'],
        'data' => ['rows' => [[$text('A'), $text('B')], [$text('1'), $text('2')], [$text('3'), $text('4')]]]]));
    assert($stripe === '<main data-sf-composition-id="root"><div class="overflow-x-auto" data-sf-composition-id="t"><table class="table table-stripe m-0"><thead><tr><th scope="col">A</th><th scope="col">B</th></tr></thead><tbody><tr><td>1</td><td>2</td></tr><tr><td>3</td><td>4</td></tr></tbody></table></div></main>', $stripe);

    // Merged cells in the frame: the anchor cell spans, the covered ones are not drawn, the cells carry the marks the
    // table utilities read, and each band of rows a row span ties together is a tbody of its own.
    $spans = $drawn($page(['id' => 't', 'type' => 'content.table', 'props' => ['header' => 'row', 'align' => ['start', 'end', 'center']],
        'data' => ['rows' => [[$text('H1'), $text('H2'), $text('H3')], [$text('a'), [], $text('c')], [$text('d'), $text('e'), []], [$text('g'), $text('h'), []]],
            'spans' => [['row' => 1, 'column' => 0, 'rows' => 1, 'columns' => 2], ['row' => 2, 'column' => 2, 'rows' => 2, 'columns' => 1]]]]));
    assert($spans === '<main data-sf-composition-id="root"><div class="table-frame" data-sf-composition-id="t"><table class="table"><thead><tr><th scope="col" data-sf-cell="first">H1</th><th scope="col" class="text-end" data-sf-cell="even">H2</th><th scope="col" class="text-center" data-sf-cell="last">H3</th></tr></thead><tbody data-sf-band="odd"><tr><td colspan="2" data-sf-cell="first">a</td><td class="text-center" data-sf-cell="last">c</td></tr></tbody><tbody data-sf-band="even"><tr><td data-sf-cell="first">d</td><td class="text-end" data-sf-cell="even">e</td><td rowspan="2" class="text-center" data-sf-cell="last bottom"></td></tr><tr><td data-sf-cell="first bottom">g</td><td class="text-end" data-sf-cell="even bottom">h</td></tr></tbody></table></div></main>', $spans);

    // Both: stripes over bands, a head column, a caption.
    $bands = $drawn($page(['id' => 't', 'type' => 'content.table', 'props' => ['look' => 'stripe', 'header' => 'both'],
        'data' => ['caption' => $text('Cap'), 'rows' => [[$text('H'), $text('X')], [$text('r1'), $text('a')], [$text('r2'), []], [$text('r3'), $text('b')]],
            'spans' => [['row' => 1, 'column' => 1, 'rows' => 2, 'columns' => 1]]]]));
    assert($bands === '<main data-sf-composition-id="root"><div class="overflow-x-auto" data-sf-composition-id="t"><table class="table table-stripe m-0"><caption>Cap</caption><thead><tr><th scope="col" data-sf-cell="first">H</th><th scope="col" data-sf-cell="last even">X</th></tr></thead><tbody data-sf-band="odd"><tr><th scope="row" data-sf-cell="first">r1</th><td rowspan="2" data-sf-cell="last even">a</td></tr><tr><th scope="row" data-sf-cell="first">r2</th></tr></tbody><tbody data-sf-band="even"><tr><th scope="row" data-sf-cell="first bottom">r3</th><td data-sf-cell="last even bottom">b</td></tr></tbody></table></div></main>', $bands);

    // The frame without spans is drawn as before 1.4.0.
    $frame = $drawn($page(['id' => 't', 'type' => 'content.table', 'data' => ['rows' => [[$text('A')], [$text('1')]]]]));
    assert($frame === '<main data-sf-composition-id="root"><div class="table-frame" data-sf-composition-id="t"><table class="table"><thead><tr><th scope="col">A</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table></div></main>', $frame);

    // A look the contract does not know is refused by the type's schema.
    $unknown = $html->of($page(['id' => 't', 'type' => 'content.table', 'props' => ['look' => 'grid'], 'data' => ['rows' => [[$text('A')]]]]));
    assert(DocumentHtml::refusals($unknown->diagnostics) !== [], json_encode($unknown->diagnostics));

    // The spans that do not stand: across the head row, over a cell with content, a single cell, past the table.
    $bad = $html->of($page(['id' => 't', 'type' => 'content.table',
        'data' => ['rows' => [[$text('H'), $text('X')], [$text('a'), $text('b')]], 'spans' => [
            ['row' => 0, 'column' => 0, 'rows' => 2, 'columns' => 1], ['row' => 1, 'column' => 0, 'rows' => 1, 'columns' => 2],
            ['row' => 1, 'column' => 0, 'rows' => 1, 'columns' => 1], ['row' => 1, 'column' => 1, 'rows' => 5, 'columns' => 1]]]]));
    $named = array_map(static fn (array $diagnostic): array => [$diagnostic['code'], $diagnostic['path']], array_values(array_filter($bad->diagnostics,
        static fn (array $diagnostic): bool => str_starts_with($diagnostic['code'], 'table_span_'))));
    assert($named === [['table_span_crosses_head', '$.root.slots.default[0].data.spans[0]'], ['table_span_covers_content', '$.root.slots.default[0].data.spans[1]'], ['table_span_invalid', '$.root.slots.default[0].data.spans[2]'], ['table_span_outside', '$.root.slots.default[0].data.spans[3]']], json_encode($named));

    echo "TableLookTest passed.\n";
}

runTableLookTest();
