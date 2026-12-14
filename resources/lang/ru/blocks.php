<?php

// The description of the page's blocks in words (review of 2026-12-12): what a comparison of two versions of an area
// says instead of the stored names — each block type, each field, a choice's values and a list's items. A field the
// description does not name reads as words.field, never by its stored name.
return [
    'words' => [
        'block' => 'Блок',
        'kind' => 'Вид блока',
        'field' => 'Настройка блока',
        'set' => 'заданы',
        'changed' => 'изменены',
    ],
    'types' => [
        'larena_text' => 'Текст',
        'larena_menu' => 'Меню',
        'larena_list' => 'Список записей',
        'larena_state' => 'Состояние',
        'larena_content' => 'Материал',
        'larena_asset' => 'Файл',
        'larena_record' => 'Запись',
        'larena_tree' => 'Дерево',
        'larena_docs_header' => 'Шапка документации',
        'larena_docs_tree' => 'Дерево документации',
        'larena_docs_contents' => 'На этой странице',
        'larena_docs_pager' => 'Предыдущая / Следующая',
    ],
    'fields' => [
        'common' => [
            'body' => 'Текст',
            'title' => 'Заголовок',
            'heading' => 'Заголовок',
            'text' => 'Текст',
            'label' => 'Подпись',
            'name' => 'Название',
            'size' => 'Размер',
            'depth' => 'Уровней',
            'root' => 'Какие страницы',
            'source' => 'Откуда пункты',
            'target' => 'Хранилище',
            'links' => 'Ссылки',
            'query' => 'Отбор записей',
            'title_field' => 'Поле заголовка',
            'summary_field' => 'Поле описания',
            'state' => 'Состояние',
            'template' => 'Макет',
            'blocks' => 'Блоки',
            'orientation' => 'Расположение',
        ],
        'larena_menu' => [
            'title' => 'Заголовок меню',
        ],
        'larena_list' => [
            'title' => 'Заголовок списка',
        ],
    ],
    'options' => [
        'root' => ['top' => 'С верхнего уровня сайта', 'current' => 'Под показанной страницей'],
        'source' => ['structure' => 'Структура сайта', 'tree' => 'Дерево хранилища', 'manual' => 'Свой список ссылок'],
        'orientation' => ['vertical' => 'Столбцом', 'horizontal' => 'В строку'],
    ],
    'items' => [
        'links' => ['title' => 'Название', 'url' => 'Адрес'],
    ],
];
