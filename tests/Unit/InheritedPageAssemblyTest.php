<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Larena\Layout\Contracts\PageLayoutLevels;
use Larena\Layout\Runtime\InheritedPageAssembly;

/** Test data only: what each level of a place carries, kept in memory. */
final class InheritedPageAssemblyTestLevels implements PageLayoutLevels
{
    /** @var list<array{0: string, 1: string, 2: string}> */
    public array $asked = [];

    /**
     * @param  array<string, array<string, mixed>>  $levels  ref => level value (areas per language under areas.<language>)
     * @param  array<string, array<string, mixed>>  $layouts  ref => layout document
     */
    public function __construct(private readonly array $levels, private readonly array $layouts)
    {
    }

    public function level(string $level, string $ref, string $language): array
    {
        $this->asked[] = [$level, $ref, $language];
        $value = $this->levels[$ref] ?? [];

        return [
            'layout' => $value['layout'] ?? null,
            'layout_locked' => $value['layout_locked'] ?? false,
            'areas' => $value['areas'][$language] ?? [],
            'locked' => $value['locked'] ?? [],
        ];
    }

    public function layout(string $ref): ?array
    {
        return $this->layouts[$ref] ?? null;
    }
}

/** @param  array<string, string>  $landmarks  region name => landmark */
function inheritedPageAssemblyLayout(string $id, array $landmarks): array
{
    $regions = [];
    foreach ($landmarks as $name => $landmark) {
        $regions[] = ['id' => $id.'-'.$name, 'type' => 'layout.region', 'props' => ['name' => $name, 'landmark' => $landmark], 'slots' => ['default' => []]];
    }

    return [
        'schema' => 'simai.composition.document', 'schema_version' => 1, 'id' => $id, 'profile' => 'ui-layout', 'locale' => 'ru',
        // The regions stand at the root: banner, main and contentinfo are landmarks of the document, not of a page in it.
        'root' => ['id' => $id.'-shell', 'type' => 'layout.regions', 'slots' => ['regions' => $regions]],
    ];
}

/** @return list<array<string, mixed>> */
function inheritedPageAssemblyText(string $id, string $text): array
{
    return [['id' => $id, 'type' => 'content.paragraph', 'data' => ['content' => [['type' => 'text', 'value' => $text]]]]];
}

/** @return array<string, list<string>> region name => its texts */
function inheritedPageAssemblyTexts(array $document): array
{
    $texts = [];
    foreach ($document['root']['slots']['regions'] as $region) {
        $found = [];
        array_walk_recursive($region['slots']['default'], static function (mixed $value, string|int $key) use (&$found): void {
            if ($key === 'value') {
                $found[] = $value;
            }
        });
        $texts[$region['props']['name']] = $found;
    }

    return $texts;
}

