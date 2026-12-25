<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * The look of the software: names, browser titles, pictures, two colours and typefaces. An administrator changes it on geckox.net
 * (Catalog, Software, Branding), and it counts at once, without a deploy. config/brand.php holds what it starts with.
 * The logo and colour of a customer's own company are something else and never come from here.
 */
final class Brand
{
    public const PICTURES = ['light', 'dark', 'icon', 'favicon', 'mail', 'app'];

    /** Name for the administrator, family, file in public/brand-fonts. "own" are the typefaces that are built in. */
    public const FONTS = [
        'font' => ['own' => ['Noto Sans Bengali with Anek headings', null, 'noto-sans-bengali-bengali'], 'anek' => ['Anek Bangla', 'Brand Anek Bangla', 'anek-bangla-bengali'], 'baloo' => ['Baloo Da 2', 'Brand Baloo Da', 'baloo-da-2-bengali'], 'serif' => ['Noto Serif Bengali', 'Brand Noto Serif Bengali', 'noto-serif-bengali-bengali']],
        'font_en' => ['own' => ['Outfit', null, 'outfit-latin'], 'inter' => ['Inter', 'Brand Inter', 'inter-latin'], 'source' => ['Source Sans 3', 'Brand Source Sans', 'source-sans-3-latin'], 'atkinson' => ['Atkinson Hyperlegible Next', 'Brand Atkinson', 'atkinson-hyperlegible-next-latin']],
    ];

    private const RANGES = ['font' => 'U+0951-0952,U+0964-0965,U+0980-09FE,U+200C-200D,U+20B9,U+25CC', 'font_en' => 'U+0000-00FF,U+2010-2027,U+2030-205E,U+2190-2193,U+2212'];

    /** What may stand in an SVG. Everything else, scripts and addresses first of all, is a reason to refuse the file. */
    private const TAGS = ['svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'defs', 'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'use', 'symbol', 'title', 'desc', 'text', 'tspan', 'style', 'metadata'];

    /** @return array<string, mixed> what counts now. Pictures are files, not addresses; a title that is null follows the name. */
    public static function now(): array
    {
        // Pages about an error are shown without a database too.
        $kept = rescue(fn () => Cache::rememberForever('brand-look', fn (): array => (array) json_decode((string) DB::table('brand_looks')->where('id', 1)->value('look'), true)), [], false);
        $start = ['name' => config('brand.name'), 'name_en' => config('brand.name_en'), 'title' => null, 'title_en' => null, 'main' => config('brand.main'), 'accent' => config('brand.accent'), 'font' => 'own', 'font_en' => 'own'];

        return ['pictures' => ($kept['pictures'] ?? []) + array_fill_keys(self::PICTURES, null)] + $kept + $start + ['before' => null];
    }

    public static function name(?string $locale = null): string
    {
        return self::now()[($locale ?? app()->getLocale()) === 'en' ? 'name_en' : 'name'];
    }

    /** What the tab of the browser says. The title it starts with belongs to the name it starts with. */
    public static function title(?string $locale = null): string
    {
        $en = ($locale ?? app()->getLocale()) === 'en' ? '_en' : '';
        $now = self::now();

        return $now["title$en"] ?? ($now["name$en"] === config("brand.name$en") ? config("brand.title$en") : $now["name$en"]);
    }

    /** @return array{name: string, name_en: string, title: string, title_en: string, pictures: array<string, ?string>, colours: array<string, string>} for the sign-in and the e-mails of geckox.net */
    public static function face(): array
    {
        $now = self::now();
        $shades = self::shades($now['main'], $now['accent']);

        return ['name' => $now['name'], 'name_en' => $now['name_en'], 'title' => self::title('bn'), 'title_en' => self::title('en'), 'pictures' => array_map(self::url(...), $now['pictures']) + ['mark' => self::markUrl($now)],
            'colours' => ['main' => $now['main'], 'accent' => $now['accent'], 'deep' => $shades['deep'], 'ground' => config('brand.ground'), 'ink' => config('brand.ink')]];
    }

