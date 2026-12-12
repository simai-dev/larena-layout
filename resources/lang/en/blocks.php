<?php

// The description of the page's blocks in words (review of 2026-12-12): what a comparison of two versions of an area
// says instead of the stored names — each block type, each field, a choice's values and a list's items. A field the
// description does not name reads as words.field, never by its stored name.
return [
    'words' => [
        'block' => 'Block',
        'kind' => 'Block kind',
        'field' => 'Block setting',
        'set' => 'set',
        'changed' => 'changed',
    ],
    'types' => [
        'larena_text' => 'Text',
        'larena_menu' => 'Menu',
        'larena_list' => 'Record list',
        'larena_state' => 'State',
        'larena_content' => 'Article',
        'larena_asset' => 'File',
        'larena_record' => 'Record',
        'larena_tree' => 'Tree',
        'larena_docs_header' => 'Documentation header',
        'larena_docs_tree' => 'Documentation tree',
        'larena_docs_contents' => 'On this page',
        'larena_docs_pager' => 'Previous / Next',
    ],
    'fields' => [
        'common' => [
            'body' => 'Text',
            'title' => 'Title',
            'heading' => 'Heading',
            'text' => 'Text',
            'label' => 'Label',
            'name' => 'Name',
            'size' => 'Size',
            'depth' => 'Levels',
            'root' => 'Which pages',
            'source' => 'Items from',
            'target' => 'Storage',
            'links' => 'Links',
            'query' => 'Record filter',
            'title_field' => 'Title field',
            'summary_field' => 'Summary field',
            'state' => 'State',
            'template' => 'Layout',
            'blocks' => 'Blocks',
            'orientation' => 'Orientation',
        ],
        'larena_menu' => [
            'title' => 'Menu title',
        ],
        'larena_list' => [
            'title' => 'List title',
        ],
    ],
    'options' => [
        'root' => ['top' => 'From the top of the site', 'current' => 'Under the page shown'],
        'source' => ['structure' => 'Site structure', 'tree' => 'Storage tree', 'manual' => 'Own list of links'],
        'orientation' => ['vertical' => 'In a column', 'horizontal' => 'In a row'],
    ],
    'items' => [
        'links' => ['title' => 'Name', 'url' => 'Address'],
    ],
];
