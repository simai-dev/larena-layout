<?php

// The site blocks of the site model (§4, §5): their names, settings and what a visitor sees when there is nothing.
return [
    'record' => [
        'name' => 'Запись',
        'target' => 'Источник',
        'record' => 'Какую запись показать',
        'records' => ['current' => 'Запись страницы', 'node' => 'Запись из адреса: :name'],
        'empty' => 'Запись не найдена.',
    ],
    'menu' => [
        'name' => 'Меню',
        'source' => 'Источник',
        'sources' => ['structure' => 'Структура сайта', 'manual' => 'Свой список пунктов'],
        'root' => 'Откуда начинать',
        'roots' => ['top' => 'От корня сайта', 'current' => 'От текущей страницы'],
        'depth' => 'Глубина',
        'items' => 'Пункты',
        'item_title' => 'Название',
        'item_url' => 'Адрес',
        'empty' => 'В меню пока нет пунктов.',
    ],
    'node' => [
        'filter' => 'Из адреса: :name',
    ],
];
