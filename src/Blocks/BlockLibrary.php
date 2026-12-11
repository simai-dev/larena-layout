<?php

declare(strict_types=1);

namespace Larena\Layout\Blocks;

/**
 * What the admin's «Библиотека → Блоки» shows (page assembly §6.5, item 2; admin-navigation «Кусок 6»): every block a
 * page may hold — the pinned Framework's built-in types and the program blocks packages declare — and the declarations
 * the registry left out. Read only: nothing here changes the registry, and nothing of a block's data is read.
 *
 * A row: the type, its name as the block editor shows it, its catalogue group (the Framework's fixed groups, a
 * package's own namespace, or none for a type the catalogue does not offer: an item, a region, a service node), the
 * package that declares it (empty for a built-in type), the form of data it takes (none, one record, a list or a tree,
 * read from its data bindings and the Framework's data shapes), its view (the sf-* tag a program block is drawn as;
 * empty for a built-in type, which the Framework draws itself) and its server class, if it has one.
 *
 * A problem: what problems() of the registry tells (`package:code` or `package:type:code[:detail]`), taken apart.
 */
final readonly class BlockLibrary
{
    /** The forms of data, from the least to the most: a block with several bindings is shown by its largest. */
    public const array FORMS = ['none', 'record', 'list', 'tree'];

    private const string CONTRACTS = __DIR__.'/../../resources/structured-content';

    /** @param string|null $contracts the delivery's contract files the built-in types were read from */
    public function __construct(private BlockRegistry $blocks, private ?string $contracts = null)
    {
    }

    /**
     * Every block, built-in types first in the order the Framework gives them, then the packages' blocks by type.
     *
     * @return list<array{type: string, name: string, group: string, group_name: string, package: string, form: string, shapes: list<string>, element: string, server: string}>
     */
    public function rows(string $locale = 'en'): array
    {
        $types = $this->blocks->types();
        $shapes = $types->dataShapes();
        $builtIn = $this->catalogue();
        $words = $this->words();
        $rows = [];
        foreach ($types->types() as $type) {
            $manifest = $types->manifest($type) ?? [];
            $owner = $this->blocks->owner($type);
            $group = $manifest['catalogue']['group'] ?? ($owner === null ? ($builtIn[$type] ?? null) : null);
            $group = is_string($group) ? $group : '';
            $named = [];
            foreach (is_array($manifest['data_bindings'] ?? null) ? $manifest['data_bindings'] : [] as $binding) {
                foreach (is_array($binding['shapes'] ?? null) ? $binding['shapes'] : [] as $shape) {
                    if (is_string($shape)) {
                        $named[$shape] = true;
                    }
                }
            }
            $form = 'none';
            foreach (array_keys($named) as $shape) {
                $one = self::form($shapes[$shape] ?? null);
                if (array_search($one, self::FORMS, true) > array_search($form, self::FORMS, true)) {
                    $form = $one;
                }
            }
            $renderer = is_array($manifest['renderer'] ?? null) ? $manifest['renderer'] : [];
            $rows[] = [
                'type' => $type,
                'name' => $types->label($type, $locale),
                'group' => $group,
                'group_name' => self::groupName($group, $locale, $words),
                'package' => $owner['package'] ?? '',
                'form' => $form,
                'shapes' => array_keys($named),
                'element' => ($renderer['kind'] ?? null) === 'custom-element' && is_string($renderer['name'] ?? null) ? $renderer['name'] : '',
                'server' => $owner['server'] ?? '',
            ];
        }

        return $rows;
    }

    /**
     * The declarations left out, in the registry's order.
     *
     * @return list<array{package: string, type: string, code: string, detail: string, problem: string}>
     */
    public function problems(): array
    {
        $found = [];
        foreach ($this->blocks->problems() as $problem) {
            $parts = explode(':', $problem, 3);
            $type = '';
            $rest = $parts[1] ?? '';
            if (isset($parts[2]) && preg_match(BlockRegistry::TYPE_PATTERN, $parts[1]) === 1) {
                $type = $parts[1];
                $rest = $parts[2];
            } elseif (isset($parts[2])) {
                $rest .= ':'.$parts[2];
            }
            [$code, $detail] = array_pad(explode(':', $rest, 2), 2, '');
            $found[] = ['package' => $parts[0], 'type' => $type, 'code' => $code, 'detail' => $detail, 'problem' => $problem];
        }

        return $found;
    }

    /**
     * The form of a data shape (composition-blocks data.shapes): a list whose items hold children is a tree, a list is
     * a list, anything else one record.
     */
    public static function form(mixed $shape): string
    {
        if (! is_array($shape)) {
            return 'none';
        }
        $list = $shape['list'] ?? null;
        if (! is_string($list)) {
            return 'record';
        }
        $item = $shape['schema']['properties'][$list]['items']['properties'] ?? null;

        return is_array($item) && isset($item['children']) ? 'tree' : 'list';
    }

    /**
     * A group's name: the Framework's word for its fixed groups, the namespace itself for a package's own.
     *
     * @param array<string, array<string, string>> $words
     */
    private static function groupName(string $group, string $locale, array $words): string
    {
        if ($group === '') {
            return '';
        }
        $key = 'sf.composition.catalogue.group.'.str_replace('-', '_', $group);
        $language = strtolower(explode('-', str_replace('_', '-', $locale))[0]);
        foreach ([$language, 'en'] as $one) {
            $word = $words[$one][$key] ?? null;
            if (is_string($word) && trim($word) !== '') {
                return $word;
            }
        }

        return $group;
    }

    /** @return array<string, string|null> a built-in type's catalogue group (composition-blocks catalogue.builtin) */
    private function catalogue(): array
    {
        $data = $this->read('composition-blocks.v1.json', 'simai.composition.blocks');
        $builtIn = $data['catalogue']['builtin'] ?? null;

        return is_array($builtIn) ? array_filter($builtIn, static fn (mixed $group): bool => $group === null || is_string($group)) : [];
    }

    /** @return array<string, array<string, string>> the block editor's words by language */
    private function words(): array
    {
        $words = $this->read('composition-editor-words.v1.json', 'simai.composition.editor-words')['words'] ?? null;

        return is_array($words) ? $words : [];
    }

    /** @return array<string, mixed> a contract file of the delivery, or nothing where it cannot be read */
    private function read(string $name, string $schema): array
    {
        $data = json_decode((string) @file_get_contents(rtrim($this->contracts ?? self::CONTRACTS, '/').'/'.$name), true);

        return is_array($data) && ($data['schema'] ?? null) === $schema ? $data : [];
    }
}
