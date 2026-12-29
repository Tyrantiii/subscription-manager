<?php
/**
 * Common subscription services.
 *
 * Each entry gives the name a tile fills in, the logo file under
 * assets/brands, the brand colour and the category to preselect.
 * Logos are from Simple Icons (CC0). The brand names and marks belong to
 * their owners and are used here only to label a subscription.
 *
 * A subscription stores its service name as plain text. The logo is found
 * again from that name, so an old row needs no change to show its icon.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

function brand_catalogue(): array
{
    static $list = null;

    if ($list !== null) {
        return $list;
    }

    $list = [
        ['slug' => 'netflix',       'name' => 'Netflix',        'colour' => '#E50914', 'category' => 'streaming', 'mono' => false, 'aliases' => ['netflix']],
        ['slug' => 'spotify',       'name' => 'Spotify',        'colour' => '#1DB954', 'category' => 'music',     'mono' => false, 'aliases' => ['spotify']],
        ['slug' => 'youtube',       'name' => 'YouTube',        'colour' => '#FF0000', 'category' => 'streaming', 'mono' => false, 'aliases' => ['youtube']],
        ['slug' => 'amazon',        'name' => 'Amazon Prime',   'colour' => '#FF9900', 'category' => 'streaming', 'mono' => false, 'aliases' => ['amazonprime', 'primevideo', 'amazon']],
        ['slug' => 'appletv',       'name' => 'Apple TV+',      'colour' => '#101828', 'category' => 'streaming', 'mono' => true,  'aliases' => ['appletv']],
        ['slug' => 'hbomax',        'name' => 'HBO Max',        'colour' => '#7B2BF9', 'category' => 'streaming', 'mono' => false, 'aliases' => ['hbomax', 'hbo']],
        ['slug' => 'paramountplus', 'name' => 'Paramount+',     'colour' => '#0064FF', 'category' => 'streaming', 'mono' => false, 'aliases' => ['paramountplus', 'paramount']],
        ['slug' => 'crunchyroll',   'name' => 'Crunchyroll',    'colour' => '#F47521', 'category' => 'streaming', 'mono' => false, 'aliases' => ['crunchyroll']],
        ['slug' => 'twitch',        'name' => 'Twitch',         'colour' => '#9146FF', 'category' => 'streaming', 'mono' => false, 'aliases' => ['twitch']],
        ['slug' => 'playstation',   'name' => 'PlayStation',    'colour' => '#0070D1', 'category' => 'other',     'mono' => false, 'aliases' => ['playstation', 'psplus']],
        ['slug' => 'applemusic',    'name' => 'Apple Music',    'colour' => '#FA243C', 'category' => 'music',     'mono' => false, 'aliases' => ['applemusic']],
        ['slug' => 'audible',       'name' => 'Audible',        'colour' => '#F8991C', 'category' => 'music',     'mono' => false, 'aliases' => ['audible']],
        ['slug' => 'chatgpt',       'name' => 'ChatGPT',        'colour' => '#10A37F', 'category' => 'software',  'mono' => false, 'aliases' => ['chatgpt', 'openai']],
        ['slug' => 'microsoft',     'name' => 'Microsoft 365',  'colour' => '#00A4EF', 'category' => 'software',  'mono' => false, 'aliases' => ['microsoft365', 'microsoft', 'office365']],
        ['slug' => 'adobe',         'name' => 'Adobe',          'colour' => '#FA0F00', 'category' => 'software',  'mono' => false, 'aliases' => ['adobe', 'creativecloud']],
        ['slug' => 'slack',         'name' => 'Slack',          'colour' => '#4A154B', 'category' => 'software',  'mono' => false, 'aliases' => ['slack']],
        ['slug' => 'notion',        'name' => 'Notion',         'colour' => '#101828', 'category' => 'software',  'mono' => true,  'aliases' => ['notion']],
        ['slug' => 'figma',         'name' => 'Figma',          'colour' => '#F24E1E', 'category' => 'software',  'mono' => false, 'aliases' => ['figma']],
        ['slug' => 'zoom',          'name' => 'Zoom',           'colour' => '#0B5CFF', 'category' => 'software',  'mono' => false, 'aliases' => ['zoom']],
        ['slug' => 'github',        'name' => 'GitHub',         'colour' => '#101828', 'category' => 'software',  'mono' => true,  'aliases' => ['github']],
        ['slug' => 'trello',        'name' => 'Trello',         'colour' => '#0052CC', 'category' => 'software',  'mono' => false, 'aliases' => ['trello']],
        ['slug' => 'grammarly',     'name' => 'Grammarly',      'colour' => '#15C39A', 'category' => 'software',  'mono' => false, 'aliases' => ['grammarly']],
        ['slug' => '1password',     'name' => '1Password',      'colour' => '#0572EC', 'category' => 'software',  'mono' => false, 'aliases' => ['1password']],
        ['slug' => 'bitwarden',     'name' => 'Bitwarden',      'colour' => '#175DDC', 'category' => 'software',  'mono' => false, 'aliases' => ['bitwarden']],
        ['slug' => 'dropbox',       'name' => 'Dropbox',        'colour' => '#0061FF', 'category' => 'storage',   'mono' => false, 'aliases' => ['dropbox']],
        ['slug' => 'googledrive',   'name' => 'Google Drive',   'colour' => '#4285F4', 'category' => 'storage',   'mono' => false, 'aliases' => ['googledrive']],
        ['slug' => 'icloud',        'name' => 'iCloud',         'colour' => '#3693F3', 'category' => 'storage',   'mono' => false, 'aliases' => ['icloud']],
        ['slug' => 'proton',        'name' => 'Proton',         'colour' => '#6D4AFF', 'category' => 'storage',   'mono' => false, 'aliases' => ['proton']],
        ['slug' => 'strava',        'name' => 'Strava',         'colour' => '#FC4C02', 'category' => 'fitness',   'mono' => false, 'aliases' => ['strava']],
        ['slug' => 'headspace',     'name' => 'Headspace',      'colour' => '#F47D31', 'category' => 'fitness',   'mono' => false, 'aliases' => ['headspace']],
        ['slug' => 'duolingo',      'name' => 'Duolingo',       'colour' => '#58CC02', 'category' => 'education', 'mono' => false, 'aliases' => ['duolingo']],
        ['slug' => 'coursera',      'name' => 'Coursera',       'colour' => '#0056D2', 'category' => 'education', 'mono' => false, 'aliases' => ['coursera']],
        ['slug' => 'udemy',         'name' => 'Udemy',          'colour' => '#A435F0', 'category' => 'education', 'mono' => false, 'aliases' => ['udemy']],
    ];

    return $list;
}

/** Lower case, letters and digits only: "Apple TV+" becomes "appletv". */
function brand_normalise(string $value): string
{
    return (string) preg_replace('/[^a-z0-9]/', '', strtolower($value));
}

