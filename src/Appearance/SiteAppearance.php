<?php

declare(strict_types=1);

namespace Larena\Layout\Appearance;

use Larena\Setting\Contracts\SettingDefinition;
use Larena\Setting\Runtime\ScopedSettings;
use Larena\Setting\Runtime\SettingDefinitionRegistry;
use Throwable;

/**
 * A site's look as settings (site model, block 7; larena-specs docs/project-management/site-architecture §4): the main
 * colour, the font, the light or dark scheme and the corners. The site's public pages show them through the SIMAI
 * Framework's own tokens, never a style of Larena's:
 *
 * - colour: the theme of one colour as the Framework's theme generator computes it (`sf-theme-generator`,
 *   SF.ThemePalette): the «Оформление» screen keeps the colour and the CSS variables it gave (palette), so a page sets
 *   them before its first paint without computing anything;
 * - font: the Framework's `data-sf-font` (sans, serif); unset, the Framework's own;
 * - scheme: what a visitor who has not chosen sees (system, light, dark); a visitor's own choice (the `sf-theme`
 *   cookie) wins;
 * - corners: the Framework's radius step 0–4 for the controls and the surfaces (`--sf-radius--ui`, `--sf-radius--surface`).
 *
 * The colour and its palette change together, on the «Оформление» screen only (hidden on the site card, so a colour
 * never stands with another colour's palette). Visitors see them: a change is a draft until «Опубликовать» (visitorVisible). Each site has its own; registered only
 * where Setting is installed.
 */
final class SiteAppearance
{
    public const COLOR = 'site.appearance.color';
    public const PALETTE = 'site.appearance.palette';
    public const FONT = 'site.appearance.font';
    public const SCHEME = 'site.appearance.scheme';
    public const CORNERS = 'site.appearance.corners';

    public const FONTS = ['framework', 'sans', 'serif'];
    public const SCHEMES = ['system', 'light', 'dark'];
    public const CORNER_STEPS = ['framework', '0', '1', '2', '3', '4'];

    /** A Framework token: the only names a palette may set. */
    private const VARIABLE = '/^--sf-[a-z0-9-]{1,80}$/';
    /** A colour value as the generator writes it: no `;`, braces, quotes or angle brackets. */
    private const VALUE = '/^[#a-zA-Z0-9(),.%\s\/-]{1,160}$/';
    private const HEX = '/^#[0-9a-fA-F]{6}$/';

    /** @param \Closure(string, string): string|null $word a text key in a language */
    public static function register(SettingDefinitionRegistry $registry, string $right, ?\Closure $word = null): void
    {
        foreach (['fonts' => self::FONTS, 'schemes' => self::SCHEMES, 'corner_steps' => self::CORNER_STEPS] as $group => $values) {
            $registry->options('layout.appearance_'.$group, static fn (string $locale): array => array_map(static fn (string $value): array => [
                'value' => $value,
                'label' => $word !== null ? $word('larena-layout::appearance.'.$group.'.'.$value, $locale) : $value,
            ], $values));
        }
        $registry->register(
            new SettingDefinition(self::COLOR, 'larena/layout', 'larena-layout::appearance.color', 'appearance', 'string', 'site',
                '', ['max_length' => 7], right: $right, order: 10, description: 'larena-layout::appearance.color_hint', hidden: true, visitorVisible: true),
            // The CSS variables of the colour's theme, kept by the «Оформление» screen with the colour; not a field.
            new SettingDefinition(self::PALETTE, 'larena/layout', 'larena-layout::appearance.palette', 'appearance', 'text', 'site',
                '', right: $right, order: 11, hidden: true, visitorVisible: true),
            new SettingDefinition(self::FONT, 'larena/layout', 'larena-layout::appearance.font', 'appearance', 'choice', 'site',
                'framework', right: $right, order: 20, required: true, optionsSource: 'layout.appearance_fonts', visitorVisible: true),
            new SettingDefinition(self::SCHEME, 'larena/layout', 'larena-layout::appearance.scheme', 'appearance', 'choice', 'site',
                'system', right: $right, order: 30, required: true, optionsSource: 'layout.appearance_schemes', visitorVisible: true),
            new SettingDefinition(self::CORNERS, 'larena/layout', 'larena-layout::appearance.corners', 'appearance', 'choice', 'site',
                'framework', right: $right, order: 40, required: true, optionsSource: 'layout.appearance_corner_steps', visitorVisible: true),
        );
    }