    /** @return array<string, mixed> for the Branding page of the administrator: also what can be chosen, and the look before */
    public static function page(): array
    {
        $now = self::now();
        $of = fn (string $key, callable $what): array => array_map($what, self::FONTS[$key]);
        $name = fn (array $font): string => $font[0];
        $file = fn (array $font): string => self::fontUrl($font[2]);

        return ['title' => $now['title'], 'title_en' => $now['title_en'], 'main' => $now['main'], 'accent' => $now['accent'], 'themes' => config('brand.themes'), 'font' => $now['font'], 'fonts' => $of('font', $name), 'font_en' => $now['font_en'], 'fonts_en' => $of('font_en', $name),
            'font_files' => ['bn' => $of('font', $file), 'en' => $of('font_en', $file)], 'mark' => rtrim(route('home'), '/').'/brand-mark/{main}-{accent}.svg', 'before' => $now['before'] === null ? null : ['name' => $now['before']['name'], 'name_en' => $now['before']['name_en']]] + self::face();
    }

    /** @return array{name: string, light: ?string, dark: ?string, icon: ?string} for the pages. Without a picture they draw the built-in sign. */
    public static function shown(): array
    {
        $p = self::now()['pictures'];

        return ['name' => self::name(), 'light' => self::url($p['light']), 'dark' => self::url($p['dark']), 'icon' => self::url($p['icon'])];
    }

    /** @return array{favicon: string, touch: string, theme: string} */
    public static function head(): array
    {
        $now = self::now();
        $mark = self::markUrl($now);
        $p = array_map(self::url(...), $now['pictures']);
        $drawn = self::changed($now) ? $mark : asset('icon-192.png');

        return ['favicon' => $p['favicon'] ?? $p['icon'] ?? $mark, 'touch' => $p['app'] ?? $p['icon'] ?? $drawn, 'theme' => self::shades($now['main'], $now['accent'])[config('brand.bar')]];
    }

    /** @return array{name: string, short_name: string, background_color: string, theme_color: string, icons?: list<array<string, string>>} what the manifest says. The built-in PNG icons stay while neither the icon nor a colour was changed. */
    public static function manifest(): array
    {
        $now = self::now();
        $icon = self::url($now['pictures']['icon']);
        $app = self::url($now['pictures']['app']);
        $told = ['name' => self::title('bn'), 'short_name' => $now['name'], 'background_color' => config('brand.ground'), 'theme_color' => self::head()['theme']];
        if ($icon === null && $app === null && ! self::changed($now)) {
            return $told;
        }

        return $told + ['icons' => [...($app === null ? [] : [['src' => $app, 'sizes' => '512x512', 'type' => 'image/png']]), ['src' => $icon ?? self::markUrl($now), 'sizes' => 'any', 'type' => str_ends_with((string) $icon, '.png') ? 'image/png' : 'image/svg+xml']]];
    }

    /** What a page adds after its own style sheet. Empty while nothing was changed. */
    public static function css(): string
    {
        $now = self::now();
        $css = '';
        if (self::changed($now)) {
            $shades = self::shades($now['main'], $now['accent']);
            foreach (['light' => 'html:root', 'dark' => 'html:root.dark'] as $theme => $where) {
                $css .= $where.'{'.implode('', array_map(fn (string $name, string $shade): string => "--$name:$shades[$shade];", array_keys(config("brand.css.$theme")), config("brand.css.$theme"))).'}';
            }
        }
        if ([$now['font'], $now['font_en']] !== ['own', 'own']) {
            $family = [];
            foreach (['font_en', 'font'] as $key) {
                [, $family[$key], $file] = self::FONTS[$key][$now[$key]];
                $css .= $family[$key] === null ? '' : "@font-face{font-family:'$family[$key]';src:url('".self::fontUrl($file)."') format('woff2');font-weight:100 900;font-display:swap;unicode-range:".self::RANGES[$key].'}';
            }
            $en = $family['font_en'] ?? 'Outfit Variable';
            $css .= "html:root{--letters:'$en','".($family['font'] ?? 'Noto Sans Bengali Variable')."';--letters-display:'$en','".($family['font'] ?? 'Anek Bangla Variable')."'}";
        }

        return $css;
    }