function runInheritedPageAssemblyTest(): void
{
    $place = [['level' => 'site', 'ref' => 'site:s1'], ['level' => 'section', 'ref' => 'section:/about/'], ['level' => 'page', 'ref' => 'page:/about/team/']];
    $layouts = [
        'preset:both' => inheritedPageAssemblyLayout('both', ['header' => 'banner', 'aside' => 'complementary', 'main' => 'main', 'footer' => 'contentinfo']),
        'preset:page' => inheritedPageAssemblyLayout('plain', ['header' => 'banner', 'main' => 'main', 'footer' => 'contentinfo']),
        'own:no-main' => inheritedPageAssemblyLayout('nomain', ['header' => 'banner', 'footer' => 'contentinfo']),
    ];
    $page = ['schema' => 'simai.composition.document', 'schema_version' => 1, 'id' => 'page-team', 'profile' => 'ui-layout', 'locale' => 'ru',
        'root' => ['id' => 'root', 'type' => 'layout.page', 'slots' => ['default' => inheritedPageAssemblyText('team-1', 'Команда')]]];
    $site = ['layout' => 'preset:both', 'areas' => [
        'ru' => ['header' => inheritedPageAssemblyText('h-1', 'Шапка сайта'), 'footer' => inheritedPageAssemblyText('f-1', 'Подвал сайта'), 'aside' => inheritedPageAssemblyText('a-1', 'Колонка сайта')],
        'en' => ['header' => inheritedPageAssemblyText('h-1', 'Site header'), 'footer' => inheritedPageAssemblyText('f-1', 'Site footer')],
    ]];

    // Inherit, replace, clear: the section replaces the column, the page clears the footer, the header comes from the site.
    $levels = new InheritedPageAssemblyTestLevels([
        'site:s1' => $site,
        'section:/about/' => ['areas' => ['ru' => ['aside' => inheritedPageAssemblyText('a-2', 'Колонка раздела')]]],
        'page:/about/team/' => ['areas' => ['ru' => ['footer' => []]]],
    ], $layouts);
    $answer = (new InheritedPageAssembly($levels))->assemble($place, 'ru', $page);
    assert($answer['problems'] === [], json_encode($answer['problems'], JSON_UNESCAPED_UNICODE));
    assert($answer['document']['id'] === 'page-team' && $answer['document']['locale'] === 'ru');
    assert(inheritedPageAssemblyTexts($answer['document']) === ['header' => ['Шапка сайта'], 'aside' => ['Колонка раздела'], 'main' => ['Команда'], 'footer' => []], json_encode(inheritedPageAssemblyTexts($answer['document']), JSON_UNESCAPED_UNICODE));
    assert($answer['layout'] === ['ref' => 'preset:both', 'origin' => 'site', 'origin_ref' => 'site:s1', 'state' => 'inherited', 'locked' => false]);
    assert($answer['areas'] === [
        'header' => ['origin' => 'site', 'origin_ref' => 'site:s1', 'state' => 'inherited', 'locked' => false],
        'aside' => ['origin' => 'section', 'origin_ref' => 'section:/about/', 'state' => 'inherited', 'locked' => false],
        'main' => ['origin' => 'page', 'origin_ref' => 'page:/about/team/', 'state' => 'replaced', 'locked' => false],
        'footer' => ['origin' => 'page', 'origin_ref' => 'page:/about/team/', 'state' => 'cleared', 'locked' => false],
    ], json_encode($answer['areas']));
    assert($answer['refused'] === [] && $answer['unplaced'] === []);
    assert($levels->asked === [['site', 'site:s1', 'ru'], ['section', 'section:/about/', 'ru'], ['page', 'page:/about/team/', 'ru']], 'each level is asked once');
    // The marks are answered beside the document, never written into it.
    assert(! str_contains((string) json_encode($answer['document']), 'origin'));

    // Each language resolves its own areas; an area no level sets for it stays empty and unset.
    $english = (new InheritedPageAssembly($levels))->assemble($place, 'en', $page);
    assert($english['problems'] === [] && $english['document']['locale'] === 'en');
    assert(inheritedPageAssemblyTexts($english['document'])['header'] === ['Site header']);
    assert($english['areas']['aside'] === ['origin' => null, 'origin_ref' => null, 'state' => 'unset', 'locked' => false]);

    // A lock above: the site locks the header and the layout; the page's own header and layout are refused, not used.
    $locked = new InheritedPageAssemblyTestLevels([
        'site:s1' => [...$site, 'locked' => ['header'], 'layout_locked' => true],
        'page:/about/team/' => ['layout' => 'preset:page', 'areas' => ['ru' => ['header' => inheritedPageAssemblyText('h-2', 'Своя шапка'), 'main' => inheritedPageAssemblyText('m-2', 'Не сюда'), 'banner-x' => []]]],
    ], $layouts);
    $answer = (new InheritedPageAssembly($locked))->assemble($place, 'ru', $page);
    assert($answer['problems'] === []);
    assert(inheritedPageAssemblyTexts($answer['document'])['header'] === ['Шапка сайта']);
    assert(inheritedPageAssemblyTexts($answer['document'])['main'] === ['Команда'], 'no level sets the main region: it is the page');
    assert($answer['layout']['ref'] === 'preset:both' && $answer['layout']['locked'] === true);
    assert($answer['areas']['header'] === ['origin' => 'site', 'origin_ref' => 'site:s1', 'state' => 'inherited', 'locked' => true]);
    assert($answer['refused'] === [
        ['area' => '', 'level' => 'page', 'ref' => 'page:/about/team/', 'reason' => 'locked_above'],
        ['area' => 'header', 'level' => 'page', 'ref' => 'page:/about/team/', 'reason' => 'locked_above'],
        ['area' => 'main', 'level' => 'page', 'ref' => 'page:/about/team/', 'reason' => 'main_is_the_page'],
    ], json_encode($answer['refused']));
    assert($answer['unplaced'] === ['banner-x'], 'an area the layout has no region for is named, not drawn');

    // A lock on the target itself does not mark the area locked: only a level above forbids.
    $own = new InheritedPageAssemblyTestLevels(['site:s1' => $site, 'page:/about/team/' => ['locked' => ['header'], 'layout' => 'preset:page']], $layouts);
    $answer = (new InheritedPageAssembly($own))->assemble($place, 'ru', $page);
    assert($answer['areas']['header']['locked'] === false && $answer['layout']['state'] === 'replaced');
    assert(array_keys($answer['areas']) === ['header', 'main', 'footer'] && $answer['unplaced'] === ['aside'], 'the page layout has no column');

    // An area whose node ids clash with the page is dropped, not drawn twice.
    $clash = new InheritedPageAssemblyTestLevels(['site:s1' => ['layout' => 'preset:page', 'areas' => ['ru' => ['header' => inheritedPageAssemblyText('team-1', 'Шапка')]]]], $layouts);
    $answer = (new InheritedPageAssembly($clash))->assemble($place, 'ru', $page);
    assert($answer['problems'] === [] && $answer['areas']['header']['state'] === 'dropped');
    assert(inheritedPageAssemblyTexts($answer['document'])['header'] === []);
    assert($answer['refused'] === [['area' => 'header', 'level' => 'site', 'ref' => 'site:s1', 'reason' => 'id_clash']]);

    // Malformed answers of a level are left out rather than trusted.
    $odd = new InheritedPageAssemblyTestLevels(['site:s1' => ['layout' => 'preset:page', 'areas' => ['ru' => ['header' => 'html', 'Footer' => [], 'footer' => ['x']]]]], $layouts);
    $answer = (new InheritedPageAssembly($odd))->assemble($place, 'ru', $page);
    assert($answer['problems'] === [] && $answer['areas']['header']['state'] === 'unset' && $answer['areas']['footer']['state'] === 'unset' && $answer['unplaced'] === []);

    // What cannot be assembled is said, and no document is answered.
    $codes = static fn (array $answer): array => [$answer['document'], array_column($answer['problems'], 'code')];
    $none = new InheritedPageAssemblyTestLevels([], $layouts);
    assert($codes((new InheritedPageAssembly($none))->assemble($place, 'ru', $page)) === [null, ['layout_missing']]);
    assert($codes((new InheritedPageAssembly($none))->assemble([], 'ru', $page)) === [null, ['place_invalid']]);
    assert($codes((new InheritedPageAssembly($none))->assemble($place, 'ru', ['root' => 'x'])) === [null, ['page_invalid']]);
    $unknown = new InheritedPageAssemblyTestLevels(['site:s1' => ['layout' => 'preset:gone']], $layouts);
    assert($codes((new InheritedPageAssembly($unknown))->assemble($place, 'ru', $page)) === [null, ['layout_unknown']]);
    $noMain = new InheritedPageAssemblyTestLevels(['site:s1' => ['layout' => 'own:no-main']], $layouts);
    assert($codes((new InheritedPageAssembly($noMain))->assemble($place, 'ru', $page)) === [null, ['layout_without_main']]);
    // The assembled document is checked as any document is: an area holding an unknown node type is not drawn.
    $bad = new InheritedPageAssemblyTestLevels(['site:s1' => ['layout' => 'preset:page', 'areas' => ['ru' => ['header' => [['id' => 'z-1', 'type' => 'no.such-type']]]]]], $layouts);
    [$document, $found] = $codes((new InheritedPageAssembly($bad))->assemble($place, 'ru', $page));
    assert($document === null && $found !== [], json_encode($found));

    // The theme's preset: what the layout itself holds in a region stands where no level sets the area (state `preset`);
    // a level's own version replaces it, an empty one clears it.
    $themed = inheritedPageAssemblyLayout('themed', ['header' => 'banner', 'main' => 'main', 'footer' => 'contentinfo']);
    $themed['root']['slots']['regions'][0]['slots']['default'] = inheritedPageAssemblyText('preset-h', 'Шапка темы');
    $themed['root']['slots']['regions'][2]['slots']['default'] = inheritedPageAssemblyText('preset-f', 'Подвал темы');
    $withPreset = new InheritedPageAssemblyTestLevels([
        'site:s1' => ['layout' => 'preset:themed'],
        'section:/about/' => ['areas' => ['ru' => ['header' => inheritedPageAssemblyText('own-h', 'Своя шапка')]]],
        'page:/about/team/' => ['areas' => ['ru' => ['footer' => []]]],
    ], ['preset:themed' => $themed]);
    $presetAnswer = (new InheritedPageAssembly($withPreset))->assemble($place, 'ru', $page);
    assert($presetAnswer['problems'] === [], json_encode($presetAnswer['problems']));
    assert(inheritedPageAssemblyTexts($presetAnswer['document']) === ['header' => ['Своя шапка'], 'main' => ['Команда'], 'footer' => []]);
    $untouched = new InheritedPageAssemblyTestLevels(['site:s1' => ['layout' => 'preset:themed']], ['preset:themed' => $themed]);
    $presetOnly = (new InheritedPageAssembly($untouched))->assemble($place, 'ru', $page);
    assert(inheritedPageAssemblyTexts($presetOnly['document']) === ['header' => ['Шапка темы'], 'main' => ['Команда'], 'footer' => ['Подвал темы']]);
    assert($presetOnly['areas']['header'] === ['origin' => null, 'origin_ref' => null, 'state' => 'preset', 'locked' => false]);

    inheritedPageAssemblyFrameworkCases($layouts['preset:both']);
}