    /**
     * The site's look as the page applies it; the Framework's own for what is not set or not readable.
     *
     * @return array{color: string, variables: array<string, string>, font: string, scheme: string, corners: string}
     */
    public static function of(ScopedSettings $settings, ?string $site): array
    {
        $read = static function (string $key) use ($settings, $site): mixed {
            try {
                return $settings->get($key, $site);
            } catch (Throwable) {
                return null;
            }
        };
        $color = $read(self::COLOR);
        $color = is_string($color) && preg_match(self::HEX, $color) === 1 ? strtolower($color) : '';
        $font = $read(self::FONT);
        $scheme = $read(self::SCHEME);
        $corners = $read(self::CORNERS);

        return [
            'color' => $color,
            // A palette without its colour is not shown: the colour was cleared and the Framework's applies.
            'variables' => $color !== '' ? self::variables($read(self::PALETTE)) : [],
            'font' => in_array($font, self::FONTS, true) ? $font : 'framework',
            'scheme' => in_array($scheme, self::SCHEMES, true) ? $scheme : 'system',
            'corners' => in_array($corners, self::CORNER_STEPS, true) ? $corners : 'framework',
        ];
    }

    /**
     * The palette's variables kept as text (`--sf-name: value;` lines, as SF.ThemePalette.themeToCss writes them, or a
     * JSON object): only Framework tokens with plain colour values, anything else left out.
     *
     * @return array<string, string>
     */
    public static function variables(mixed $palette): array
    {
        if (!is_string($palette) || $palette === '') {
            return [];
        }
        $pairs = [];
        $decoded = json_decode($palette, true);
        if (is_array($decoded)) {
            $pairs = $decoded;
        } else {
            foreach (preg_split('/[;\n]/', $palette) ?: [] as $line) {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $pairs[trim($parts[0])] = trim($parts[1]);
                }
            }
        }
        $variables = [];
        foreach ($pairs as $name => $value) {
            if (is_string($name) && is_string($value) && preg_match(self::VARIABLE, $name) === 1 && preg_match(self::VALUE, $value) === 1
                && preg_match('/url|image|expression|import/i', $value) !== 1) {
                $variables[$name] = $value;
            }
            if (count($variables) >= 600) {
                break;
            }
        }

        return $variables;
    }

    /**
     * The script that puts the look on the page before its first paint (inside the page's boot script): the palette and
     * the corners as variables on the root, the font as `data-sf-font`, the scheme for a visitor who has not chosen.
     * Every value is JSON; an empty look writes nothing.
     *
     * @param array{color: string, variables: array<string, string>, font: string, scheme: string, corners: string} $look
     */
    public static function boot(array $look): string
    {
        $variables = $look['variables'];
        if ($look['corners'] !== 'framework') {
            $variables['--sf-radius--ui'] = 'var(--sf-radius-'.$look['corners'].')';
            $variables['--sf-radius--surface'] = 'var(--sf-radius-'.$look['corners'].')';
        }
        $font = $look['font'] !== 'framework' ? $look['font'] : null;
        $scheme = $look['scheme'] !== 'system' ? $look['scheme'] : null;
        if ($variables === [] && $font === null && $scheme === null) {
            return '';
        }
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

        return '(function(d){var v='.json_encode((object) $variables, $flags).',f='.json_encode($font, $flags).',s='.json_encode($scheme, $flags).';'
            .'for(var k in v){d.style.setProperty(k,v[k])}if(f){d.setAttribute("data-sf-font",f)}'
            // The scheme of a visitor without the `sf-theme` cookie: the class now, and again whenever the Framework puts the
            // system's back (it knows no site default yet: Framework order «тема по умолчанию для сайта»).
            .'if(s){window.SF_BOOT_CONFIG=window.SF_BOOT_CONFIG||{};window.SF_BOOT_CONFIG.themeDefault=s;'
            .'var own=function(){return /(?:^|; )sf-theme=(light|dark)/.test(document.cookie)};'
            .'var put=function(){if(!own()){d.classList.remove("theme-light","theme-dark");d.classList.add(s==="dark"?"theme-dark":"theme-light")}};'
            .'put();window.addEventListener("sf-theme-change",function(e){if(e.detail&&e.detail.preference==="system")put()})}'
            .'})(document.documentElement);';
    }
}