/** The brand that matches a service name, or null when it is not a known one. */
function brand_for(?string $name): ?array
{
    $needle = brand_normalise((string) $name);

    if ($needle === '') {
        return null;
    }

    foreach (brand_catalogue() as $brand) {
        foreach ($brand['aliases'] as $alias) {
            if (strlen($alias) >= 4 && str_contains($needle, $alias)) {
                return $brand;
            }
        }
    }

    return null;
}

/**
 * The logo chip for a service name.
 * A known service gets its logo on a tinted chip. Any other name gets the
 * first letter on a neutral chip, so every row looks the same shape.
 */
function brand_logo(?string $name, string $extraClass = ''): string
{
    $brand = brand_for($name);
    $classes = 'brand-logo' . ($extraClass !== '' ? ' ' . $extraClass : '');

    if ($brand !== null) {
        $classes .= $brand['mono'] ? ' is-mono' : '';

        return '<span class="' . e($classes) . '" style="--brand: ' . e($brand['colour']) . '">'
            . '<img src="' . e(url('assets/brands/' . $brand['slug'] . '.svg')) . '"'
            . ' alt="" width="16" height="16" loading="lazy" decoding="async">'
            . '</span>';
    }

    $letter = $name === null || trim($name) === '' ? '?' : strtoupper(mb_substr(trim($name), 0, 1));

    return '<span class="' . e($classes) . ' is-letter"><span aria-hidden="true">' . e($letter) . '</span></span>';
}
