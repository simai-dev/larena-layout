<?php

declare(strict_types=1);

namespace Larena\Layout\StructuredContent;

use stdClass;

/**
 * The HTML of a stored Composition Document, for a host that shows it to a visitor (a site page's published
 * document): the Document as a store keeps it (a PHP array out of its JSON) goes through the Renderer, the server
 * twin of the Framework's own renderer, and comes back as the Renderer's answer.
 *
 * The answer is drawn or it is not: of() gives the Renderer's HTML only when nothing kept a block from being drawn,
 * else no HTML and the diagnostics. One finding does not refuse the page, as it does not in the Framework: a media
 * reference the host gave no address for (media_unresolved). The block then keeps its place with no picture and no
 * link, nothing of the file is told, and the finding stays in the answer for the host's log. A Document the Renderer
 * cannot draw whole is never drawn in part, and nothing of the
 * Document reaches the page any other way: every text is escaped and every address held to the Document's URL rule
 * by the Renderer, a content.html node is cleaned to the html@1 subset there, and no key of the Document is printed
 * as markup, a class or an attribute of its own.
 *
 * A stored Document is a PHP array, where an empty JSON object and an empty JSON list are the same empty array; the
 * Renderer reads a Document as JavaScript does. objects() gives each place the Composition Document schema declares
 * an object (the Document, a node, its data, props, slots, presentation and extensions, a binding, an inline run) an
 * object, and each list a list.
 */
final class DocumentHtml
{
    /** The keys of a node whose value is a JSON object however empty. */
    private const NODE_OBJECTS = ['data', 'props', 'presentation', 'extensions'];

    public function __construct(private readonly Renderer $renderer = new Renderer(), private readonly ?TypeRegistry $registry = null)
    {
    }

    /** The findings a page is drawn with all the same. */
    private const DRAWN_WITH = ['media_unresolved'];

    /**
     * @param array<array-key, mixed> $document a stored Composition Document
     * @param bool $embedded the host's page holds the main landmark: the Document's page is a plain element
     * @param MediaAddresses|null $media the host's addresses for the Document's media references
     * @param (\Closure(array<string, mixed>, array<string, mixed>, string): array<string, mixed>)|null $data
     *        the host's reader of the blocks' bound data (Renderer::render(), Sources\SourcePort::drawing())
     * @return RenderedContent the HTML and the assets its types name when the Document was drawn whole; else no
     *                         HTML, no asset and the diagnostics
     */
    public function of(array $document, bool $embedded = false, ?MediaAddresses $media = null, ?\Closure $data = null): RenderedContent
    {
        $rendered = $this->renderer->render(self::objects($document), embedded: $embedded, media: $media, data: $data);

        return self::refusals($rendered->diagnostics) === [] ? $rendered : new RenderedContent('', [], $rendered->diagnostics, $rendered->notices);
    }

    /**
     * What keeps a Document from being shown on a page, for a host that decides before the page is put out (a
     * publication): one entry for each block that refuses the page, with the block's id, its type and its name as
     * the block editor shows it in the language asked. Empty when of() would draw the Document. A finding that is
     * about no block (the Document itself is not one) has an empty node, type and block.
     *
     * @param array<array-key, mixed> $document a stored Composition Document
     * @return list<array{code: string, path: string, node: string, type: string, block: string}>
     */
    public function notShown(array $document, string $locale = 'en'): array
    {
        $registry = $this->registry ?? TypeRegistry::builtIn();
        $found = [];
        foreach (self::refusals($this->of($document, true)->diagnostics) as $entry) {
            $node = self::nodeAt($document, $entry['path']);
            $id = is_string($node['id'] ?? null) ? $node['id'] : '';
            $type = is_string($node['type'] ?? null) ? $node['type'] : '';
            $found[$entry['code'].' '.$id.' '.($id === '' ? $entry['path'] : '')] = ['code' => $entry['code'], 'path' => $entry['path'], 'node' => $id,
                'type' => $type, 'block' => $type === '' ? '' : $registry->label($type, $locale)];
        }

        return array_values($found);
    }

