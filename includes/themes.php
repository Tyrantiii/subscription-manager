<?php
/**
 * Theme library and wallpaper catalogue.
 *
 * A theme changes colour tokens only. The base data-theme (light or dark)
 * still supplies status colours (ok, warn, danger) and colour-scheme, so
 * the theme name is an extra attribute: data-theme-name="ocean".
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

/** Category order shown on the Settings page. */
function theme_categories(): array
{
    return [
        'minimal', 'dark', 'blue', 'purple', 'green', 'red', 'orange',
        'luxury', 'tech', 'atmospheric', 'earth', 'pastel',
    ];
}

function theme_category_labels(): array
{
    return [
        'minimal'     => 'Minimal & professional',
        'dark'        => 'Dark & AMOLED',
        'blue'        => 'Blue & cyan',
        'purple'      => 'Purple & violet',
        'green'       => 'Green & nature',
        'red'         => 'Red, pink & rose',
        'orange'      => 'Orange & warm',
        'luxury'      => 'Luxury & premium',
        'tech'        => 'Futuristic & technology',
        'atmospheric' => 'Atmospheric & artistic',
        'earth'       => 'Earth & natural materials',
        'pastel'      => 'Pastel',
    ];
}

/**
 * Every theme. Each entry has: label, category, mode and eight colours.
 * The remaining tokens are derived from these in theme_manifest_css().
 */
