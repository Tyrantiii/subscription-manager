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
        // Social
        ['slug' => 'whatsapp',      'name' => 'WhatsApp',       'colour' => '#25D366', 'category' => 'social',    'mono' => false, 'aliases' => ['whatsapp']],
        ['slug' => 'instagram',     'name' => 'Instagram',      'colour' => '#E4405F', 'category' => 'social',    'mono' => false, 'aliases' => ['instagram']],
        ['slug' => 'x',             'name' => 'X (Twitter)',    'colour' => '#111111', 'category' => 'social',    'mono' => true,  'aliases' => ['x', 'twitter']],

        // Gaming
        ['slug' => 'roblox',        'name' => 'Roblox',         'colour' => '#111111', 'category' => 'gaming',    'mono' => true,  'aliases' => ['roblox']],
        ['slug' => 'discord',       'name' => 'Discord Nitro',  'colour' => '#5865F2', 'category' => 'gaming',    'mono' => false, 'aliases' => ['discord', 'discordnitro']],
        ['slug' => 'xbox',          'name' => 'Xbox Game Pass', 'colour' => '#107C10', 'category' => 'gaming',    'mono' => false, 'aliases' => ['xbox', 'xboxgamepass', 'gamepass']],
        ['slug' => 'ea',            'name' => 'EA Play',        'colour' => '#111111', 'category' => 'gaming',    'mono' => true,  'aliases' => ['ea', 'eaplay', 'electronicarts']],
        ['slug' => 'ubisoft',       'name' => 'Ubisoft+',       'colour' => '#111111', 'category' => 'gaming',    'mono' => true,  'aliases' => ['ubisoft']],
        ['slug' => 'nintendoswitch', 'name' => 'Nintendo Switch', 'colour' => '#E60012', 'category' => 'gaming',  'mono' => false, 'aliases' => ['nintendo', 'nintendoswitch']],

        // AI and innovation
        ['slug' => 'claude',        'name' => 'Claude',         'colour' => '#D97757', 'category' => 'ai',        'mono' => false, 'aliases' => ['claude']],
        ['slug' => 'gemini',        'name' => 'Google Gemini',  'colour' => '#8E75B2', 'category' => 'ai',        'mono' => false, 'aliases' => ['gemini', 'googlegemini']],

        // Design and creation
        ['slug' => 'canva',         'name' => 'Canva',          'colour' => '#00C4CC', 'category' => 'design',    'mono' => false, 'aliases' => ['canva']],
        ['slug' => 'freepik',       'name' => 'Freepik',        'colour' => '#1273EB', 'category' => 'design',    'mono' => false, 'aliases' => ['freepik']],
        ['slug' => 'shutterstock',  'name' => 'Shutterstock',   'colour' => '#EE2D24', 'category' => 'design',    'mono' => false, 'aliases' => ['shutterstock']],
        ['slug' => 'copilot',       'name' => 'GitHub Copilot', 'colour' => '#101828', 'category' => 'design',    'mono' => true,  'aliases' => ['copilot', 'githubcopilot']],
        ['slug' => 'autodesk',      'name' => 'Autodesk',       'colour' => '#0696D7', 'category' => 'design',    'mono' => false, 'aliases' => ['autodesk']],
        ['slug' => 'webflow',       'name' => 'Webflow',        'colour' => '#146EF5', 'category' => 'design',    'mono' => false, 'aliases' => ['webflow']],

        // Streaming
        ['slug' => 'hulu',          'name' => 'Hulu',           'colour' => '#1CE783', 'category' => 'streaming', 'mono' => true,  'aliases' => ['hulu']],
        ['slug' => 'showmax',       'name' => 'Showmax',        'colour' => '#E50914', 'category' => 'streaming', 'mono' => true,  'aliases' => ['showmax']],
        ['slug' => 'disneyplus',    'name' => 'Disney+',        'colour' => '#113CCF', 'category' => 'streaming', 'mono' => true,  'aliases' => ['disney', 'disneyplus']],

        // Storage
        ['slug' => 'googleworkspace', 'name' => 'Google Workspace', 'colour' => '#4285F4', 'category' => 'storage', 'mono' => false, 'aliases' => ['googleworkspace', 'workspace']],
        ['slug' => 'mega',          'name' => 'Mega',           'colour' => '#D9272E', 'category' => 'storage',   'mono' => false, 'aliases' => ['mega']],

        // Education
        ['slug' => 'linkedin',      'name' => 'LinkedIn',       'colour' => '#0A66C2', 'category' => 'education', 'mono' => false, 'aliases' => ['linkedin']],

        // VPN and security
        ['slug' => 'nordvpn',       'name' => 'NordVPN',        'colour' => '#4687FF', 'category' => 'vpn',       'mono' => false, 'aliases' => ['nordvpn']],
        ['slug' => 'expressvpn',    'name' => 'ExpressVPN',     'colour' => '#DA3940', 'category' => 'vpn',       'mono' => false, 'aliases' => ['expressvpn']],
        ['slug' => 'protonvpn',     'name' => 'Proton VPN',     'colour' => '#6D4AFF', 'category' => 'vpn',       'mono' => false, 'aliases' => ['protonvpn']],
        ['slug' => 'turbovpn',      'name' => 'Turbo VPN',      'colour' => '#1E88E5', 'category' => 'vpn',       'mono' => true,  'aliases' => ['turbovpn']],

        ['slug' => 'netflix',       'name' => 'Netflix',        'colour' => '#E50914', 'category' => 'streaming', 'mono' => false, 'aliases' => ['netflix']],
        ['slug' => 'spotify',       'name' => 'Spotify',        'colour' => '#1DB954', 'category' => 'music',     'mono' => false, 'aliases' => ['spotify']],
        ['slug' => 'youtube',       'name' => 'YouTube',        'colour' => '#FF0000', 'category' => 'streaming', 'mono' => false, 'aliases' => ['youtube']],
        ['slug' => 'amazon',        'name' => 'Amazon Prime',   'colour' => '#FF9900', 'category' => 'streaming', 'mono' => false, 'aliases' => ['amazonprime', 'primevideo', 'amazon']],
        ['slug' => 'appletv',       'name' => 'Apple TV+',      'colour' => '#101828', 'category' => 'streaming', 'mono' => true,  'aliases' => ['appletv']],
        ['slug' => 'hbomax',        'name' => 'HBO Max',        'colour' => '#7B2BF9', 'category' => 'streaming', 'mono' => false, 'aliases' => ['hbomax', 'hbo']],
        ['slug' => 'paramountplus', 'name' => 'Paramount+',     'colour' => '#0064FF', 'category' => 'streaming', 'mono' => false, 'aliases' => ['paramountplus', 'paramount']],
        ['slug' => 'crunchyroll',   'name' => 'Crunchyroll',    'colour' => '#F47521', 'category' => 'streaming', 'mono' => false, 'aliases' => ['crunchyroll']],
        ['slug' => 'twitch',        'name' => 'Twitch',         'colour' => '#9146FF', 'category' => 'streaming', 'mono' => false, 'aliases' => ['twitch']],
        ['slug' => 'playstation',   'name' => 'PlayStation',    'colour' => '#0070D1', 'category' => 'gaming',    'mono' => false, 'aliases' => ['playstation', 'psplus']],
        ['slug' => 'applemusic',    'name' => 'Apple Music',    'colour' => '#FA243C', 'category' => 'music',     'mono' => false, 'aliases' => ['applemusic']],
        ['slug' => 'audible',       'name' => 'Audible',        'colour' => '#F8991C', 'category' => 'music',     'mono' => false, 'aliases' => ['audible']],
        ['slug' => 'chatgpt',       'name' => 'ChatGPT Plus',   'colour' => '#10A37F', 'category' => 'ai',        'mono' => false, 'aliases' => ['chatgpt', 'chatgptplus', 'openai']],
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
        ['slug' => 'icloud',        'name' => 'iCloud+',        'colour' => '#3693F3', 'category' => 'storage',   'mono' => false, 'aliases' => ['icloud', 'icloudplus']],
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

    // A name that matches an alias exactly wins, so "Proton VPN" is not
    // shown with the plain "Proton" mark.
    foreach (brand_catalogue() as $brand) {
        foreach ($brand['aliases'] as $alias) {
            if ($alias === $needle) {
                return $brand;
            }
        }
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
