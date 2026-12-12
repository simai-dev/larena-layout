<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Larena\Layout\SiteTemplate\LayoutBlocksComparer;
use Larena\Layout\SiteTemplate\LayoutSettingDefinitions;
use Larena\Setting\Contracts\SettingDefinition;
use Larena\Setting\Contracts\SettingValueDifference;
use Larena\Setting\Runtime\SettingValueDiff;

// Owner decision 2026-12-12: the page's layout is a setting. Two versions of an area read block by block, found again by
// their ids: added, removed, moved (from where to where), changed (which fields, «было → стало»); never the stored form.

(static function (): void {
    $comparer = new LayoutBlocksComparer(LayoutBlocksComparer::packageWords('ru'));
    $area = new SettingDefinition(LayoutSettingDefinitions::area('header'), 'larena/layout', 'larena-layout::settings.areas.header', 'appearance', 'content', 'site',
        levels: ['site', 'section', 'page'], lockable: true, localized: true, visitorVisible: true);
    $template = new SettingDefinition(LayoutSettingDefinitions::TEMPLATE, 'larena/layout', 'larena-layout::settings.template', 'appearance', 'choice', 'site',
        'default', optionsSource: LayoutSettingDefinitions::OPTIONS, levels: ['site', 'section', 'page'], lockable: true, visitorVisible: true);
    $other = new SettingDefinition('site.timezone', 'larena/admin', 'Zone', 'general', 'string', 'site');
    assert($comparer->supports($area) && $comparer->supports($template) && !$comparer->supports($other));

    $read = static fn (array $rows): array => array_map(static fn (SettingValueDifference $row): string => $row->kind
        .':'.($row->from ?? '-').'→'.($row->to ?? '-').':'.($row->item ?? '')
        .($row->fields !== [] ? ':'.implode(',', array_map(static fn (SettingValueDifference $field): string
            => $field->kind.' '.$field->label.'='.($field->before ?? '').'→'.($field->after ?? ''), $row->fields)) : ''), $rows);
    $logo = ['id' => 'b-logo', 'type' => 'site.logo', 'params' => ['title' => 'Логотип', 'size' => 'm']];
    $menu = ['id' => 'b-menu', 'type' => 'site.menu', 'params' => ['title' => 'Меню', 'depth' => 1]];
    $search = ['id' => 'b-search', 'type' => 'site.search', 'params' => ['title' => 'Поиск']];
    $phone = ['id' => 'b-phone', 'type' => 'text', 'params' => ['body' => '<p>+7 495 <b>000</b></p>']];
    $banner = ['id' => 'b-banner', 'type' => 'text', 'params' => ['body' => '<p>Скидки</p>']];

    // Added, removed, moved (from where to where) and changed (which fields), in one comparison.
    $menuDeeper = ['id' => 'b-menu', 'type' => 'site.menu', 'params' => ['title' => 'Меню', 'depth' => 2, 'sticky' => true]];
    $rows = $comparer->compare($area, [$logo, $menu, $search, $phone], [$banner, $search, $logo, $menuDeeper]);
    assert($read($rows) === [
        'removed:4→-:+7 495 000',
        'added:-→1:Скидки',
        'moved:3→2:Поиск',
        'changed:2→4:Меню:changed Уровней=1→2,added Настройка блока=→✓',
    ], json_encode($read($rows), JSON_UNESCAPED_UNICODE));
    assert($rows[0]->label === 'larena-layout::settings.areas.header', 'the caption is the setting\'s own');

    // Only moved: putting one block at the top moves nothing else; swapping two moves one.
    assert($read($comparer->compare($area, [$logo, $menu, $search], [$search, $logo, $menu])) === ['moved:3→1:Поиск']);
    assert($read($comparer->compare($area, [$logo, $menu], [$banner, $logo, $menu])) === ['added:-→1:Скидки']);
    // Only a field changed: the block stays where it is.
    $phoneNew = ['id' => 'b-phone', 'type' => 'text', 'params' => ['body' => '<p>+7 495 111</p>']];
    assert($read($comparer->compare($area, [$logo, $phone], [$logo, $phoneNew])) === ['changed:2→2:+7 495 111:changed Текст=+7 495 000→+7 495 111']);
    // A block's type changed under the same id.
    $asText = ['id' => 'b-search', 'type' => 'larena.text', 'params' => ['title' => 'Поиск']];
    $asMenu = ['id' => 'b-search', 'type' => 'larena.menu', 'params' => ['title' => 'Поиск']];
    assert($read($comparer->compare($area, [$asText], [$asMenu])) === ['changed:1→1:Поиск:changed Вид блока=Текст→Меню']);
    // Nothing set before (the area inherited): every block is added; set to none: every block is removed.
    assert($read($comparer->compare($area, null, [$logo, $menu])) === ['added:-→1:Логотип', 'added:-→2:Меню']);
    assert($read($comparer->compare($area, [$logo], [])) === ['removed:1→-:Логотип']);
    assert($comparer->compare($area, [$logo, $menu], [$logo, $menu]) === []);

    // Blocks without ids: found again by what they hold, or, changed, by their type at the same turn.
    $plainA = ['type' => 'text', 'params' => ['body' => 'Первый']];
    $plainB = ['type' => 'site.logo', 'params' => []];
    $plainA2 = ['type' => 'text', 'params' => ['body' => 'Первый, исправленный']];
    assert($read($comparer->compare($area, [$plainA, $plainB], [$plainB, $plainA])) === ['moved:1→2:Первый']);
    assert($read($comparer->compare($area, [$plainA, $plainB], [$plainA2, $plainB])) === ['changed:1→1:Первый, исправленный:changed Текст=Первый→Первый, исправленный']);
    // An empty block's fields filled in read as fields added, not as a list.
    $filled = ['type' => 'site.logo', 'params' => ['size' => 'l']];
    $rowsFilled = $comparer->compare($area, [['id' => 'x', 'type' => 'site.logo', 'params' => []]], [['id' => 'x'] + $filled]);
    assert($read($rowsFilled) === ['changed:1→1:Блок:added Размер=→l'], json_encode($read($rowsFilled), JSON_UNESCAPED_UNICODE));

    // The fields read by the captions of the block's description (review of 2026-12-12): a choice by its values'
    // captions, a list's items by theirs, the list's conditions as one row; never a stored name.
    $menuA = ['type' => 'larena.menu', 'version' => 1, 'params' => ['title' => 'Разделы', 'root' => 'top', 'depth' => 1, 'source' => 'manual',
        'links' => [['title' => 'Главная', 'url' => '/']]]];
    $menuB = ['type' => 'larena.menu', 'version' => 1, 'params' => ['title' => 'Разделы', 'root' => 'current', 'depth' => 1, 'source' => 'manual',
        'links' => [['title' => 'Главная', 'url' => '/home']]]];
    $menuRows = $comparer->compare($area, [$menuA], [$menuB]);
    $menuText = json_encode($read($menuRows), JSON_UNESCAPED_UNICODE);
    assert(str_contains($menuText, 'Какие страницы=С верхнего уровня сайта→Под показанной страницей'), $menuText);
    assert(str_contains($menuText, 'Ссылки'), $menuText);
    // A link changed reads as the link by its name, removed and added under «Ссылки».
    assert($menuRows[0]->fields[1]->label === 'Ссылки' && $menuRows[0]->fields[1]->item === 'Главная');
    $listA = ['type' => 'larena.list', 'version' => 1, 'params' => ['target' => 'storage:news', 'query' => ['sort' => [['field' => 'date']]]]];
    $listB = ['type' => 'larena.list', 'version' => 1, 'params' => ['target' => 'storage:news', 'query' => ['sort' => [['field' => 'title']]]]];
    $listRows = $comparer->compare($area, [$listA], [$listB]);
    assert($read($listRows) === ['changed:1→1:Список записей:changed Отбор записей=заданы→изменены'], json_encode($read($listRows), JSON_UNESCAPED_UNICODE));
    $stored = ['body', 'title', 'root', 'depth', 'source', 'links', 'query', 'target', 'sticky', 'size', 'type', 'url', 'sort', 'field'];
    $labels = static function (array $rows) use (&$labels): array {
        $found = [];
        foreach ($rows as $row) {
            $found[] = $row->label;
            array_push($found, ...$labels($row->fields));
        }

        return $found;
    };
    foreach ([$rows, $menuRows, $listRows, $rowsFilled] as $set) {
        assert(array_intersect($labels($set), $stored) === [], json_encode($labels($set), JSON_UNESCAPED_UNICODE));
    }
    assert((new LayoutBlocksComparer(LayoutBlocksComparer::packageWords('en')))->compare($area, [$menuA], [$menuB])[0]->fields[0]->label === 'Which pages');

    // The template is a choice: «было → стало» by its options' labels.
    $choice = $comparer->compare($template, 'default', 'docs', ['options' => [['value' => 'default', 'label' => 'Обычный'], ['value' => 'docs', 'label' => 'Документация']]]);
    assert(count($choice) === 1 && $choice[0]->kind === 'changed' && $choice[0]->before === 'Обычный' && $choice[0]->after === 'Документация');

    // Through the settings' comparison the area's own value and lock come first; no text holds markup or JSON.
    $all = (new SettingValueDiff([$comparer]))->compare($area, false, null, true, [$phone], false, true);
    assert(array_map(static fn (SettingValueDifference $row): string => $row->kind, $all) === ['own', 'locked', 'added']);
    foreach ([...$rows, ...$all] as $row) {
        foreach ([$row->before, $row->after, $row->item, ...array_map(static fn (SettingValueDifference $field): ?string => $field->after, $row->fields)] as $text) {
            assert($text === null || (!str_contains($text, '<') && !str_contains($text, '{"')), (string) $text);
        }
    }
})();

echo "LayoutBlocksComparerTest passed.\n";