function theme_catalogue(): array
{
    static $themes = null;
    if ($themes !== null) {
        return $themes;
    }

    $rows = [
        // slug, label, category, mode, bg, surface, surface-2, text, muted, accent, accent-on, border
        ['default', 'Default teal', 'minimal', 'light', '#F6F7F9', '#FFFFFF', '#FCFCFD', '#101828', '#667085', '#0F766E', '#FFFFFF', '#E4E7EC'],
        ['paper', 'Paper', 'minimal', 'light', '#F7F6F3', '#FFFFFF', '#FBFAF8', '#1F2933', '#6B7280', '#334155', '#FFFFFF', '#E5E3DD'],
        ['mono', 'Mono', 'minimal', 'light', '#F5F5F5', '#FFFFFF', '#FAFAFA', '#111111', '#6B6B6B', '#171717', '#FFFFFF', '#E5E5E5'],
        ['sandstone', 'Sandstone', 'minimal', 'light', '#F8F4EE', '#FFFDF9', '#F7F1E8', '#2B2118', '#85715E', '#9A5B2E', '#FFFFFF', '#E7DCCB'],

        ['midnight', 'Midnight', 'dark', 'dark', '#0B0F17', '#121826', '#182032', '#E6EAF2', '#8B95A9', '#3B82F6', '#FFFFFF', '#222C42'],
        ['amoled', 'AMOLED black', 'dark', 'dark', '#000000', '#08090B', '#0E1013', '#F2F4F7', '#8A919C', '#22D3EE', '#04222A', '#1C2027'],
        ['obsidian', 'Obsidian', 'dark', 'dark', '#111111', '#1A1A1A', '#222222', '#F0F0F0', '#9A9A9A', '#F59E0B', '#1C1400', '#2E2E2E'],
        ['slate', 'Slate', 'dark', 'dark', '#0F172A', '#1B2436', '#243049', '#E2E8F0', '#94A3B8', '#38BDF8', '#052033', '#334155'],

        ['ocean', 'Ocean', 'blue', 'light', '#EFF6FB', '#FFFFFF', '#F5FAFD', '#0F2537', '#5B7286', '#0C7BB3', '#FFFFFF', '#D6E6F0'],
        ['sky', 'Sky', 'blue', 'light', '#F0F7FF', '#FFFFFF', '#F7FBFF', '#0C2A4A', '#5E7894', '#1D7AFC', '#FFFFFF', '#D7E7FA'],
        ['cobalt', 'Cobalt', 'blue', 'light', '#F2F4FB', '#FFFFFF', '#F8F9FE', '#141A3D', '#606889', '#2F4BD8', '#FFFFFF', '#DDE2F4'],
        ['arctic', 'Arctic', 'blue', 'light', '#F1F6F8', '#FFFFFF', '#F7FBFC', '#13282F', '#5F7B84', '#0E8C9E', '#FFFFFF', '#D7E6EA'],
        ['teal', 'Teal', 'blue', 'light', '#EDF7F5', '#FFFFFF', '#F5FBFA', '#0E2C29', '#5A7A76', '#0D9488', '#FFFFFF', '#D2E9E6'],
        ['navy', 'Navy night', 'blue', 'dark', '#0A1428', '#12203C', '#192B4D', '#E3ECFA', '#90A3C2', '#5B9DFF', '#06162E', '#253A63'],

        ['violet', 'Violet', 'purple', 'light', '#F5F1FB', '#FFFFFF', '#FAF7FE', '#241340', '#74618F', '#6D3FE0', '#FFFFFF', '#E3D9F4'],
        ['lavender', 'Lavender', 'purple', 'light', '#F6F4FF', '#FFFFFF', '#FAF9FF', '#241C4A', '#726A96', '#7C6CF0', '#FFFFFF', '#E3DEFA'],
        ['amethyst', 'Amethyst', 'purple', 'dark', '#130E1F', '#1D1530', '#271C40', '#ECE6FA', '#A093BD', '#A66BFF', '#150A2A', '#362A54'],
        ['plum', 'Plum', 'purple', 'light', '#F9F2F6', '#FFFFFF', '#FDF8FB', '#33142A', '#855E78', '#A2337A', '#FFFFFF', '#EEDBE6'],

        ['forest', 'Forest', 'green', 'light', '#F1F7F1', '#FFFFFF', '#F7FBF7', '#12291A', '#5C7563', '#1F7A3D', '#FFFFFF', '#D5E7D7'],
        ['mint', 'Mint', 'green', 'light', '#EFFAF5', '#FFFFFF', '#F6FDFA', '#0E2E23', '#5A7D70', '#12A36B', '#FFFFFF', '#D2EEE2'],
        ['emerald', 'Emerald night', 'green', 'dark', '#08140F', '#0F2019', '#152C23', '#E1F2EA', '#8BA89B', '#34D399', '#04261A', '#1F3D31'],
        ['moss', 'Moss', 'green', 'light', '#F5F6EC', '#FFFFFF', '#FAFAF3', '#232A15', '#727A5B', '#5E8C1F', '#FFFFFF', '#E1E6CC'],

        ['crimson', 'Crimson', 'red', 'light', '#FCF1F1', '#FFFFFF', '#FEF7F7', '#34100F', '#8A5F5D', '#C62828', '#FFFFFF', '#F3D9D9'],
        ['rose', 'Rose', 'red', 'light', '#FDF2F5', '#FFFFFF', '#FFF8FA', '#3A1522', '#916173', '#D6336C', '#FFFFFF', '#F7D9E2'],
        ['ruby', 'Ruby night', 'red', 'dark', '#1B0C10', '#271318', '#331A21', '#F7E4E8', '#B18B94', '#FB7185', '#2A0710', '#44242C'],
        ['cherry', 'Cherry', 'red', 'light', '#FDF0F0', '#FFFFFF', '#FFF6F6', '#3B1212', '#8F6464', '#D92D20', '#FFFFFF', '#F6D7D5'],

        ['sunset', 'Sunset', 'orange', 'light', '#FFF4EC', '#FFFFFF', '#FFF9F4', '#3A1D0B', '#8C6A52', '#E8590C', '#FFFFFF', '#F7DFCD'],
        ['amber', 'Amber', 'orange', 'light', '#FFFAEB', '#FFFFFF', '#FFFDF5', '#3A2A07', '#8A7444', '#C77700', '#FFFFFF', '#F3E4BE'],
        ['ember', 'Ember night', 'orange', 'dark', '#170D0A', '#22140F', '#2D1A13', '#F6E7DF', '#B39485', '#FF8A4C', '#2B1004', '#3D251B'],

        ['gold', 'Black gold', 'luxury', 'dark', '#100E0A', '#1A1710', '#242017', '#F3EBD9', '#A89B82', '#D4AF37', '#1A1400', '#35301F'],
        ['luxe', 'Luxe', 'luxury', 'light', '#F6F3EC', '#FFFFFF', '#FBFAF5', '#1F1B12', '#7C7360', '#8A6A1F', '#FFFFFF', '#E6E0D0'],
        ['champagne', 'Champagne', 'luxury', 'light', '#FAF6F0', '#FFFFFF', '#FDFBF8', '#2A2118', '#847564', '#B08968', '#FFFFFF', '#EBE1D5'],
        ['onyx', 'Onyx gold', 'luxury', 'dark', '#0C0C0E', '#151518', '#1D1D22', '#F1EFEA', '#9A968E', '#C9A227', '#1A1400', '#2A2A31'],

        ['cyber', 'Cyber', 'tech', 'dark', '#070B14', '#0E1524', '#131D31', '#DDF6FF', '#7F93AB', '#00E5FF', '#00252B', '#1D2C46'],
        ['neon', 'Neon', 'tech', 'dark', '#0B0616', '#150D26', '#1D1334', '#F1E6FF', '#9B87BC', '#E040FB', '#26002B', '#2E2050'],
        ['matrix', 'Matrix', 'tech', 'dark', '#050A07', '#0B140E', '#101D15', '#DCFFE8', '#7FA891', '#22C55E', '#03210D', '#1A2E20'],
        ['horizon', 'Horizon', 'tech', 'light', '#EEF2F7', '#FFFFFF', '#F6F8FB', '#101B2D', '#5F6F86', '#2563EB', '#FFFFFF', '#D9E1EC'],

        ['aurora', 'Aurora', 'atmospheric', 'dark', '#0A1014', '#111A20', '#17252D', '#E4F3F2', '#8AA5A6', '#5EEAD4', '#042A25', '#21353D'],
        ['dusk', 'Dusk', 'atmospheric', 'dark', '#140F1C', '#1E1729', '#282036', '#EFE7F5', '#A595B5', '#F08A6C', '#2B0E05', '#372C48'],
        ['mist', 'Mist', 'atmospheric', 'light', '#F2F5F7', '#FFFFFF', '#F8FAFB', '#1A242B', '#65757F', '#4F7C8C', '#FFFFFF', '#DCE4E9'],
        ['twilight', 'Twilight', 'atmospheric', 'dark', '#0F1424', '#181F34', '#202942', '#E6E9F5', '#929BB8', '#818CF8', '#0B1030', '#2C3655'],

        ['terracotta', 'Terracotta', 'earth', 'light', '#F9F1EC', '#FFFFFF', '#FCF7F3', '#322019', '#886B5E', '#B4532A', '#FFFFFF', '#EDDCD2'],
        ['olive', 'Olive grove', 'earth', 'light', '#F4F4EC', '#FFFFFF', '#F9F9F3', '#262819', '#74765E', '#6B7F2A', '#FFFFFF', '#E2E2CF'],
        ['clay', 'Clay', 'earth', 'light', '#F6F0EC', '#FFFFFF', '#FBF7F4', '#2E211B', '#846F63', '#A0522D', '#FFFFFF', '#E9DCD4'],
        ['basalt', 'Basalt', 'earth', 'dark', '#121417', '#1B1E22', '#23272C', '#E8EAED', '#9AA1A9', '#E07A5F', '#2B0E06', '#31363C'],

        ['blush', 'Blush', 'pastel', 'light', '#FDF3F6', '#FFFFFF', '#FFF9FB', '#3A2430', '#8E6F7C', '#E07A9E', '#FFFFFF', '#F6DEE6'],
        ['butter', 'Butter', 'pastel', 'light', '#FFFBEF', '#FFFFFF', '#FFFDF7', '#332C14', '#857A55', '#E0A800', '#2B2000', '#F2E7C4'],
        ['powder', 'Powder blue', 'pastel', 'light', '#F1F7FC', '#FFFFFF', '#F8FBFE', '#1B2C3D', '#64788C', '#6FA8DC', '#FFFFFF', '#D9E7F3'],
        ['lilac', 'Lilac', 'pastel', 'light', '#F7F3FC', '#FFFFFF', '#FBF9FE', '#2A1F3D', '#776A8E', '#A78BFA', '#231445', '#E7DDF7'],
    ];

    $themes = [];
    foreach ($rows as $row) {
        $themes[$row[0]] = [
            'slug'       => $row[0],
            'label'      => $row[1],
            'category'   => $row[2],
            'mode'       => $row[3],
            'bg'         => $row[4],
            'surface'    => $row[5],
            'surface-2'  => $row[6],
            'text'       => $row[7],
            'muted'      => $row[8],
            'accent'     => $row[9],
            'accent-on'  => $row[10],
            'border'     => $row[11],
        ];
    }
    return $themes;
}