    /** The built-in sign in any two colours. */
    public static function mark(string $main, string $accent): string
    {
        return strtr((string) file_get_contents(public_path('favicon.svg')), [config('brand.main') => $main, config('brand.accent') => $accent]);
    }

    /**
     * @param  array<string, mixed>  $sent  name, name_en, and of the look what changes; an empty title follows the name
     * @param  array<string, ?string>  $pictures  new ones in base64, null takes one away
     */
    public static function save(array $sent, array $pictures): void
    {
        $now = self::now();
        $new = array_diff_key($now, ['before' => 1]);
        foreach (['name', 'name_en', 'main', 'accent', 'font', 'font_en'] as $key) {
            $new[$key] = trim((string) ($sent[$key] ?? $now[$key]));
        }
        foreach (['title', 'title_en'] as $key) {
            array_key_exists($key, $sent) && $new[$key] = trim((string) $sent[$key]) ?: null;
        }
        [$new['main'], $new['accent']] = [strtoupper($new['main']), strtoupper($new['accent'])];
        $recoloured = [$new['main'], $new['accent']] !== [$now['main'], $now['accent']];
        if ($recoloured && $problem = self::problem($new['main'], $new['accent'])) {
            throw ValidationException::withMessages(['main' => $problem]);
        }
        foreach (array_intersect_key($pictures, array_flip(self::PICTURES)) as $which => $file) {
            $new['pictures'][$which] = $file === null ? null : self::store($which, $file);
        }
        // Mail programs show no SVG: a PNG for a light background serves, else the plain name.
        if (array_key_exists('light', $pictures) && ! isset($pictures['mail'])) {
            $new['pictures']['mail'] = str_ends_with((string) $new['pictures']['light'], '.png') ? $new['pictures']['light'] : null;
        }
        // The icon of a phone was drawn from the icon or the colours before.
        if (! isset($pictures['app']) && ($recoloured || array_key_exists('icon', $pictures))) {
            $new['pictures']['app'] = null;
        }
        self::keep($new + ['before' => array_diff_key($now, ['before' => 1])]);
    }

    /** The present look and the one before change places, so a second time brings the present one back. */
    public static function back(): bool
    {
        $now = self::now();
        if ($now['before'] === null) {
            return false;
        }
        self::keep($now['before'] + ['before' => array_diff_key($now, ['before' => 1])]);

        return true;
    }

    /** Why a pair of colours cannot be read, or null. In English, for the administrator. */
    public static function problem(string $main, string $accent): ?string
    {
        $shades = self::shades($main, $accent);

        return match (true) {
            self::contrast($main, config('brand.sunk')) < 4.5 => 'The main colour is too light: links in it and white letters on it cannot be read. Choose a darker one.',
            min(self::contrast($accent, $shades[config('brand.bar')]), self::contrast($accent, $shades['deep'])) < config('brand.accent_contrast') => 'The supporting colour cannot be read beside the main colour. Choose a lighter one.',
            default => null,
        };
    }

