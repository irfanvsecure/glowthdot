<?php

namespace App\Support;

/**
 * Wraps each emoji in the page text in <span class="emoji">, sized like the 1em emoji images the
 * pages were designed with (public/css/site.css), so a phone's or PC's own emoji font cannot widen
 * a line and move the layout. Text symbols (→ ★ ✓ ✗) are not emoji here and stay as they are.
 *
 * Emoji used as interface icons (the top bar's gift, list ticks, padlocks, pins, calendars, the audit
 * form's choices...) become one family of line icons (inline SVG, 24px grid, coloured by CSS). Emoji
 * inside the chat and social mock-ups (faces, hearts, flags) are what people really type: they stay.
 */
class Emoji
{
    private const PATTERN = '/(?:\p{Regional_Indicator}{2}|(?:\p{Emoji_Presentation}|\p{Extended_Pictographic}\x{FE0F})\x{FE0F}?(?:\x{200D}\p{Extended_Pictographic}\x{FE0F}?)*)/u';

    public function wrap(string $html): string
    {
        $start = stripos($html, '<body');
        if ($start === false) {
            return $html;
        }

        // Text between tags only; nothing inside scripts, styles, form fields or attributes
        $parts = preg_split('#(<script\b.*?</script>|<style\b.*?</style>|<textarea\b.*?</textarea>|<[^>]+>)#is', substr($html, $start), -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0 && $part !== '' && preg_match('/[^\x00-\x7F]/', $part)) {
                $parts[$i] = preg_replace_callback(self::PATTERN, fn ($m) => self::render($m[0]), $part) ?? $part;
            }
        }

        return substr($html, 0, $start).implode('', $parts);
    }

    private static function render(string $emoji): string
    {
        $key = str_replace("\u{FE0F}", '', $emoji);
        $icon = self::ICONS[$key] ?? null;
        if ($icon === null) {
            return '<span class="emoji">'.$emoji.'</span>';
        }
        [$name, $svg] = $icon;

        return '<span class="emoji emoji--ic emoji--'.$name.'" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false">'.$svg.'</svg></span>';
    }

    /** Emoji (without variation selector) => [name, SVG body] */
    private const ICONS = [
        "\u{1F381}" => ['gift', '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/>'],
        "\u{2705}" => ['check', '<circle cx="12" cy="12" r="10"/><path d="m8 12.5 2.8 2.8L16.5 9.5"/>'],
        "\u{1F512}" => ['lock', '<rect x="4" y="11" width="16" height="11" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4M12 15.5v2"/>'],
        "\u{26A1}" => ['zap', '<path d="M13 2 4 14h8l-1 8 9-12h-8l1-8z"/>'],
        "\u{1F511}" => ['key', '<circle cx="7.5" cy="15.5" r="4.5"/><path d="m10.7 12.3 9.8-9.8M16 7l3 3M18.5 4.5l2.5 2.5"/>'],
        "\u{1F4D1}" => ['list', '<path d="M9 6h12M9 12h12M9 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>'],
        "\u{1F4AC}" => ['chat', '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22z"/><path d="M8 12h.01M12 12h.01M16 12h.01"/>'],
        "\u{1F4CD}" => ['pin', '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>'],
        "\u{1F4C5}" => ['calendar', '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/>'],
        "\u{1F558}" => ['clock', '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>'],
        "\u{23F0}" => ['clock', '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2M5 3 2 6M22 6l-3-3"/>'],
        "\u{1F4B8}" => ['money', '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>'],
        "\u{1F4CB}" => ['clipboard', '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2M12 11h4M12 16h4M8 11h.01M8 16h.01"/>'],
        "\u{1F446}" => ['pointer', '<path d="M9 11V4.5a1.5 1.5 0 0 1 3 0V11m0-1.5a1.5 1.5 0 0 1 3 0V11m0-.5a1.5 1.5 0 0 1 3 0v3.5a7 7 0 0 1-7 7h-1a6 6 0 0 1-4.6-2.2L3.6 16a1.6 1.6 0 0 1 2.4-2L9 16.5"/>'],
        "\u{1F486}\u{200D}\u{2640}" => ['sparkle', '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.7 1.8 1.8.7-1.8.7L19 20l-.7-1.8-1.8-.7 1.8-.7z"/>'],
        "\u{2728}" => ['sparkle', '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.7 1.8 1.8.7-1.8.7L19 20l-.7-1.8-1.8-.7 1.8-.7z"/>'],
        "\u{1F4E6}" => ['box', '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>'],
        "\u{1F487}" => ['scissors', '<circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M20 4 8.1 15.9M14.5 14.5 20 20M8.1 8.1 12 12"/>'],
        "\u{1F489}" => ['syringe', '<path d="m18 2 4 4M17 7l3-3M19 9 8.7 19.3a2.4 2.4 0 0 1-3.4 0l-.6-.6a2.4 2.4 0 0 1 0-3.4L15 5M9 11l4 4M5 19l-3 3M14 4l6 6"/>'],
        "\u{1F488}" => ['barber', '<path d="M9 3h6M9 21h6"/><rect x="8" y="5" width="8" height="14" rx="2"/><path d="m8 10 8-4M8 15l8-4M9.5 19l6.5-3.3"/>'],
        "\u{1F485}" => ['polish', '<rect x="10" y="2" width="4" height="6" rx="1"/><path d="M8 10a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-4a2 2 0 0 1-2-2zM8 14h8"/>'],
        "\u{1F3E2}" => ['building', '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/>'],
        "\u{1F50D}" => ['search', '<circle cx="11" cy="11" r="7.5"/><path d="m21 21-4.6-4.6"/>'],
        "\u{1F3AF}" => ['target', '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>'],
        "\u{1F5A5}" => ['monitor', '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>'],
        "\u{1F916}" => ['bot', '<rect x="3" y="10" width="18" height="11" rx="3"/><circle cx="12" cy="5" r="2"/><path d="M12 7v3M9 15h.01M15 15h.01M1 15v2M23 15v2"/>'],
        "\u{1F914}" => ['help', '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/>'],
        "\u{2B50}" => ['star', '<path d="M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5-4.8-4.6 6.6-.9z"/>'],
        "\u{1F525}" => ['flame', '<path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.4-.5-2-1-3-1.1-2.1-.2-4 2-6 .5 2.5 2 4.9 4 6.5s3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.2.4-2.3 1-3.4.4 1.5 1.3 2.9 2.5 2.9z"/>'],
        "\u{1FA91}" => ['chair', '<path d="M19 9V6a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v3"/><path d="M3 16a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-5a2 2 0 0 0-4 0v2H7v-2a2 2 0 0 0-4 0zM5 18v2M19 18v2"/>'],
        "\u{1F6AB}" => ['ban', '<circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/>'],
        "\u{1F4B0}" => ['money', '<circle cx="8" cy="8" r="6"/><path d="M18.1 10.4A6 6 0 1 1 10.3 18M7 6h1v4M16.7 13.9l.7.7-2.8 2.8"/>'],
        "\u{1F4F1}" => ['phone', '<rect x="5" y="2" width="14" height="20" rx="2.5"/><path d="M11 18h2"/>'],
    ];
}