function theme_exists(string $slug): bool
{
    return isset(theme_catalogue()[$slug]);
}

/** Mode for a theme slug: light or dark. */
function theme_mode_of(string $slug): string
{
    return theme_catalogue()[$slug]['mode'] ?? 'light';
}

/** CSS for one theme, keyed by :root[data-theme-name="..."] */
function theme_css_rule(array $theme): string
{
    $v = static fn (string $name, string $value): string => '--' . $name . ':' . $value . ';';
    $css = ':root[data-theme-name="' . $theme['slug'] . '"]{'
        . $v('bg', $theme['bg'])
        . $v('surface', $theme['surface'])
        . $v('surface-2', $theme['surface-2'])
        . $v('surface-3', 'color-mix(in srgb, ' . $theme['surface-2'] . ' 90%, ' . $theme['text'] . ' 10%)')
        . $v('row-hover', $theme['surface-2'])
        . $v('border', $theme['border'])
        . $v('border-strong', 'color-mix(in srgb, ' . $theme['border'] . ' 72%, ' . $theme['text'] . ' 28%)')
        . $v('border-faint', 'color-mix(in srgb, ' . $theme['border'] . ' 60%, ' . $theme['surface'] . ' 40%)')
        . $v('text', $theme['text'])
        . $v('text-soft', 'color-mix(in srgb, ' . $theme['text'] . ' 80%, ' . $theme['bg'] . ' 20%)')
        . $v('muted', $theme['muted'])
        . $v('accent', $theme['accent'])
        . $v('accent-dark', 'color-mix(in srgb, ' . $theme['accent'] . ' 82%, ' . $theme['text'] . ' 18%)')
        . $v('accent-soft', 'color-mix(in srgb, ' . $theme['accent'] . ' 13%, ' . $theme['surface'] . ' 87%)')
        . $v('accent-on', $theme['accent-on'])
        . $v('input-bg', $theme['surface-2'])
        . $v('unread-bg', 'color-mix(in srgb, ' . $theme['accent'] . ' 8%, ' . $theme['surface'] . ' 92%)')
        . $v('focus-ring', 'color-mix(in srgb, ' . $theme['accent'] . ' 26%, transparent)')
        . 'color-scheme:' . $theme['mode'] . ';';

    // Status colours come with each theme, so a light theme never borrows
    // dark pills (or the other way round) when the display mode differs.
    if ($theme['mode'] === 'light') {
        $css .= $v('ok', $theme['accent'])
            . $v('ok-soft', 'color-mix(in srgb, ' . $theme['accent'] . ' 10%, ' . $theme['surface'] . ')')
            . $v('ok-border', 'color-mix(in srgb, ' . $theme['accent'] . ' 32%, ' . $theme['surface'] . ')')
            . $v('warn', '#B54708') . $v('warn-soft', '#FFFAEB') . $v('warn-border', '#FCE7C5')
            . $v('danger', '#B42318') . $v('danger-soft', '#FEF3F2') . $v('danger-border', '#FBD9D6')
            . $v('placeholder', 'color-mix(in srgb, ' . $theme['muted'] . ' 78%, ' . $theme['surface'] . ')');
    } else {
        $css .= $v('ok', $theme['accent'])
            . $v('ok-soft', 'color-mix(in srgb, ' . $theme['accent'] . ' 20%, ' . $theme['surface'] . ')')
            . $v('ok-border', 'color-mix(in srgb, ' . $theme['accent'] . ' 38%, ' . $theme['surface'] . ')')
            . $v('warn', '#FDB022') . $v('warn-soft', '#2C2210') . $v('warn-border', '#4A3A16')
            . $v('danger', '#FDA29B') . $v('danger-soft', '#2E1616') . $v('danger-border', '#5A2626')
            . $v('placeholder', 'color-mix(in srgb, ' . $theme['muted'] . ' 80%, ' . $theme['surface'] . ')');
    }

    $css .= '}';
    return $css;
}

