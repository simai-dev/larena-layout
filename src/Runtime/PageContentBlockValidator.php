<?php

declare(strict_types=1);

namespace Larena\Layout\Runtime;

use Closure;
use Larena\Layout\Exceptions\LayoutRejected;
use Larena\Property\Contracts\PropertyContentBlockValidator;

/**
 * The blocks of a Property content@1 value (a site page's `blocks`, owner decision q-4ede0beabe), checked against
 * Layout's block components: a block type is a block component a page assembly may hold
 * (PageDescriptorComponentRegistry, as the host binds it with PageAssemblyDescriptorNormalizer), and its params are
 * checked as that block's props in a page assembly are.
 *
 * - every known type, version BLOCK_VERSION only (`layout_block_version_unknown`); params by the assembly's props rules
 *   (PageAssemblyDescriptorNormalizer::props(): safe keys and values, bounded depth and size), a refusal names the
 *   top-level param (`layout_block_param_invalid:<param>`, or `layout_block_params_invalid` for the whole object);
 * - `larena.list`: what its `storage_list` binding carries in an assembly, as params: `target` (required, a storage
 *   role or schema, StorageListBindingQuery::TARGET_PATTERN) and `query` (optional, StorageListBindingQuery's shape;
 *   `layout_block_param_invalid:target`, `…:query`); its other params (`title`, `title_field`, `summary_field`) are
 *   props, as in an assembly;
 * - `larena.text`: `body`, a string of rich text within a length (markup is its point, so it is no prop); `larena.menu`
 *   (model of the site, block 3): `source`, where its items come from, optional, `structure` by default (MENU_SOURCES):
 *   - `structure`, the site's pages: `root` (`top` or `current`) and `depth` (1 to 3), both optional;
 *   - `tree`, a storage's tree of records (a catalog's sections): `target` (required, a storage role or schema, as a
 *     list's), `root` and `depth` as above;
 *   - `manual`, a list of links in the block itself: `links`, 1 to MENU_LINKS_MAX of `{title, url}`, a title of 1 to 191
 *     characters, an address on the site (`/…`) or a web address (`http(s)://…`) (`layout_block_param_invalid:links`);
 * - `larena.state` (model of the site, block 5): one state of a dynamic node, in its field «Состояния»: `state` (its
 *   name, empty or a template parameter's), optionally `template` (a layout key) and `blocks` (its content, each block
 *   checked as here, none of them a state), nothing else (PageContentStates::errors());
 * - the parts of a documentation (`larena.docs.*`, PageDescriptorComponentRegistry::DOCS): no params
 *   (`layout_block_params_invalid`).
 *
 * An unknown type is Property's `property_content_block_unknown:<type>`. Whether a list's fields exist and are public
 * is the storage's answer when the page is saved or shown, as for an assembly (PageBindingValidator).
 */
