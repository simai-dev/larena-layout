<?php

declare(strict_types=1);

namespace Larena\Layout\StructuredContent;

use Closure;
use Larena\Layout\Blocks\BlockRegistry;
use Larena\Layout\Blocks\ServerBlock;
use stdClass;
use Throwable;

/**
 * Draws a SIMAI Framework Composition Document (structured content, and a page of the block editor: layout.* with
 * content.* nodes) to HTML on a server, as the Framework's `SF.Composition.render` draws it in a browser: the same
 * validation first, the same markup for every built-in type, the same assets and diagnostics. The Framework's
 * conformance kit (tests/Fixtures/structured-content-conformance) is the contract for structured content: a page
 * drawn here and a page drawn there are the same page. The layout types have no kit yet; they are drawn as the
 * pinned delivery's renderer draws them, and tests/Unit/EditorPageRendererTest.php holds the Framework's own test
 * vectors for them.
 *
 * Layout parameters (width, columns, gap, padding, background, alignment, visibility) become the Framework's
 * utility classes on the block's element and its parts (UtilityClasses); no style attribute is ever written.
 *
 * Embedded ($embedded): the Document is drawn inside a host page that holds its own main landmark. layout.page and
 * a main layout.region are then plain elements marked data-sf-composition-landmark="main", so the page keeps one
 * main. Nothing here ever writes html, head or body.
 *
 * Media references ($media): a picture's source or a file's address stored as media:<id> is drawn from the address
 * the host gives. Without a host, or when it gives none, the block draws its placeholder (the picture's place, the
 * file's name with no link) and media_unresolved is reported; the page is drawn all the same. An address the host
 * gives is held to the Document's URL rule; one that fails it draws nothing and is reported.
 *
 * Built-in renderers and custom elements only. Not drawn here, each reporting renderer_unavailable at node:<id> and drawing nothing: a
 * registered type (content.diagram, content.math: a host's), the smart element and form types (element.*, form.*:
 * they print smart elements held to the elements' own manifests), and a ui-layout `layout.scope` (its routing is
 * the Framework's). Their assets are still named. A block's own modifiers (classes an author adds) are never
 * printed: the Framework checks each against its utility rules, which a server does not have.
 *
 * A custom element type (renderer kind custom-element: a package's program block, Blocks\BlockRegistry) is drawn as
 * the Framework draws one: its element, the node's props as attributes, its slots inside. Where the block's package
 * gives a server class (Contracts\BlockServerRenderer), that class draws it instead; its answer must be one element
 * of the declared tag (else block_render_invalid), a failure refuses the page (block_render_failed), and null is
 * renderer_unavailable; each is also logged with the block, its package and the class (BlockRegistry::report()).
 */
final class Renderer
{
    private const ALERT_ICONS = ['neutral' => 'info', 'info' => 'info', 'success' => 'check_circle', 'warning' => 'warning', 'error' => 'error'];

    private const GRID_COLUMNS = [
        1 => 'grid-col-1',
        2 => 'grid-col-1 md:grid-col-2',
        3 => 'grid-col-1 md:grid-col-2 lg:grid-col-3',
        4 => 'grid-col-1 md:grid-col-2 lg:grid-col-4',
    ];

    // The icon of a file's kind, by its media type: sf-file-download's own glyph when the type says nothing.
    private const FILE_ICONS = [
        ['~^application/pdf$~D', 'picture_as_pdf'],
        ['~^image/~', 'image'],
        ['~^video/~', 'movie'],
        ['~^audio/~', 'audio_file'],
        ['~^application/(?:zip|x-zip-compressed|x-7z-compressed|x-rar-compressed|vnd\.rar|x-tar|gzip|x-gzip)$~D', 'folder_zip'],
        ['~^(?:text/csv|application/vnd\.ms-excel|application/vnd\.openxmlformats-officedocument\.spreadsheetml\.[a-z.]+|application/vnd\.oasis\.opendocument\.spreadsheet)$~D', 'table_chart'],
        ['~^(?:application/vnd\.ms-powerpoint|application/vnd\.openxmlformats-officedocument\.presentationml\.[a-z.]+|application/vnd\.oasis\.opendocument\.presentation)$~D', 'slideshow'],
        ['~^(?:text/|application/msword$|application/vnd\.openxmlformats-officedocument\.wordprocessingml\.[a-z.]+$|application/vnd\.oasis\.opendocument\.text$|application/rtf$)~D', 'description'],
    ];

    private readonly TypeRegistry $registry;

    /** @var list<array{code: string, path: string, message: string}> */
    private array $diagnostics = [];

    // The data key a media reference may stand in, by type.
    private const MEDIA_FIELDS = ['content.figure' => 'src', 'content.media' => 'src', 'content.file' => 'href'];

    // The space between the blocks of a column of content (gap-y-3), unless the Document sets a gap or columns.
    private const BLOCK_RHYTHM = 3;

    /** @var list<array{code: string, path: string, message: string}> */
    private array $notices = [];

    /** @var array<string, true> the ids of preserved blocks whose hash does not match their raw text */
    private array $mismatched = [];

    private string $outlet = '';

    private string $locale = 'en';

    private bool $embedded = false;

    private ?MediaAddresses $media = null;

    /** @var (Closure(array<string, mixed>, array<string, mixed>, string): array<string, mixed>)|null */
    private ?Closure $data = null;

    public function __construct(?TypeRegistry $registry = null, private readonly ?BlockRegistry $blocks = null)
    {
        $this->registry = $registry ?? $blocks?->types() ?? TypeRegistry::builtIn();
    }