/* ---------------------------------------------------------------- wallpapers */

/** slug => ['label' => ..., 'mode' => 'light'|'dark', 'css' => gradient] */
function wallpaper_catalogue(): array
{
    return [
        'none'         => ['label' => 'None', 'mode' => 'light', 'css' => 'none'],
        'aurora-mesh'  => ['label' => 'Aurora mesh', 'mode' => 'light', 'css' => 'radial-gradient(900px 600px at 12% 8%, #a7f3d0 0%, transparent 62%), radial-gradient(760px 560px at 88% 16%, #bfdbfe 0%, transparent 62%), linear-gradient(160deg, #f0f9ff, #fdf2f8)'],
        'sunset-glow'  => ['label' => 'Sunset glow', 'mode' => 'light', 'css' => 'linear-gradient(135deg, #ffd6a5 0%, #ff9a9e 45%, #c3aed6 100%)'],
        'ocean-drift'  => ['label' => 'Ocean drift', 'mode' => 'light', 'css' => 'linear-gradient(160deg, #dbeafe 0%, #a5f3fc 50%, #bfdbfe 100%)'],
        'dusk-blend'   => ['label' => 'Dusk blend', 'mode' => 'light', 'css' => 'linear-gradient(150deg, #c7d2fe 0%, #fbcfe8 50%, #fde68a 100%)'],
        'forest-mist'  => ['label' => 'Forest mist', 'mode' => 'light', 'css' => 'linear-gradient(160deg, #dcfce7 0%, #bbf7d0 50%, #a7f3d0 100%)'],
        'peach-soft'   => ['label' => 'Peach soft', 'mode' => 'light', 'css' => 'linear-gradient(160deg, #fff1e6 0%, #ffe4e6 55%, #fef3c7 100%)'],
        'slate-haze'   => ['label' => 'Slate haze', 'mode' => 'light', 'css' => 'linear-gradient(160deg, #e2e8f0 0%, #f8fafc 50%, #cbd5e1 100%)'],
        'ember-night'  => ['label' => 'Ember night', 'mode' => 'dark', 'css' => 'radial-gradient(800px 560px at 80% 10%, #f97316 0%, transparent 60%), linear-gradient(150deg, #1f0b06, #7c2d12 60%, #431407)'],
        'midnight-blue' => ['label' => 'Midnight blue', 'mode' => 'dark', 'css' => 'linear-gradient(160deg, #020617 0%, #0f172a 55%, #1e3a8a 100%)'],
        'neon-fade'    => ['label' => 'Neon fade', 'mode' => 'dark', 'css' => 'linear-gradient(140deg, #0b0616 0%, #4c1d95 55%, #db2777 100%)'],
    ];
}

function wallpaper_exists(string $slug): bool
{
    return isset(wallpaper_catalogue()[$slug]);
}

/** The full <style> block: every theme, every wallpaper, current values. */
function theme_manifest_css(): string
{
    $css = '';
    foreach (theme_catalogue() as $theme) {
        // "default" keeps the base light/dark tokens, so the display mode
        // keeps its full effect on the default theme.
        if ($theme['slug'] === 'default') {
            continue;
        }
        $css .= theme_css_rule($theme);
    }
    $css .= "\nbody::before{content:\"\";position:fixed;inset:-40px;z-index:0;pointer-events:none;background-size:cover;background-position:center;background-repeat:no-repeat;background-image:var(--wp-image,none);opacity:var(--wp-opacity,.35);filter:blur(var(--wp-blur,12px)) brightness(var(--wp-brightness,1)) saturate(var(--wp-saturation,1));}";
    foreach (wallpaper_catalogue() as $slug => $wall) {
        $css .= ':root[data-wallpaper="' . $slug . '"]{--wp-image:' . $wall['css'] . ';}';
    }
    $css .= ':root[data-wallpaper="none"]{--wp-image:none;}';
    $css .= "\n.app-shell{position:relative;z-index:1;}";
    return $css;
}