    /** As WCAG counts it: from 1 to 21, and words need 4.5. */
    public static function contrast(string $a, string $b): float
    {
        $light = function (string $colour): float {
            [$r, $g, $b] = array_map(fn (string $p): float => ($c = hexdec($p) / 255) <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, str_split(ltrim($colour, '#'), 2));

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        [$x, $y] = [$light($a), $light($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /** @return array{main: string, accent: string, mid: string, deep: string, wash: string, night: string, night_mid: string, night_wash: string, black: string} every shade the pages use, by day and by night */
    public static function shades(string $main, string $accent): array
    {
        $deep = self::mix($main, '#000000', 45);
        $lighter = function (float $need) use ($main, $deep): string {
            for ($part = 30; $part < 95 && self::contrast(self::mix($main, '#FFFFFF', $part), $deep) < $need; $part += 5);

            return self::mix($main, '#FFFFFF', $part);
        };

        return ['main' => $main, 'accent' => $accent, 'mid' => self::contrast(self::mix($main, '#FFFFFF', 18), '#FFFFFF') >= 4.5 ? self::mix($main, '#FFFFFF', 18) : $main, 'deep' => $deep, 'wash' => self::mix($main, '#FFFFFF', 91),
            'night' => $lighter(7.5), 'night_mid' => $lighter(5), 'night_wash' => self::mix($main, '#0E1512', 62), 'black' => self::mix($main, '#000000', 72)];
    }

    /** @param array<string, mixed> $now */
    private static function changed(array $now): bool
    {
        return [$now['main'], $now['accent']] !== [config('brand.main'), config('brand.accent')];
    }

    /** @param array<string, mixed> $look */
    private static function keep(array $look): void
    {
        DB::table('brand_looks')->updateOrInsert(['id' => 1], ['look' => json_encode($look, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        Cache::forget('brand-look');
    }

    private static function mix(string $a, string $b, int $percent): string
    {
        $parts = fn (string $c): array => array_map(hexdec(...), str_split(ltrim($c, '#'), 2));

        return vsprintf('#%02X%02X%02X', array_map(fn (int $x, int $y): int => intdiv($x * (100 - $percent) + $y * $percent, 100), $parts($a), $parts($b)));
    }

    /** @param array<string, mixed> $now */
    private static function markUrl(array $now): string
    {
        return rtrim(route('home'), '/').'/brand-mark/'.strtolower(ltrim($now['main'], '#').'-'.ltrim($now['accent'], '#')).'.svg';
    }

    private static function fontUrl(string $file): string
    {
        return asset("brand-fonts/$file-wght-normal.woff2");
    }

    private static function url(?string $file): ?string
    {
        return $file === null ? null : rtrim(route('home'), '/')."/brand/$file";
    }

    /** The name of a file is the hash of what is in it, so a browser may keep it for ever. */
    private static function store(string $which, string $base64): string
    {
        $no = fn (string $words) => throw ValidationException::withMessages(["pictures.$which" => $words]);
        $bytes = base64_decode($base64, true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > 2 * 1024 * 1024) {
            $no('A picture may have 2 MB at most.');
        }
        if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            $size = @getimagesizefromstring($bytes);
            if (! $size || $size[0] > 4000 || $size[1] > 4000) {
                $no('This PNG cannot be read, or is larger than 4000 pixels.');
            }
            $type = 'png';
        } else {
            in_array($which, ['mail', 'app'], true) && $no('For e-mails and phones the picture has to be a PNG.');
            self::clean($bytes) || $no('Only a PNG or a plain SVG is taken. This file has parts in it that a logo does not need, such as scripts or addresses.');
            $type = 'svg';
        }
        $file = substr(hash('sha256', $bytes), 0, 40).".$type";
        Storage::disk('local')->put("brand/$file", $bytes);

        return $file;
    }

    private static function clean(string $svg): bool
    {
        if (preg_match('/<!(DOCTYPE|ENTITY)/i', $svg) || preg_match('/<\?(?!xml\s)/i', $svg)) {
            return false;
        }
        $doc = new DOMDocument;
        $was = libxml_use_internal_errors(true);
        $read = $doc->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($was);
        if (! $read || $doc->documentElement?->localName !== 'svg') {
            return false;
        }
        /** @var DOMElement $e */
        foreach ($doc->getElementsByTagName('*') as $e) {
            if (! in_array($e->localName, self::TAGS, true)) {
                // Drawing programs leave notes of their own in "metadata". They are shown nowhere.
                for ($up = $e->parentNode; $up instanceof DOMElement && $up->localName !== 'metadata'; $up = $up->parentNode);
                if (! $up instanceof DOMElement) {
                    return false;
                }
            }
            if ($e->localName === 'style' && preg_match('/@import|url\s*\(\s*["\']?\s*(?!#)|expression|\\\\/i', $e->textContent)) {
                return false;
            }
            foreach ($e->attributes as $a) {
                $address = $a->localName === 'href' && ! str_starts_with(trim($a->value), '#');
                if (str_starts_with(strtolower($a->localName), 'on') || $address || preg_match('/javascript:|url\s*\(\s*["\']?\s*(?!#)/i', $a->value)) {
                    return false;
                }
            }
        }

        return true;
    }
}