    /**
     * Draws a Document. `$content` is the page Document a layout's content.outlet draws in its place; leave it out
     * when there is none. `$embedded`: the host's page holds the main landmark. `$media`: the host's addresses for
     * media references. `$data`: the host's reader of a block's bound data (Sources\SourcePort::drawing()) — given a
     * binding `{owner, ref, target, revision?}`, its settings (the node's `simai.composition:data` entry for the
     * target) and the shape, it answers `{state, data}`; a program block drawn by its server class gets each bound
     * target's data and state (ServerBlock). A reader that throws is the target's `error`; the page is drawn all the
     * same. Without one no data is read.
     *
     * @param (Closure(array<string, mixed>, array<string, mixed>, string): array<string, mixed>)|null $data
     */
    public function render(mixed $document, mixed $content = new NoContent(), bool $embedded = false, ?MediaAddresses $media = null, ?Closure $data = null): RenderedContent
    {
        $validation = Validator::validate($document, $this->registry);
        if ($validation !== []) {
            return new RenderedContent('', [], $validation);
        }
        /** @var stdClass $document */
        $renderer = new self($this->registry, $this->blocks);
        $renderer->embedded = $embedded;
        $renderer->media = $media;
        $renderer->data = $data;
        $renderer->locale = is_string(Js::get($document, 'locale')) ? Js::get($document, 'locale') : 'en';
        $renderer->foreignHashes(Js::get($document, 'root'), '$.root');
        $outletAssets = [];
        if (! $content instanceof NoContent) {
            if (Js::get($content, 'profile') !== 'structured-content') {
                $renderer->diagnostics[] = ['code' => 'outlet_content_invalid', 'path' => '$.content', 'message' => 'The page content must be a structured-content Document'];
            } else {
                $page = (new self($this->registry, $this->blocks))->render($content, embedded: $embedded, media: $media, data: $data);
                $renderer->outlet = $page->html;
                $outletAssets = $page->assets;
                foreach ($page->diagnostics as $entry) {
                    $path = str_starts_with($entry['path'], '$') ? substr($entry['path'], 1) : ':'.$entry['path'];
                    $renderer->diagnostics[] = [...$entry, 'path' => '$.content'.$path];
                }
                array_push($renderer->notices, ...$page->notices);
            }
        }
        $html = $renderer->node(Js::get($document, 'root'), false);
        $assets = array_values(array_unique([...$this->assets(Js::get($document, 'root')), ...$outletAssets]));
        sort($assets, SORT_STRING);

        return new RenderedContent($html, $assets, $renderer->diagnostics, $renderer->notices);
    }

    /**
     * A preserved block (content.foreign) whose hash does not match its raw text is kept and not drawn: what drawing
     * found, so a diagnostic of the render.
     */
    private function foreignHashes(mixed $node, string $path): void
    {
        if (! Js::isObject($node)) {
            return;
        }
        $data = Js::get($node, 'data');
        $raw = Js::get($data, 'raw');
        if (Js::get($node, 'type') === 'content.foreign' && is_string($raw) && Js::has($data, 'hash') && Js::get($data, 'hash') !== 'sha256:'.hash('sha256', $raw)) {
            $this->diagnostics[] = ['code' => 'foreign_hash_mismatch', 'path' => $path.'.data.hash', 'message' => 'The hash does not match raw; the block is kept and not drawn'];
            $this->mismatched[Js::string(Js::get($node, 'id'))] = true;
        }
        foreach (Js::entries(Js::get($node, 'slots')) as $name => $children) {
            foreach (is_array($children) ? $children : [] as $index => $child) {
                $this->foreignHashes($child, $path.'.slots.'.$name.'['.$index.']');
            }
        }
    }

    /** @return list<string> every asset the Document's types name */
    private function assets(mixed $node): array
    {
        $manifest = $this->registry->manifest(Js::get($node, 'type'));
        $assets = is_array($manifest['assets'] ?? null) ? $manifest['assets'] : [];
        foreach (Js::entries(Js::get($node, 'slots')) as $children) {
            foreach (is_array($children) ? $children : [] as $child) {
                array_push($assets, ...$this->assets($child));
            }
        }

        return $assets;
    }

    /**
     * `$inside`: an ancestor already stands in a centred container (its frame part prints `container`). A frame
     * inside one takes container-flush, so a container in a section has no second gutter; a breakout leaves the
     * container and its own frame keeps the gutter.
     */
    private function node(stdClass $node, bool $inside): string
    {
        $type = Js::get($node, 'type');
        $id = Js::get($node, 'id');
        $at = 'node:'.Js::string($id);
        $unresolved = false;
        $field = is_string($type) ? (self::MEDIA_FIELDS[$type] ?? null) : null;
        if ($field !== null && Validator::isMediaReference(Js::get(Js::get($node, 'data'), $field))) {
            $address = $this->mediaAddress(Js::get(Js::get($node, 'data'), $field), $field, $at.'.data.'.$field, $field === 'src');
            if ($address === false) {
                return '';
            }
            if ($address === null) {
                $unresolved = true;
            } else {
                $node = clone $node;
                $node->data = clone $node->data;
                $node->data->{$field} = $address;
            }
        }
        if ($type === 'content.signatures' && is_array(Js::get(Js::get($node, 'data'), 'parties'))) {
            $node = $this->signaturePictures($node, $at);
        }
        $manifest = (array) $this->registry->manifest($type);
        if ($type === 'content.foreign') {
            if (isset($this->mismatched[Js::string($id)])) {
                return '';
            }
            // A preserved block is kept, never dropped: a public page draws nothing and says so, once per block.
            $this->notices[] = ['code' => 'preserved_not_shown', 'path' => $at, 'message' => 'A preserved '.Js::string(Js::get(Js::get($node, 'data'), 'source')).' block is kept in the Document and not drawn on the page'];
        }
        $byPart = UtilityClasses::byPart($node, $manifest);
        $ownFrame = in_array('container', $byPart['frame'] ?? [], true);
        $outer = $inside && ! in_array('container-breakout', $byPart[''] ?? [], true);
        if ($outer && $ownFrame) {
            $byPart['frame'][] = 'container-flush';
        }
        $slots = [];
        $lists = [];
        foreach (Js::entries(Js::get($node, 'slots')) as $name => $children) {
            $rendered = [];
            foreach (is_array($children) ? $children : [] as $child) {
                $rendered[] = $this->node($child, $outer || $ownFrame);
            }
            $slots[(string) $name] = implode('', $rendered);
            $lists[(string) $name] = $rendered;
        }
        array_push($this->notices, ...UtilityClasses::ownModifierNotices($node));
        $utilities = array_values(array_unique([...($byPart[''] ?? []), ...UtilityClasses::ofModifiers($node, $manifest)]));
        $name = $manifest['renderer']['name'] ?? null;
        $html = match (true) {
            $unresolved => $this->unresolvedMedia($node, $slots['default'] ?? ''),
            ($manifest['renderer']['kind'] ?? null) === 'custom-element' && is_string($name) => $this->customElement($node, $name, $slots),
            is_string($name) => $this->builtIn($name, $node, $manifest, $slots, $lists),
            default => null,
        };
        if ($html === false) {
            return '';
        }
        if ($html === null) {
            $this->diagnostics[] = ['code' => 'renderer_unavailable', 'path' => $at, 'message' => 'Renderer '.Js::string($name).' is unavailable'];

            return '';
        }
        // Layout parameters and the type's modifiers become utilities on the block's element; a parameter that
        // reaches an inner element goes to the part the renderer marked, and is reported when there is none.
        $drawn = UtilityClasses::onElement($html, $id, $utilities);
        foreach ($byPart as $part => $classes) {
            if ((string) $part === '' || $classes === []) {
                continue;
            }
            $placed = UtilityClasses::onPart($drawn, $id, (string) $part, $classes);
            if ($placed['found']) {
                $drawn = $placed['html'];
            } else {
                $this->notices[] = ['code' => 'utility_part_missing', 'path' => $at, 'message' => Js::string($type).' draws no '.$part.' part; '.implode(' ', $classes).' is left out'];
            }
        }

        return $drawn;
    }

