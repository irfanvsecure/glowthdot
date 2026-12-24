<?php

namespace App\Support\Retheme;

/**
 * A page's own stylesheets (its widgets: calculators, mock-ups, tables) in the theme's colours and fonts:
 * the old violet and lime become the theme's pinks, Space Grotesk and Inter become Playfair Display and Lato.
 * The original files stay as they are, so site:retheme --restore can go back to them.
 */
class Retint
{
    /** Where the copies are written, under public/ */
    public const DIR = '/css/pages/gt/';

    /** Written at the top of each copy: a copy from an older version of this map is written again */
    private const STAMP = '/* retint 5: theme colours, see App\\Support\\Retheme\\Retint */';

    /** @var array<string, string> regex => replacement, case-insensitive */
    private const MAP = [
        // violet (the second colour of the old pink-to-violet gradient) becomes the deep pink
        '/#7c3aed\b/i' => '#c9195f',
        '/#7345ff\b/i' => '#c9195f',
        '/#a78bfa\b/i' => '#ff8fb8',
        '/rgba\(\s*124\s*,\s*58\s*,\s*237\s*,/i' => 'rgba(201,25,95,',
        '/rgba\(\s*115\s*,\s*69\s*,\s*255\s*,/i' => 'rgba(201,25,95,',
        // the old pink becomes the theme's text and button pink (AA with white text)
        '/#ff2e7e\b/i' => '#d81b60',
        '/rgba\(\s*255\s*,\s*46\s*,\s*126\s*,/i' => 'rgba(238,45,122,',
        // table ticks and crosses, darker so they pass AA on white
        '/#00a651\b/i' => '#008542',
        '/#e23b5b\b/i' => '#c62848',
        // WhatsApp buttons: white text needs a darker green (5.4:1; #128c43 is only 4.3:1)
        '/#1faf55\b/i' => '#0f7a3a',
        // the light muted grey of small notes ("Source: …") becomes the theme's muted grey (5.3:1 on white)
        '/#8a8287\b/i' => '#6f686d',
        // round 2 re-test: text colours of the widgets that fail AA, each a darker shade of itself
        '/#(?:0ba05f|1fa95c)\b/i' => '#087a48',
        '/#d23f63\b/i' => '#c62848',
        '/#7a7a7a\b/i' => '#6b6b6b',
        '/#ff6b6b\b/i' => '#d93a3a',
        '/#8a8494\b/i' => '#5f5a66',
        '/#f59e0b\b/i' => '#b45309',
        // lime accents become the soft pink
        '/#c6f432\b/i' => '#ff8fb8',
        '/#a8ff00\b/i' => '#ff8fb8',
        '/rgba\(\s*198\s*,\s*244\s*,\s*50\s*,/i' => 'rgba(255,143,184,',
        // fonts
        // unquoted, so it also fits inside a style='…' attribute
        '/([\'"]?)Space Grotesk\1/i' => 'Playfair Display',
        '/(font-family:\s*)([\'"]?)Inter\2\b/i' => '$1Lato',
        '/(font-family:\s*)var\(--disp\)/i' => '$1Playfair Display,Georgia,serif',
        '/(font-family:\s*)var\(--body\)/i' => '$1Lato,system-ui,sans-serif',
    ];

    public static function css(string $css): string
    {
        $css = preg_replace(array_keys(self::MAP), array_values(self::MAP), $css);
        // No readable text under 12px (round 2 re-test): 7–11.9px sizes become 12px; 0–6px are layout tricks
        $css = preg_replace_callback('/(font-size:\s*)(\d*\.?\d+)px/i', fn ($m) => (float) $m[2] >= 7 && (float) $m[2] < 12 ? $m[1].'12px' : $m[0], $css);
        $css = preg_replace_callback('/(\bfont:[^;{}"\']*?\s)(\d*\.?\d+)px/i', fn ($m) => (float) $m[2] >= 7 && (float) $m[2] < 12 ? $m[1].'12px' : $m[0], $css);
        $css = preg_replace_callback('/(font-size:\s*)(\d*\.?\d+)rem/i', fn ($m) => (float) $m[2] >= 0.45 && (float) $m[2] < 0.75 ? $m[1].'.75rem' : $m[0], $css);

        // Any other strong violet or lime: by its hue
        return preg_replace_callback('/#([0-9a-fA-F]{6})\b/', fn ($m) => self::hue($m[1]) ?? $m[0], $css);
    }

    /** The theme colour for a violet or lime hex colour, null for any other */
    private static function hue(string $hex): ?string
    {
        [$r, $g, $b] = array_map(fn ($c) => hexdec($c) / 255, str_split($hex, 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        if ($max - $min < 0.35) {
            return null;
        }
        $d = $max - $min;
        $h = match ($max) {
            $r => 60 * fmod(($g - $b) / $d, 6),
            $g => 60 * (($b - $r) / $d + 2),
            default => 60 * (($r - $g) / $d + 4),
        };
        $h = $h < 0 ? $h + 360 : $h;
        $light = ($max + $min) / 2;
        if ($h >= 245 && $h <= 300) {
            return $light > 0.62 ? '#ff8fb8' : '#c9195f';
        }
        if ($h >= 55 && $h <= 110) {
            return $light > 0.4 ? '#ff8fb8' : '#7a1240';
        }

        return null;
    }

    /** The colours and fonts of a section's markup: only its style attributes and <style> blocks change */
    public static function html(string $html): string
    {
        $html = preg_replace_callback('#(<style\b[^>]*>)(.*?)(</style>)#is', fn ($m) => $m[1].self::css($m[2]).$m[3], $html);

        return preg_replace_callback('#(\sstyle=)(["\'])(.*?)\2#is', fn ($m) => $m[1].$m[2].self::css($m[3]).$m[2], $html);
    }

    /**
     * The themed copy of a page's stylesheet (/css/pages/x.css or /css/x.css → /css/pages/gt/x.css), written
     * when missing or older than the original. The site's own stylesheets are not in a page's list.
     */
    public static function copy(string $href): string
    {
        if (! preg_match('#^/css/(?:pages/)?([\w-]+\.css)$#', $href, $m)) {
            return $href;
        }
        $from = public_path(ltrim($href, '/'));
        if (! is_file($from)) {
            return $href;
        }
        $to = public_path(ltrim(self::DIR, '/').$m[1]);
        if (! is_file($to) || filemtime($to) < filemtime($from) || ! str_starts_with((string) file_get_contents($to, false, null, 0, strlen(self::STAMP)), self::STAMP)) {
            @mkdir(dirname($to), 0775, true);
            file_put_contents($to, self::STAMP."\n".self::css(file_get_contents($from)));
        }

        return self::DIR.$m[1];
    }
}