final readonly class PageContentBlockValidator implements PropertyContentBlockValidator
{
    public const BLOCK_VERSION = PageAssemblyContentBlocks::BLOCK_VERSION;

    public const LIST_TYPE = StorageListPageBlocks::COMPONENT;

    private const TEXT_MAX_BYTES = 262_144;

    /** Where a menu's items come from: the site's pages, a storage's tree, or links of its own. */
    public const MENU_SOURCES = ['structure', 'tree', 'manual'];

    public const MENU_LINKS_MAX = 50;

    /** An address on the site, or a web address: no other scheme, no protocol-relative address, no space. */
    public const MENU_URL_PATTERN = '~^(?:/(?!/)|https?://[^/\s])[^\s<>"]{0,2047}$~D';

    /** @param Closure(): PageAssemblyDescriptorNormalizer $normalizer The host's normalizer, asked on each check. */
    public function __construct(private Closure $normalizer)
    {
    }

    public static function of(PageAssemblyDescriptorNormalizer $normalizer): self
    {
        return new self(static fn (): PageAssemblyDescriptorNormalizer => $normalizer);
    }

    public function knows(string $type): bool
    {
        return ($this->normalizer)()->components()->hasBlock($type);
    }

    public function validateBlock(string $type, int $version, array $params): array
    {
        $normalizer = ($this->normalizer)();
        if (!$normalizer->components()->hasBlock($type)) {
            return ['property_content_block_unknown:' . $type];
        }
        if ($version !== self::BLOCK_VERSION) {
            return ['layout_block_version_unknown'];
        }
        if ($params !== [] && array_is_list($params)) {
            return ['layout_block_params_invalid'];
        }

        $errors = [];
        $props = $params;
        if ($type === PageDescriptorComponentRegistry::TEXT) {
            // Rich text carries markup, which a prop may not: only its length is asked here, the site makes it safe.
            unset($props['body']);
            if (!is_string($params['body'] ?? null) || strlen($params['body']) > self::TEXT_MAX_BYTES) {
                $errors[] = 'layout_block_param_invalid:body';
            }
        }
        if ($type === PageDescriptorComponentRegistry::MENU) {
            $errors = [...$errors, ...self::menuErrors($params)];
        }
        if ($type === PageDescriptorComponentRegistry::STATE) {
            return PageContentStates::errors($params, fn (string $type, int $version, array $inner): array => $this->validateBlock($type, $version, $inner));
        }
        if (in_array($type, PageDescriptorComponentRegistry::DOCS, true) && $params !== []) {
            return ['layout_block_params_invalid'];
        }
        if ($type === self::LIST_TYPE) {
            $props = array_diff_key($params, array_flip(PageAssemblyContentBlocks::LIST_BINDING_PARAMS));
            $target = $params['target'] ?? null;
            if (!is_string($target) || preg_match(StorageListBindingQuery::TARGET_PATTERN, $target) !== 1) {
                $errors[] = 'layout_block_param_invalid:target';
            }
            if (array_key_exists('query', $params)) {
                try {
                    StorageListBindingQuery::normalize($params['query']);
                } catch (LayoutRejected) {
                    $errors[] = 'layout_block_param_invalid:query';
                }
            }
        }
        try {
            $normalizer->props($props, 'params');
        } catch (LayoutRejected $rejected) {
            $errors[] = self::paramError($rejected->reasonCode);
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $params
     * @return list<string>
     */
    private static function menuErrors(array $params): array
    {
        $source = $params['source'] ?? 'structure';
        if (!in_array($source, self::MENU_SOURCES, true)) {
            return ['layout_block_param_invalid:source'];
        }
        if ($source === 'manual') {
            return self::menuLinksValid($params['links'] ?? null) ? [] : ['layout_block_param_invalid:links'];
        }
        $errors = [];
        if ($source === 'tree') {
            $target = $params['target'] ?? null;
            if (!is_string($target) || preg_match(StorageListBindingQuery::TARGET_PATTERN, $target) !== 1) {
                $errors[] = 'layout_block_param_invalid:target';
            }
        }
        if (!in_array($params['root'] ?? 'top', ['top', 'current'], true)) {
            $errors[] = 'layout_block_param_invalid:root';
        }
        if (!in_array($params['depth'] ?? 1, [1, 2, 3], true)) {
            $errors[] = 'layout_block_param_invalid:depth';
        }

        return $errors;
    }

    private static function menuLinksValid(mixed $links): bool
    {
        if (!is_array($links) || !array_is_list($links) || $links === [] || count($links) > self::MENU_LINKS_MAX) {
            return false;
        }
        foreach ($links as $link) {
            if (!is_array($link) || array_diff(array_keys($link), ['title', 'url']) !== []
                || !is_string($link['title'] ?? null) || trim($link['title']) === '' || mb_strlen($link['title']) > 191
                || !is_string($link['url'] ?? null) || preg_match(self::MENU_URL_PATTERN, $link['url']) !== 1) {
                return false;
            }
        }

        return true;
    }

    /** `…:params.items.0.title` names the param `items`; a refusal without a path names the whole params. */
    private static function paramError(string $reason): string
    {
        $path = str_contains($reason, ':') ? substr($reason, strpos($reason, ':') + 1) : '';
        $segments = explode('.', $path);

        return count($segments) >= 2 && $segments[0] === 'params' && $segments[1] !== ''
            ? 'layout_block_param_invalid:' . $segments[1]
            : 'layout_block_params_invalid';
    }
}