    /**
     * A custom element type: the package's server class draws it, else it is drawn as the Framework's renderer draws
     * a custom element (SF.Composition.render: `<tag key="value">slots</tag>`, every value escaped). False: the block
     * was refused and said so; null: nothing draws it.
     *
     * @param array<string, string> $slots
     */
    private function customElement(stdClass $node, string $element, array $slots): string|false|null
    {
        $type = Js::string(Js::get($node, 'type'));
        $at = 'node:'.Js::string(Js::get($node, 'id'));
        $blocks = $this->blocks;
        if ($blocks !== null && ($blocks->owner($type)['server'] ?? null) !== null) {
            $server = $blocks->server($type);
            if ($server === null) {
                $blocks->report($type, 'server_unavailable');

                return null;
            }
            $arrays = static fn (mixed $value): array => is_array($decoded = json_decode((string) json_encode($value ?? new stdClass()), true)) ? $decoded : [];
            [$bound, $states] = $this->boundData($node, $arrays);
            try {
                $html = $server->render(new ServerBlock($type, Js::string(Js::get($node, 'id')), $element, $arrays(Js::get($node, 'data')),
                    $arrays(Js::get($node, 'props')), $slots, $this->locale, $this->embedded, $bound, $states));
            } catch (Throwable $failure) {
                $blocks->report($type, 'failed', $failure);
                $this->diagnostics[] = ['code' => 'block_render_failed', 'path' => $at, 'message' => 'The server drawing of '.$type.' failed'];

                return false;
            }
            if ($html === null) {
                $blocks->report($type, 'empty');

                return null;
            }
            if (preg_match('~\A<'.preg_quote($element, '~').'(?=[\s>])~', $html) !== 1 || ! str_ends_with($html, '</'.$element.'>')) {
                $blocks->report($type, 'wrong_element');
                $this->diagnostics[] = ['code' => 'block_render_invalid', 'path' => $at, 'message' => $type.' must be drawn as one '.$element.' element'];

                return false;
            }

            return $html;
        }
        $attributes = '';
        foreach (Js::entries(Js::get($node, 'props')) as $key => $value) {
            $attributes .= ' '.Js::escapeHtml((string) $key).'="'.Js::escapeHtml($value).'"';
        }

        return '<'.$element.$attributes.'>'.implode('', $slots).'</'.$element.'>';
    }

    /**
     * The data of a program block's bindings, read through the host's reader: each binding of the node to one of the
     * targets its manifest declares (a runtime binding, owner `section`, is the browser's and is skipped), with its
     * settings and its shape (the settings' own, else the first the target takes). The reader's answer is kept as it
     * is when it is `ready` or `empty`; anything else, a throw included, is the target's `error` with no data.
     *
     * @param Closure(mixed): array<string, mixed> $arrays
     * @return array{0: array<string, mixed>, 1: array<string, 'ready'|'empty'|'error'>}
     */
    private function boundData(stdClass $node, Closure $arrays): array
    {
        $declared = $this->registry->manifest(Js::get($node, 'type'))['data_bindings'] ?? null;
        $bindings = Js::get($node, 'bindings');
        if ($this->data === null || ! is_array($declared) || $declared === [] || ! is_array($bindings)) {
            return [[], []];
        }
        $extension = $arrays(Js::get($node, 'extensions'))['simai.composition:data'] ?? [];
        $data = [];
        $states = [];
        foreach ($bindings as $binding) {
            $binding = $arrays($binding);
            $target = $binding['target'] ?? null;
            if (! is_string($target) || ($binding['owner'] ?? null) === 'section' || ! is_array($declared[$target]['shapes'] ?? null)
                || array_key_exists($target, $states)) {
                continue;
            }
            $settings = is_array($extension[$target] ?? null) ? $extension[$target] : [];
            $shape = is_string($settings['shape'] ?? null) ? $settings['shape'] : (string) ($declared[$target]['shapes'][0] ?? '');
            try {
                $read = ($this->data)($binding, $settings, $shape);
            } catch (Throwable) {
                $read = ['state' => 'error', 'data' => null];
            }
            $state = in_array($read['state'] ?? null, ['ready', 'empty'], true) ? $read['state'] : 'error';
            $states[$target] = $state;
            $data[$target] = $state === 'error' ? null : ($read['data'] ?? null);
        }

        return [$data, $states];
    }

    /**
     * The address the host gives for a media reference: a string to draw, null when there is none (reported; the
     * block keeps its place), false when the address given fails the Document's URL rule (reported; nothing is
     * drawn).
     */
    private function mediaAddress(string $reference, string $field, string $path, bool $picture): string|false|null
    {
        $address = $this->media?->address($reference, $field);
        if (! is_string($address) || $address === '') {
            $this->diagnostics[] = ['code' => 'media_unresolved', 'path' => $path, 'message' => $this->media !== null
                ? 'The host gave no address for '.$reference
                : 'A media reference is drawn from an address the host gives'];

            return null;
        }
        if (! Validator::validUrl($address)) {
            $this->diagnostics[] = ['code' => 'unsafe_url', 'path' => $path, 'message' => $picture ? 'The resolved image source is not allowed' : 'The resolved file address is not allowed'];

            return false;
        }

        return $address;
    }

