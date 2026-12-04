<?php

// The site blocks of the site model (§4, §5): their names, settings and what a visitor sees when there is nothing.
return [
    'record' => [
        'name' => 'Record',
        'target' => 'Source',
        'record' => 'Which record to show',
        'records' => ['current' => 'The page\'s record', 'node' => 'The record in the address: :name'],
        'empty' => 'The record was not found.',
    ],
    'menu' => [
        'name' => 'Menu',
        'source' => 'Source',
        'sources' => ['structure' => 'Site structure', 'manual' => 'Own list of links'],
        'root' => 'Start from',
        'roots' => ['top' => 'The top of the site', 'current' => 'The current page'],
        'depth' => 'Depth',
        'items' => 'Links',
        'item_title' => 'Title',
        'item_url' => 'Address',
        'empty' => 'The menu has no links yet.',
    ],
    'node' => [
        'filter' => 'From the address: :name',
    ],
];