/**
 * The Framework's own document-port cases (levels: load marks every area, resolve inherits, replaces and clears) read
 * the same through this assembly: each level's document gives its areas, the expected marks and texts must match.
 */
function inheritedPageAssemblyFrameworkCases(array $layout): void
{
    $root = getenv('SIMAI_UI_ROOT');
    $ports = is_string($root) && $root !== '' ? $root.'/distr/core/contracts/ports/simai.document-port' : '';
    $versions = $ports !== '' && is_dir($ports) ? array_values(array_filter(scandir($ports) ?: [], static fn (string $name): bool => preg_match('/^\d+\.\d+\.\d+$/', $name) === 1)) : [];
    if ($versions === []) {
        echo "InheritedPageAssemblyTest: no Framework delivery (SIMAI_UI_ROOT), its cases skipped.\n";

        return;
    }
    usort($versions, 'version_compare');
    $cases = $ports.'/'.end($versions).'/kit/cases/';
    $areasOf = static function (array $document): array {
        $areas = [];
        // The case writes a text leaf as {text}; the stored Document of this Framework names it {type: text, value}.
        $leaves = static function (mixed $node) use (&$leaves): mixed {
            if (! is_array($node)) {
                return $node;
            }
            if (array_keys($node) === ['text'] && is_string($node['text'])) {
                return ['type' => 'text', 'value' => $node['text']];
            }

            return array_map($leaves, $node);
        };
        // Port 1.0.3 keeps the regions at the root, as a ui-layout document must; 1.0.0–1.0.2 under a layout.page.
        $shell = ($document['root']['type'] ?? null) === 'layout.regions' ? $document['root'] : ($document['root']['slots']['default'][0] ?? []);
        foreach ($shell['slots']['regions'] ?? [] as $region) {
            $areas[$region['props']['name']] = $leaves($region['slots']['default']);
        }

        return $areas;
    };
    $checked = 0;
    foreach (['load-marks-every-area-with-its-origin', 'resolve-follows-the-recipe-inherit-replace-clear'] as $name) {
        $case = json_decode((string) file_get_contents($cases.$name.'.json'), true, 512, JSON_THROW_ON_ERROR);
        $given = $case['given'];
        $target = $given['target'];
        $place = [];
        foreach (array_reverse($target['parents']) as $parent) {
            $place[] = ['level' => $parent['level'], 'ref' => $parent['ref']];
        }
        $place[] = ['level' => $target['level'], 'ref' => $target['ref']];
        $values = $case['when']['intent'] === 'document.resolve' ? $case['when']['payload']['values'] : $given['values'];
        $levels = ['site:s1' => ['layout' => 'preset:both']];
        foreach ($given['parents'] as $ref => $parent) {
            $levels[$ref] = [...($levels[$ref] ?? []), 'locked' => $parent['locked'], 'areas' => array_map($areasOf, $parent['values'])];
        }
        $own = array_map(static function (array $document) use ($areasOf): array {
            $areas = $areasOf($document);
            unset($areas['main']);

            return $areas;
        }, $values);
        $levels[$target['ref']] = ['areas' => $own];
        $store = new InheritedPageAssemblyTestLevels($levels, ['preset:both' => $layout]);
        $answers = [];
        foreach ($given['languages'] as $language) {
            $page = $values[$language];
            $page['root']['slots']['default'] = $areasOf($values[$language])['main'];
            $answers[$language] = (new InheritedPageAssembly($store))->assemble($place, $language, $page);
            assert($answers[$language]['problems'] === [], $name.': '.json_encode($answers[$language]['problems']));
        }
        foreach ($case['then']['expect'] as $expect) {
            if (isset($expect['area'])) {
                $answer = $answers[$expect['language']];
                assert(array_intersect_key($answer['areas'][$expect['area']], $expect['mark']) == $expect['mark'], $name.' '.$expect['area'].': '.json_encode($answer['areas'][$expect['area']]));
                assert(inheritedPageAssemblyTexts($answer['document'])[$expect['area']] === $expect['texts'], $name.' '.$expect['area'].' texts');
                $checked++;
            } elseif (preg_match('/^data\.areas\.([a-z][a-z0-9-]*)$/', $expect['path'] ?? '', $match) === 1) {
                assert($answers[$given['languages'][0]]['areas'][$match[1]] == $expect['equals'], $name.' '.$expect['path']);
                $checked++;
            }
        }
    }
    echo "InheritedPageAssemblyTest: the Framework's document-port level cases agree ({$checked} expectations, port ".end($versions).").\n";
}

runInheritedPageAssemblyTest();

echo "InheritedPageAssemblyTest passed.\n";
