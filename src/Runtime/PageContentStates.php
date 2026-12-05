<?php

declare(strict_types=1);

namespace Larena\Layout\Runtime;

/**
 * The states of a dynamic node in its own blocks (model of the site, block 5, variant Б of the site architect,
 * 2026-12-05): a node's content@1 `blocks` begin with its own content, and a `larena.state` block
 * (PageDescriptorComponentRegistry::STATE) opens the part of one state, up to the next such block. Its params: `state`,
 * the state's name — the last parameter its address gives (`раздел`, `новость` for `{раздел?}/{новость?}`), empty for
 * the node at its own address — and, optionally, `template`, the key of the state's layout.
 *
 * A state shows its own blocks, or the node's own content when it has none (an empty part); its template is stronger
 * than every level of the layout settings (state → page → section → site), the areas it inherits from the page as they
 * are. A page that is not a dynamic node is never in a state: it shows its own content only. A state named twice keeps
 * its first part.
 */
final class PageContentStates
{
    public const BLOCK = PageDescriptorComponentRegistry::STATE;

    /** A state's name: empty, or a parameter's name as a node's template has it (SiteNodeTemplate). */
    public const STATE_PATTERN = '/\A(?:|[\p{L}\p{N}_-]{1,60})\z/uD';

    /** A layout template's key (SiteTemplateCatalog). */
    public const TEMPLATE_PATTERN = '/\A[a-z][a-z0-9-]{0,63}\z/D';

    /**
     * The blocks before the first state: the node's own content.
     *
     * @param list<mixed> $blocks
     * @return list<mixed>
     */
    public static function own(array $blocks): array
    {
        $own = [];
        foreach ($blocks as $block) {
            if (self::isState($block)) {
                break;
            }
            $own[] = $block;
        }

        return $own;
    }

    /**
     * One state's part: its blocks (empty when it has none of its own) and its template; null when the node does not
     * name the state.
     *
     * @param list<mixed> $blocks
     * @return array{blocks: list<mixed>, template: ?string}|null
     */
    public static function of(array $blocks, string $state): ?array
    {
        $found = null;
        foreach ($blocks as $block) {
            if (self::isState($block)) {
                if ($found !== null) {
                    break;
                }
                /** @var array{params: array<string, mixed>} $block */
                if (($block['params']['state'] ?? '') === $state) {
                    $template = $block['params']['template'] ?? null;
                    $found = ['blocks' => [], 'template' => is_string($template) && preg_match(self::TEMPLATE_PATTERN, $template) === 1 ? $template : null];
                }
                continue;
            }
            if ($found !== null) {
                $found['blocks'][] = $block;
            }
        }

        return $found;
    }

    /**
     * Why a state block's params are not one: `state` and `template` only.
     *
     * @param array<string, mixed> $params
     * @return list<string>
     */
    public static function errors(array $params): array
    {
        $errors = [];
        if (array_diff(array_keys($params), ['state', 'template']) !== []) {
            return ['layout_block_params_invalid'];
        }
        if (!is_string($params['state'] ?? null) || preg_match(self::STATE_PATTERN, $params['state']) !== 1) {
            $errors[] = 'layout_block_param_invalid:state';
        }
        if (array_key_exists('template', $params) && (!is_string($params['template']) || preg_match(self::TEMPLATE_PATTERN, $params['template']) !== 1)) {
            $errors[] = 'layout_block_param_invalid:template';
        }

        return $errors;
    }

    private static function isState(mixed $block): bool
    {
        return is_array($block) && ($block['type'] ?? null) === self::BLOCK && is_array($block['params'] ?? null);
    }
}