    /** The signature and seal pictures follow the media rule of a figure; the block is drawn all the same. */
    private function signaturePictures(stdClass $node, string $at): stdClass
    {
        $parties = [];
        foreach (Js::get(Js::get($node, 'data'), 'parties') as $index => $party) {
            $next = Js::isObject($party) ? clone $party : $party;
            foreach (Validator::SIGNATURE_PICTURES as $key) {
                $picture = Js::get($next, $key);
                $reference = Js::get($picture, 'src');
                if (! Validator::isMediaReference($reference)) {
                    continue;
                }
                $address = $this->mediaAddress($reference, 'parties['.$index.'].'.$key.'.src', $at.'.data.parties['.$index.'].'.$key.'.src', true);
                if ($address === false) {
                    unset($next->{$key});
                    continue;
                }
                $picture = clone $picture;
                if ($address === null) {
                    $picture->unresolved = true;
                } else {
                    $picture->src = $address;
                }
                $next->{$key} = $picture;
            }
            $parties[] = $next;
        }
        $node = clone $node;
        $node->data = clone $node->data;
        $node->data->parties = $parties;

        return $node;
    }

    /**
     * The block drawn for a media reference no address was given for: the figure's empty media box at the block's
     * ratio (16:9 when it has none), so the page keeps the picture's place; a file's row with its name and no link.
     */
    private function unresolvedMedia(stdClass $node, string $default): string
    {
        $type = Js::get($node, 'type');
        $data = Js::get($node, 'data');
        $props = Js::get($node, 'props');
        $reference = ' data-sf-media-unresolved="'.Js::escapeHtml(Js::get($data, self::MEDIA_FIELDS[$type])).'"';
        if ($type === 'content.file') {
            // No address, so no name from one: the label, else the reference itself.
            $name = Validator::truthy(Js::get($data, 'label')) ? Js::get($data, 'label') : Js::get($data, 'href');

            return '<span class="sf-download-file" aria-disabled="true"'.$reference.self::id($node).'><span class="sf-download-file__body sf-download-file-wrap"><span class="sf-download-file__main sf-download-file-container"><i class="sf-download-file__icon sf-icon" aria-hidden="true">'.self::fileIcon(Js::get($data, 'mime')).'</i><span class="sf-download-file__name sf-download-file-file-name">'.Js::escapeHtml($name).'</span></span></span></span>';
        }
        $alt = Js::get($data, 'alt');
        $alt = is_string($alt) && $alt !== '' ? ' role="img" aria-label="'.Js::escapeHtml($alt).'"' : ' aria-hidden="true"';
        $ratio = Js::get($props, 'ratio');
        $ratio = Validator::truthy($ratio) && $ratio !== 'auto' ? $ratio : '16/9';
        if ($type === 'content.media') {
            $figure = '<figure class="sf-figure'.self::ratioClass($ratio).'"'.$reference.'><div class="sf-figure-media"'.$alt.'></div></figure>';
            $text = '<div class="min-w-0">'.$default.'</div>';

            return '<div class="grid grid-col-1 md:grid-col-2 gap-3 items-cross-center"'.self::id($node).'>'.(Js::get($props, 'side') === 'left' ? $figure.$text : $text.$figure).'</div>';
        }
        $caption = is_array(Js::get($data, 'caption')) ? '<figcaption class="sf-figure-caption">'.InlineContent::render(Js::get($data, 'caption')).'</figcaption>' : '';

        return '<figure class="sf-figure'.self::ratioClass($ratio).'"'.$reference.self::id($node).'><div class="sf-figure-media"'.$alt.'></div>'.$caption.'</figure>';
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, string> $slots
     * @param array<string, list<string>> $lists
     */
    private function builtIn(string $name, stdClass $node, array $manifest, array $slots, array $lists): ?string
    {
        $data = Js::get($node, 'data');
        $props = Js::get($node, 'props');
        $id = self::id($node);
        $default = $slots['default'] ?? '';

        return match ($name) {
            // A page is the document's main landmark; drawn embedded it is a plain element that names the landmark it
            // stands for.
            'layout.page' => $this->embedded ? '<div data-sf-composition-landmark="main"'.$id.'>'.$default.'</div>' : '<main'.$id.'>'.$default.'</main>',
            'layout.section' => $this->section($node, $manifest, $default),
            // A grid of one column on the phone unless columns says otherwise; the columns and gap utilities come
            // from the props. No gap given keeps the type's own gap.
            'layout.columns' => '<div class="sf-composition-columns grid'.(Js::has($props, 'gap') ? '' : ' gap-4').'"'.$id.(Js::isInteger(Js::get($props, 'columns')) ? ' data-composition-columns="'.Js::string(Js::get($props, 'columns')).'"' : '').'>'
                .implode('', array_map(static fn (string $child): string => '<div class="sf-composition-column">'.$child.'</div>', $lists['columns'] ?? [])).'</div>',
            'layout.area' => '<div data-sf-composition-area=""'.$id.'>'.$default.'</div>',
            'layout.container' => '<div'.$id.'><div data-sf-composition-part="frame"><div'.self::rhythm(UtilityClasses::effectiveProps($node, $manifest)).' data-sf-composition-part="content">'.$default.'</div></div></div>',
            'layout.grid' => '<div'.$id.'><div class="grid" data-sf-composition-part="content">'
                .implode('', array_map(static fn (string $child): string => '<div class="min-w-0">'.$child.'</div>', $lists['default'] ?? [])).'</div></div>',
            'layout.spacer' => '<div aria-hidden="true"'.$id.'></div>',
            'layout.regions' => '<div class="sf-composition-regions"'.$id.'><div class="sf-composition-regions-grid">'.($slots['regions'] ?? '').'</div></div>',
            'layout.region' => $this->region($node, $default),
            'content.heading' => $this->heading($node),
            'content.paragraph' => '<p'.$id.'>'.InlineContent::render(Js::get($data, 'content')).'</p>',
            'content.document' => '<article'.$id.'>'.(Validator::truthy(Js::get($data, 'title')) ? '<h1>'.Js::escapeHtml(Js::get($data, 'title')).'</h1>' : '').$default.'</article>',
            'content.list' => $this->list($node, $slots['items'] ?? ''),
            'content.list-item' => '<li'.$id.'>'.InlineContent::render(Js::get($data, 'content')).$default.'</li>',
            'content.quote' => '<blockquote'.$id.'>'.$default.'</blockquote>',
            'content.code' => $this->code($node),
            'content.divider' => '<hr class="sf-divider sf-divider-horizontal"'.$id.'>',
            // A page break is for the paged outputs: the screen keeps an empty, hidden mark where it stands.
            'content.page-break' => '<div data-sf-page-break="" aria-hidden="true" hidden'.$id.'></div>',
            'content.signatures' => $this->signatures($node),
            'content.table' => $this->table($node),
            'content.figure' => $this->figure($node),
            'content.alert' => $this->alert($node, $default),
            'content.details' => $this->details($node, $default),
            'content.tabs' => $this->tabs($node, $lists['tabs'] ?? []),
            // A tab is drawn by its tabs: the panel is theirs, the content its own.
            'content.tab' => $default,
            'content.steps' => $this->steps($node, $lists['steps'] ?? []),
            // A step is drawn by its steps: the item is theirs, title and content its own.
            'content.step' => (is_array(Js::get($data, 'title')) ? '<div class="sf-procedure-title">'.InlineContent::render(Js::get($data, 'title')).'</div>' : '').'<div class="sf-procedure-content">'.$default.'</div>',
            'content.grid' => $this->grid($node, $lists['default'] ?? []),
            'content.card' => '<div class="sf-card'.(Js::get($props, 'variant') === 'plain' ? ' sf-card--plain' : '').'"'.$id.'>'.self::cardHeader($node).$default.'</div>',
            'content.media' => $this->media($node, $default),
            'content.file' => $this->file($node),
            // Cleaned at render by the html@1 subset: no script, no style, no attribute but a safe href survives.
            'content.html' => '<div'.$id.'>'.RichTextSubset::clean(Js::get($data, 'markup')).'</div>',
            'content.outlet' => '<div data-sf-outlet=""'.$id.'>'.$this->outlet.'</div>',
            // Nothing on a public page: a preserved block is kept in the Document and reported, not shown.
            'content.foreign' => '',
            default => null,
        };
    }

    private static function id(stdClass $node): string
    {
        return ' data-sf-composition-id="'.Js::escapeHtml(Js::get($node, 'id')).'"';
    }

    // Docara's ratio words and the figure's modifier: 16/9 is sf-figure--ratio-16x9.
    private static function ratioClass(mixed $ratio): string
    {
        return Validator::truthy($ratio) && $ratio !== 'auto' ? ' sf-figure--ratio-'.str_replace('/', 'x', Js::string($ratio)) : '';
    }

    /**
     * A section given a width or columns draws the frame and content parts its parameter sets place classes on. Its
     * width defaults to the page container, so a section draws them unless the Document sets its width full and
     * gives no columns.
     *
     * @param array<string, mixed> $manifest
     */
    private function section(stdClass $node, array $manifest, string $default): string
    {
        $props = UtilityClasses::effectiveProps($node, $manifest);
        $framed = (array_key_exists('width', $props) && $props['width'] !== 'full') || array_key_exists('columns', $props) || array_key_exists('gap', $props);
        $inner = $framed ? '<div data-sf-composition-part="frame"><div'.self::rhythm($props).' data-sf-composition-part="content">'.$default.'</div></div>' : $default;

        return '<section'.self::id($node).'>'.$inner.'</section>';
    }

    /**
     * The space between the blocks of a column of content. A gap the Document sets is the rhythm (the grid set
     * prints it), so none is added; columns make the content a grid, whose gap the grid set prints: no rhythm then.
     *
     * @param array<string, mixed> $props
     */
    private static function rhythm(array $props): string
    {
        if (array_key_exists('columns', $props)) {
            return '';
        }

        return ' class="flex flex-col'.(array_key_exists('gap', $props) ? '' : ' gap-y-'.self::BLOCK_RHYTHM).'"';
    }

    // The card's header: the title as the card's title (an h3) and one action at its end, an icon link. Nothing when
    // the card has neither.
    private static function cardHeader(stdClass $node): string
    {
        $data = Js::get($node, 'data');
        $title = Js::get($data, 'title');
        $title = is_array($title) && $title !== [] ? '<h3>'.InlineContent::render($title).'</h3>' : '';
        $icon = Js::get($data, 'action_icon');
        $label = Js::get($data, 'action_label');
        $href = Js::get($data, 'action_href');
        $action = is_string($icon) && is_string($label) && is_string($href) && Validator::validUrl($href)
            ? '<a class="sf-icon-button sf-icon-button--icon sf-icon-button--ghost sf-icon-button--on-surface sf-icon-button--size-1/2" href="'.Js::escapeHtml($href).'" aria-label="'.Js::escapeHtml($label).'"><i class="sf-icon" aria-hidden="true">'.Js::escapeHtml($icon).'</i></a>'
            : '';

        return $title !== '' || $action !== '' ? '<div class="sf-card-header">'.$title.$action.'</div>' : '';
    }

    // content.signatures: the title, then one column per party (two from md up): role, the signature and seal
    // pictures, name, position and date. A picture whose media reference the host did not resolve keeps its place.
    private function signatures(stdClass $node): string
    {
        $data = Js::get($node, 'data');
        $line = static fn (mixed $content, string $classes = ''): string => is_array($content) && $content !== []
            ? '<div'.($classes !== '' ? ' class="'.$classes.'"' : '').'>'.InlineContent::render($content).'</div>'
            : '';
        $picture = static function (mixed $entry, string $key): string {
            if (! Js::isObject($entry) || ! is_string(Js::get($entry, 'src'))) {
                return '';
            }
            $alt = Js::escapeHtml(Js::get($entry, 'alt') ?? '');
            if (Validator::truthy(Js::get($entry, 'unresolved'))) {
                return '<span role="img" aria-label="'.$alt.'" data-sf-signature-'.$key.'="" data-sf-media-unresolved="'.Js::escapeHtml(Js::get($entry, 'src')).'"></span>';
            }

            return '<img src="'.Js::escapeHtml(Js::get($entry, 'src')).'" alt="'.$alt.'" height="64" loading="lazy" decoding="async" data-sf-signature-'.$key.'="">';
        };
        $parties = '';
        foreach (is_array(Js::get($data, 'parties')) ? Js::get($data, 'parties') : [] as $party) {
            $pictures = '';
            foreach (Validator::SIGNATURE_PICTURES as $key) {
                $pictures .= $picture(Js::get($party, $key), $key);
            }
            $role = Js::get($party, 'role');
            $parties .= '<div class="flex flex-col gap-1 min-w-0" data-sf-signature-party="">'
                .(Validator::truthy($role) ? '<div class="weight-5">'.Js::escapeHtml($role).'</div>' : '')
                .($pictures !== '' ? '<div class="flex gap-2 items-cross-center">'.$pictures.'</div>' : '')
                .$line(Js::get($party, 'name')).$line(Js::get($party, 'position'), 'color-on-surface-variant').$line(Js::get($party, 'date'), 'color-on-surface-variant').'</div>';
        }
        $title = Js::get($data, 'title');
        $title = is_array($title) && $title !== [] ? '<div class="weight-5">'.InlineContent::render($title).'</div>' : '';

        return '<div class="flex flex-col gap-2" data-sf-signatures=""'.self::id($node).'>'.$title.'<div class="grid grid-col-1 md:grid-col-2 gap-3">'.$parties.'</div></div>';
    }

    private function region(stdClass $node, string $default): string
    {
        $props = Js::get($node, 'props');
        // Embedded, the main region is a plain element too: the host's page holds the one main.
        $embeddedMain = $this->embedded && Js::get($props, 'landmark') === 'main';
        $element = $embeddedMain ? 'div' : (RegionRules::ELEMENTS[Js::string(Js::get($props, 'landmark'))] ?? 'undefined');
        $landmark = $embeddedMain ? ' data-sf-composition-landmark="main"' : '';
        $sticky = Js::get($props, 'sticky') === true ? ' data-sf-region-sticky=""' : '';
        $label = Js::has($props, 'label') ? ' aria-label="'.Js::escapeHtml(Js::get($props, 'label')).'"' : '';
        $placement = Js::get($props, 'placement') ?? 'block';

        return '<'.$element.' class="sf-composition-region"'.self::id($node).' data-sf-region="'.Js::escapeHtml(Js::get($props, 'name')).'" data-sf-region-placement="'.Js::escapeHtml($placement).'"'.$landmark.$sticky.$label.'>'.$default.'</'.$element.'>';
    }

    private function heading(stdClass $node): string
    {
        $data = Js::get($node, 'data');
        $level = Js::get($data, 'level');
        $level = Js::string(Validator::truthy($level) ? $level : 2);

        return '<h'.$level.self::id($node).'>'.InlineContent::render(Js::get($data, 'content')).'</h'.$level.'>';
    }

    private function list(stdClass $node, string $items): string
    {
        $props = Js::get($node, 'props');
        $ordered = Js::get($props, 'ordered') === true;
        $start = Js::get($props, 'start');
        $startAttribute = $ordered && Js::isInteger($start) && ! Js::same($start, 1) ? ' start="'.Js::string($start).'"' : '';
        $tag = $ordered ? 'ol' : 'ul';

        return '<'.$tag.$startAttribute.self::id($node).'>'.$items.'</'.$tag.'>';
    }

    private function code(stdClass $node): string
    {
        $props = Js::get($node, 'props');
        $lang = Js::get($props, 'lang');
        $language = Validator::truthy($lang) ? ' class="language-'.Js::escapeHtml($lang).'" data-lang="'.Js::escapeHtml($lang).'"' : '';
        $lines = Js::get($props, 'numbers') === true ? ' data-lines' : '';
        $title = Js::get($props, 'title');
        $code = '<div class="sf-highlight"'.(Validator::truthy($title) ? '' : self::id($node)).'><pre><code'.$language.$lines.'>'.Js::escapeHtml(Js::get(Js::get($node, 'data'), 'code')).'</code></pre></div>';
        if (! Validator::truthy($title)) {
            return $code;
        }

        return '<figure class="flex flex-col gap-1/2 m-0"'.self::id($node).'><figcaption class="text-1/2 weight-5 color-on-surface-variant">'.Js::escapeHtml($title).'</figcaption>'.$code.'</figure>';
    }

    private function table(stdClass $node): string
    {
        $data = Js::get($node, 'data');
        $props = Js::get($node, 'props');
        $rows = Js::get($data, 'rows');
        $rows = is_array($rows) ? array_values($rows) : [];
        $header = Js::get($props, 'header') ?? 'row';
        $headRow = $header === 'row' || $header === 'both';
        $headColumn = $header === 'column' || $header === 'both';
        $align = Js::get($props, 'align');
        $align = is_array($align) ? $align : [];
        $stripe = Js::get($props, 'look') === 'stripe';
        // Merged cells (content.table 1.4.0): the spans that stand, each on its anchor cell; the cells they cover are
        // not drawn.
        $spans = TableSpans::of($rows, Js::get($data, 'spans'), $headRow)['spans'];
        $anchors = [];
        $covered = [];
        foreach ($spans as $span) {
            $anchors[$span['row'].':'.$span['column']] = $span;
            for ($at = 0; $at < $span['rows'] * $span['columns']; $at++) {
                $key = ($span['row'] + intdiv($at, $span['columns'])).':'.($span['column'] + $at % $span['columns']);
                if ($at > 0) {
                    $covered[$key] = true;
                }
            }
        }
        $width = max([0, ...array_map(static fn (mixed $cells): int => is_array($cells) ? count($cells) : 0, $rows)]);
        // A table whose cells span writes the cell marks the table utilities read (C467): where a cell stands is no
        // longer its place in its row.
        $marked = $spans !== [];
        $count = count($rows);
        $cellMarks = static function (int $rowIndex, int $column, ?array $span) use ($marked, $width, $count): string {
            if (! $marked) {
                return '';
            }
            $words = [];
            if ($column === 0) {
                $words[] = 'first';
            }
            if ($column + ($span['columns'] ?? 1) === $width) {
                $words[] = 'last';
            }
            if ($column % 2 === 1) {
                $words[] = 'even';
            }
            if ($rowIndex + ($span['rows'] ?? 1) === $count) {
                $words[] = 'bottom';
            }

            return ' data-sf-cell="'.implode(' ', $words).'"';
        };
        // The frame sets every cell to the start; a column set otherwise says so on its cells with the text-align
        // utility class, never a style attribute, so the HTML stays within a strict CSP.
        $cellStyle = static fn (int $index): string => ($align[$index] ?? null) === 'center' || ($align[$index] ?? null) === 'end' ? ' class="text-'.$align[$index].'"' : '';
        $cell = static function (mixed $content, int $rowIndex, int $index, string $tag, ?string $scope) use ($anchors, $cellStyle, $cellMarks): string {
            $span = $anchors[$rowIndex.':'.$index] ?? null;
            $extent = (($span['columns'] ?? 1) > 1 ? ' colspan="'.$span['columns'].'"' : '').(($span['rows'] ?? 1) > 1 ? ' rowspan="'.$span['rows'].'"' : '');

            return '<'.$tag.($scope !== null ? ' scope="'.$scope.'"' : '').$extent.$cellStyle($index).$cellMarks($rowIndex, $index, $span).'>'.InlineContent::render($content).'</'.$tag.'>';
        };
        $row = static function (mixed $cells, int $rowIndex, bool $inHead) use ($cell, $headColumn, $covered): string {
            $out = '';
            foreach (is_array($cells) ? array_values($cells) : [] as $index => $content) {
                if (isset($covered[$rowIndex.':'.$index])) {
                    continue;
                }
                $out .= $inHead
                    ? $cell($content, $rowIndex, $index, 'th', 'col')
                    : ($headColumn && $index === 0 ? $cell($content, $rowIndex, $index, 'th', 'row') : $cell($content, $rowIndex, $index, 'td', null));
            }

            return '<tr>'.$out.'</tr>';
        };
        $caption = is_array(Js::get($data, 'caption')) ? '<caption>'.InlineContent::render(Js::get($data, 'caption')).'</caption>' : '';
        $head = $headRow ? '<thead>'.$row($rows[0] ?? [], 0, true).'</thead>' : '';
        $first = $headRow ? 1 : 0;
        $body = '';
        if ($marked) {
            // Each band of rows that a row span ties together is a tbody of its own, odd or even, so a stripe and the
            // row under the pointer take the band whole and a merged cell never stands half on a stripe.
            $band = 0;
            for ($start = $first; $start < $count;) {
                $end = $start;
                for ($at = $start; $at <= $end; $at++) {
                    foreach ($spans as $span) {
                        if ($span['row'] === $at) {
                            $end = max($end, $at + $span['rows'] - 1);
                        }
                    }
                }
                $drawn = '';
                for ($at = $start; $at <= $end; $at++) {
                    $drawn .= $row($rows[$at], $at, false);
                }
                $body .= '<tbody data-sf-band="'.($band % 2 === 0 ? 'odd' : 'even').'">'.$drawn.'</tbody>';
                $band++;
                $start = $end + 1;
            }
        } else {
            $drawn = '';
            for ($at = $first; $at < $count; $at++) {
                $drawn .= $row($rows[$at], $at, false);
            }
            $body = $drawn !== '' ? '<tbody>'.$drawn.'</tbody>' : '';
        }
        $table = $caption.$head.$body;
        // No frame, with stripes (content.table 1.4.0, owner 2026-12-12): the look Docara gives its tables, in a block
        // that scrolls sideways when the columns do not fit; the table's own margin is the flow's gap.
        if ($stripe) {
            return '<div class="overflow-x-auto"'.self::id($node).'><table class="table table-stripe m-0">'.$table.'</table></div>';
        }

        return '<div class="table-frame"'.self::id($node).'><table class="table">'.$table.'</table></div>';
    }

    private static function image(mixed $data): string
    {
        $size = '';
        foreach (['width', 'height'] as $key) {
            if (Js::isInteger(Js::get($data, $key))) {
                $size .= ' '.$key.'="'.Js::string(Js::get($data, $key)).'"';
            }
        }

        return '<img src="'.Js::escapeHtml(self::defined($data, 'src')).'" alt="'.Js::escapeHtml(self::defined($data, 'alt')).'"'.$size.' loading="lazy" decoding="async">';
    }

    /** A value as JavaScript's template literal writes it: a missing key is "undefined". */
    private static function defined(mixed $object, string $key): mixed
    {
        return Js::has($object, $key) ? Js::get($object, $key) : 'undefined';
    }

    private function figure(stdClass $node): string
    {
        $data = Js::get($node, 'data');
        $props = Js::get($node, 'props');
        $fit = Js::get($props, 'fit') === 'contain' ? ' sf-figure--contain' : '';
        $caption = is_array(Js::get($data, 'caption')) ? '<figcaption class="sf-figure-caption">'.InlineContent::render(Js::get($data, 'caption')).'</figcaption>' : '';

        return '<figure class="sf-figure'.self::ratioClass(Js::get($props, 'ratio')).$fit.'"'.self::id($node).'><div class="sf-figure-media">'.self::image($data).'</div>'.$caption.'</figure>';
    }

    private function alert(stdClass $node, string $default): string
    {
        $props = Js::get($node, 'props');
        $status = Js::string(Js::get($props, 'status') ?? 'neutral');
        $appearance = Js::string(Js::get($props, 'appearance') ?? 'default');
        $title = Js::get(Js::get($node, 'data'), 'title');
        $titleHtml = is_array($title) ? '<div class="sf-alert-text">'.InlineContent::render($title).'</div>' : '';
        $body = $default !== '' ? '<div class="sf-alert-supporting-text">'.$default.'</div>' : '';

        return '<div class="sf-alert sf-alert--'.$status.' sf-alert--'.$appearance.' flex items-start"'.self::id($node).'><i class="sf-icon" aria-hidden="true">'.(self::ALERT_ICONS[$status] ?? 'undefined').'</i><div class="sf-alert-wrap flex flex-col flex-1"><div class="sf-alert-content flex flex-col flex-1">'.$titleHtml.$body.'</div></div></div>';
    }

    // Native details: it opens and closes with no script.
    private function details(stdClass $node, string $default): string
    {
        $props = Js::get($node, 'props');
        $frame = Js::get($props, 'layout') === 'lines'
            ? 'border-bottom-1 border-bottom-solid border-outline-variant p-y-1'
            : 'bg-surface-0 border-1 border-solid border-outline-variant radius-2 p-2';

        return '<details class="'.$frame.'"'.self::id($node).(Js::get($props, 'open') === true ? ' open' : '').'><summary class="weight-5 cursor-pointer">'.InlineContent::render(Js::get(Js::get($node, 'data'), 'summary')).'</summary><div class="p-top-1">'.$default.'</div></details>';
    }

    /** @param list<string> $panels */
    private function tabs(stdClass $node, array $panels): string
    {
        $tabs = Js::get(Js::get($node, 'slots'), 'tabs');
        $tabs = is_array($tabs) ? $tabs : [];
        $label = Js::get(Js::get($node, 'data'), 'label');
        $labelAttribute = Validator::truthy($label) ? ' aria-label="'.Js::escapeHtml($label).'"' : '';
        // The first tab is selected; the tabs runtime adds roles, ids and keys.
        $buttons = '';
        $bodies = '';
        foreach ($tabs as $index => $tab) {
            $buttons .= '<button type="button" class="sf-button sf-button--default sf-button--primary sf-button--size-1'.($index === 0 ? ' selected' : '').'"><span class="sf-button-text-container">'.Js::escapeHtml(Js::get(Js::get($tab, 'data'), 'label')).'</span></button>';
            $bodies .= '<div class="sf-tabs-main-tab'.($index === 0 ? ' selected' : '').'"'.self::id($tab).($index === 0 ? '' : ' hidden').'>'.($panels[$index] ?? '').'</div>';
        }

        return '<div class="sf-tabs sf-tabs--underline flex flex-col"'.self::id($node).'><div class="sf-tabs-top-container"><div class="sf-tabs-top flex"'.$labelAttribute.'>'.$buttons.'</div></div><div class="sf-tabs-main-container">'.$bodies.'</div></div>';
    }

    /** @param list<string> $items */
    private function steps(stdClass $node, array $items): string
    {
        $steps = Js::get(Js::get($node, 'slots'), 'steps');
        $steps = is_array($steps) ? $steps : [];
        $props = Js::get($node, 'props');
        $current = Js::isInteger(Js::get($props, 'current')) ? (int) Js::get($props, 'current') : null;
        $layout = Js::get($props, 'layout') === 'list' ? ' sf-procedure--list' : '';
        $out = '';
        foreach ($steps as $index => $step) {
            $number = $index + 1;
            $state = $current === null ? '' : ($number < $current ? ' sf-procedure-step--complete' : ($number === $current ? ' sf-procedure-step--current' : ''));
            $out .= '<li class="sf-procedure-step'.$state.'"'.self::id($step).($current === $number ? ' aria-current="step"' : '').'>'.($items[$index] ?? '').'</li>';
        }

        return '<ol class="sf-procedure'.$layout.'"'.self::id($node).'>'.$out.'</ol>';
    }

    /** @param list<string> $children */
    private function grid(stdClass $node, array $children): string
    {
        $props = Js::get($node, 'props');
        $columns = Js::get($props, 'columns') ?? 3;
        $columns = Js::isInteger($columns) ? (self::GRID_COLUMNS[(int) $columns] ?? 'undefined') : 'undefined';
        $gap = Js::get($props, 'gap');
        $gap = Js::isInteger($gap) ? Js::string($gap) : '2';

        return '<div class="grid '.$columns.' gap-'.$gap.'"'.self::id($node).'>'.implode('', array_map(static fn (string $child): string => '<div class="min-w-0">'.$child.'</div>', $children)).'</div>';
    }

    private function media(stdClass $node, string $default): string
    {
        $props = Js::get($node, 'props');
        $figure = '<figure class="sf-figure'.self::ratioClass(Js::get($props, 'ratio') ?? '16/9').'"><div class="sf-figure-media">'.self::image(Js::get($node, 'data')).'</div></figure>';
        $text = '<div class="min-w-0">'.$default.'</div>';
        $parts = Js::get($props, 'side') === 'left' ? $figure.$text : $text.$figure;

        return '<div class="grid grid-col-1 md:grid-col-2 gap-3 items-cross-center"'.self::id($node).'>'.$parts.'</div>';
    }

    private static function fileIcon(mixed $mime): string
    {
        if (! is_string($mime) || $mime === '') {
            return 'download';
        }
        foreach (self::FILE_ICONS as [$pattern, $icon]) {
            if (preg_match($pattern, $mime) === 1) {
                return $icon;
            }
        }

        return 'download';
    }

    // sf-file-download's row, drawn as a plain link: it downloads with no script, the name falls back to the
    // address's last part, and the size reads in the Document's language.
    private function file(stdClass $node): string
    {
        $data = Js::get($node, 'data');
        $href = Js::get($data, 'href');
        $label = Js::get($data, 'label');
        $mime = Js::get($data, 'mime');
        $size = Js::get($data, 'size');
        $fromAddress = FileSize::nameFromAddress(Js::string($href));
        $name = Validator::truthy($label) ? $label : ($fromAddress !== '' ? $fromAddress : $href);
        $type = Validator::truthy($mime) ? ' type="'.Js::escapeHtml($mime).'"' : '';
        $sizeText = Js::isInteger($size) ? FileSize::format((int) $size, $this->locale) : '';
        $sizePart = $sizeText !== '' ? '<span class="sf-download-file__size sf-download-file-file-size">'.Js::escapeHtml($sizeText).'</span>' : '';

        return '<a class="sf-download-file" href="'.Js::escapeHtml($href).'" download'.$type.self::id($node).'><span class="sf-download-file__body sf-download-file-wrap"><span class="sf-download-file__main sf-download-file-container"><i class="sf-download-file__icon sf-icon" aria-hidden="true">'.self::fileIcon($mime).'</i><span class="sf-download-file__name sf-download-file-file-name">'.Js::escapeHtml($name).'</span></span>'.$sizePart.'</span></a>';
    }
}
