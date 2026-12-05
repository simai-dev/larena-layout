<?php

declare(strict_types=1);

namespace Larena\Layout\Runtime;

use Closure;

/**
 * The states of a dynamic node (model of the site, block 5, variant Б of the site architect, 2026-12-05): its field
 * «Состояния» (Storage's SitePagesStorage::STATES_FIELD) is content@1 of `larena.state` blocks
 * (PageDescriptorComponentRegistry::STATE), one per state, apart from the node's own `blocks`. A state's params:
 * `state`, its name — the last parameter its address gives (`раздел`, `новость` for `{раздел?}/{новость?}`), empty for
 * the node at its own address; optionally `template`, the key of its layout; and `blocks`, its own content (content@1
 * blocks, none of them a state).
 *
 * A state shows its own blocks, or the node's own content when it has none; its template is stronger than every level
 * of the layout settings (state → page → section → site), the areas it inherits from the page as they are. A state named
 * twice keeps its first entry.
 */
final class PageContentStates
{
    public const BLOCK = PageDescriptorComponentRegistry::STATE;

    /** A state's name: empty, or a parameter's name as a node's template has it (SiteNodeTemplate). */
    public const STATE_PATTERN = '/\A(?:|[\p{L}\p{N}_-]{1,60})\z/uD';

    /** A layout template's key (SiteTemplateCatalog). */
    public const TEMPLATE_PATTERN = '/\A[a-z][a-z0-9-]{0,63}\z/D';

    /** The most blocks one state holds. */
    public const MAX_BLOCKS = 50;

    /**
     * One state's entry: its blocks (empty when it shows the node's content) and its template; null when the node does
     * not name the state.
     *
     * @param list<mixed> $states the node's «Состояния», as stored
     * @return array{blocks: list<mixed>, template: ?string}|null
     */
    public static function of(array $states, string $state): ?array
    {
        foreach ($states as $entry) {
            if (!is_array($entry) || ($entry['type'] ?? null) !== self::BLOCK || !is_array($entry['params'] ?? null)
                || ($entry['params']['state'] ?? null) !== $state) {
                continue;
            }
            $template = $entry['params']['template'] ?? null;
            $blocks = $entry['params']['blocks'] ?? [];

            return [
                'blocks' => is_array($blocks) && array_is_list($blocks) ? $blocks : [],
                'template' => is_string($template) && preg_match(self::TEMPLATE_PATTERN, $template) === 1 ? $template : null,
            ];
        }

        return null;
    }

    /**
     * Why a state's params are not one: `state`, `template` and `blocks` only, each of its blocks checked as a page's
     * block is ($block), a block refusal named by its place (`layout_block_param_invalid:blocks`).
     *
     * @param array<string, mixed> $params
     * @param Closure(string, int, array<string, mixed>): list<string> $block a page block's check
     * @return list<string>
     */
    public static function errors(array $params, Closure $block): array
    {
        if (array_diff(array_keys($params), ['state', 'template', 'blocks']) !== []) {
            return ['layout_block_params_invalid'];
        }
        $errors = [];
        if (!is_string($params['state'] ?? null) || preg_match(self::STATE_PATTERN, $params['state']) !== 1) {
            $errors[] = 'layout_block_param_invalid:state';
        }
        if (array_key_exists('template', $params) && (!is_string($params['template']) || preg_match(self::TEMPLATE_PATTERN, $params['template']) !== 1)) {
            $errors[] = 'layout_block_param_invalid:template';
        }
        $blocks = $params['blocks'] ?? [];
        if (!is_array($blocks) || !array_is_list($blocks) || count($blocks) > self::MAX_BLOCKS) {
            return [...$errors, 'layout_block_param_invalid:blocks'];
        }
        foreach ($blocks as $inner) {
            if (!is_array($inner) || !is_string($inner['type'] ?? null) || $inner['type'] === self::BLOCK
                || !is_int($inner['version'] ?? null) || !is_array($inner['params'] ?? null)
                || $block($inner['type'], $inner['version'], $inner['params']) !== []) {
                return [...$errors, 'layout_block_param_invalid:blocks'];
            }
        }

        return $errors;
    }
}