    /**
     * The node a diagnostic's path is about: the Renderer names a node by its id (node:<id>), the Validator by its
     * place ($.root.slots.<slot>[<index>]...); the deepest node on the path, or null.
     *
     * @param array<array-key, mixed> $document
     * @return array<array-key, mixed>|null
     */
    private static function nodeAt(array $document, string $path): ?array
    {
        $root = is_array($document['root'] ?? null) ? $document['root'] : null;
        if ($root === null) {
            return null;
        }
        if (preg_match('/^node:([^.\\[\\s]+)/', $path, $match) === 1) {
            return self::nodeById($root, $match[1], 0);
        }
        if (! str_starts_with($path, '$.root')) {
            return null;
        }
        $node = $root;
        preg_match_all('/\\.slots\\.([A-Za-z0-9_-]+)\\[(\\d+)\\]/', $path, $steps, PREG_SET_ORDER);
        $at = '$.root';
        foreach ($steps as $step) {
            // Only the steps that follow one another from the root name nodes; a slots key inside data does not.
            if (! str_starts_with($path, $at.$step[0])) {
                break;
            }
            $child = $node['slots'][$step[1]][(int) $step[2]] ?? null;
            if (! is_array($child)) {
                break;
            }
            $node = $child;
            $at .= $step[0];
        }

        return $node;
    }

    /**
     * @param array<array-key, mixed> $node
     * @return array<array-key, mixed>|null
     */
    private static function nodeById(array $node, string $id, int $depth): ?array
    {
        if (($node['id'] ?? null) === $id) {
            return $node;
        }
        if ($depth > 64) {
            return null;
        }
        foreach (is_array($node['slots'] ?? null) ? $node['slots'] : [] as $children) {
            foreach (is_array($children) ? $children : [] as $child) {
                $found = is_array($child) ? self::nodeById($child, $id, $depth + 1) : null;
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * The diagnostics that refuse a page: all but the ones it is drawn with.
     *
     * @param list<array{code: string, path: string, message: string}> $diagnostics
     * @return list<array{code: string, path: string, message: string}>
     */
    public static function refusals(array $diagnostics): array
    {
        return array_values(array_filter($diagnostics, static fn (array $entry): bool => ! in_array($entry['code'], self::DRAWN_WITH, true)));
    }

    /**
     * A stored Document as JavaScript reads it.
     *
     * @param array<array-key, mixed> $document
     */
    public static function objects(array $document): stdClass
    {
        $object = new stdClass();
        foreach ($document as $key => $value) {
            $key = (string) $key;
            $object->{$key} = match (true) {
                $key === 'root' && is_array($value) => self::node($value),
                $key === 'extensions' && is_array($value) => self::value($value, true),
                default => self::value($value, false),
            };
        }

        return $object;
    }

    /** @param array<array-key, mixed> $node */
    private static function node(array $node): mixed
    {
        if ($node !== [] && array_is_list($node)) {
            // Not a node: left as it is for the Validator to name.
            return self::value($node, false);
        }
        $object = new stdClass();
        foreach ($node as $key => $value) {
            $key = (string) $key;
            if ($key === 'slots' && is_array($value) && ($value === [] || ! array_is_list($value))) {
                $slots = new stdClass();
                foreach ($value as $name => $children) {
                    $slots->{(string) $name} = is_array($children) && array_is_list($children)
                        ? array_map(static fn (mixed $child): mixed => is_array($child) ? self::node($child) : $child, $children)
                        : self::value($children, false);
                }
                $object->slots = $slots;
            } elseif (in_array($key, self::NODE_OBJECTS, true) && is_array($value)) {
                $object->{$key} = self::value($value, true);
            } else {
                $object->{$key} = self::value($value, false);
            }
        }

        return $object;
    }

    /**
     * A value under a node's data or props, a binding, an inline run: an array with string keys is an object, a list a
     * list; an empty array is an object only where the schema declares one ($object).
     */
    private static function value(mixed $value, bool $object): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if ($value === []) {
            return $object ? new stdClass() : [];
        }
        if (array_is_list($value)) {
            return array_map(static fn (mixed $entry): mixed => self::value($entry, false), $value);
        }
        $made = new stdClass();
        foreach ($value as $key => $entry) {
            $made->{(string) $key} = self::value($entry, false);
        }

        return $made;
    }
}
