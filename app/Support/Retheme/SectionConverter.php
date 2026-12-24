<?php

namespace App\Support\Retheme;

/**
 * Rewrites one section's page-builder markup (x-element / k-xxxx / c-con / w-*) into the theme's
 * own markup (gt-*), keeping every word, link, heading level, id and image as it was.
 *
 * Only <div> nesting is parsed (DivTree); everything inside a widget that is not rebuilt here
 * (forms, tabs, accordions, counters, custom HTML blocks, post grids) is copied byte for byte,
 * so the scripts that drive those widgets (public/js/site.js, the pages' own scripts) keep working.
 *
 * Styles: public/css/theme.css.
 */
class SectionConverter
{
    /** Widgets copied as they are, inside <div class="gt-raw gt-raw--{name}"> */
    private const RAW = ['html', 'form', 'tabs', 'accordion', 'n-accordion', 'n-tabs', 'counter', 'posts', 'n-carousel'];

    /** Classes of the page builder that mean nothing once converted */
    private const DROP_CLASS = '/^(x-|c-|w-|k-|e-|w$|v2-sec|v2-)/';

    private string $src = '';

    /** @var array<string, string> page-builder id (k-xxxxxxx) => background image the old stylesheet gave it */
    private array $backgrounds = [];

    /** Background images set in a page-builder stylesheet, by element id */
    public static function backgroundsFrom(string $css): array
    {
        preg_match_all('/\\.(k-[0-9a-f]{7,8})[^{,]*\\{[^}]*background-image:\\s*url\\(["\']?([^"\')]+)["\']?\\)/', $css, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [$_, $id, $url]) {
            $out[$id] ??= $url;
        }

        return $out;
    }

    /** @var array<string, true> page-builder ids the old stylesheet gave a dark background */
    private array $dark = [];

    /** Page-builder ids and classes with a dark background in a page's stylesheet */
    public static function darkFrom(string $css): array
    {
        // A background colour, or a background whose last colour (the base under any gradients) is dark
        preg_match_all('/\\.([a-zA-Z][\\w-]*)(?::not\\([^)]*\\))?\\{[^}]*?background(?:-color)?:\\s*([^;}]*)/', $css, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [$_, $id, $value]) {
            if (str_contains($value, 'url(') || ! preg_match_all('/#([0-9a-fA-F]{6})\\b/', $value, $hexes)) {
                continue;
            }
            [$r, $g, $b] = array_map('hexdec', str_split(end($hexes[1]), 2));
            if ((0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255 < 0.3) {
                $out[$id] = true;
            }
        }

        return $out;
    }

    /** @var array<string, string> page-builder id => row | column | grid, as the old stylesheet laid it out on desktop */
    private array $direction = [];

    /** How each container laid out its children on desktop (rules inside @media blocks are left out) */
    public static function directionsFrom(string $css): array
    {
        $css = preg_replace('/@media[^{]*\\{(?:[^{}]*\\{[^{}]*\\})*[^{}]*\\}/', '', $css) ?? $css;
        preg_match_all('/\\.(k-[0-9a-f]{7,8})\\{([^}]*)\\}/', $css, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [$_, $id, $body]) {
            if (isset($out[$id])) {
                continue;
            }
            if (str_contains($body, '--display:grid')) {
                $out[$id] = 'grid';
            } elseif (preg_match('/--flex-direction:(row-reverse|row|column)/', $body, $d)) {
                $out[$id] = $d[1];
            }
        }

        return $out;
    }

    public function withBackgrounds(array $images, array $dark = [], array $direction = []): static
    {
        $this->backgrounds = $images;
        $this->dark = $dark;
        $this->direction = $direction;

        return $this;
    }

    /** row, column or grid for a container whose stylesheet said so; null when it did not */
    private function directionOf(array $node): ?string
    {
        // Older markup: a section's columns sit side by side, a column's widgets stack
        if (in_array('x-section', $this->classes($node), true)) {
            return 'row';
        }
        if (in_array('x-column', $this->classes($node), true)) {
            return 'column';
        }
        foreach ($this->classes($node) as $c) {
            if (isset($this->direction[$c])) {
                return $this->direction[$c];
            }
        }
        if (in_array('c-grid', $this->classes($node), true)) {
            return 'grid';
        }

        return $this->direction ? 'column' : null;
    }

    /** Whether the section has a top-level page-builder container to convert */
    public static function applies(string $html): bool
    {
        return str_contains($html, 'x-element') && (str_contains($html, 'c-con') || str_contains($html, 'class="x-section')) || self::isBlocks($html);
    }

    /** A plain article (legal pages): a title header, or a column of paragraphs and headings */
    private static function isBlocks(string $html): bool
    {
        return preg_match('#^\s*<(header class="entry-header|div class="h-blocks-layout)#', $html) === 1;
    }

    private function blocks(string $html): string
    {
        if (preg_match('#^\s*<header class="entry-header[^"]*">\s*<h1[^>]*>(.*?)</h1>\s*</header>\s*$#s', $html, $m)) {
            return '<section class="gt-sec gt-sec--hero gt-sec--title">'."\n".'<div class="gt-wrap">'."\n"
                .'<h1 class="gt-h1">'.trim($m[1]).'</h1>'."\n</div>\n</section>\n";
        }
        if (preg_match('#^\s*<div class="h-blocks-layout[^"]*"\s*>(.*)</div>\s*$#s', $html, $m)) {
            $inner = preg_replace('# class="p-block-(paragraph|heading|list)"#', '', $m[1]);

            return '<section class="gt-sec gt-sec--prose">'."\n".'<div class="gt-wrap">'."\n"
                .'<div class="gt-text gt-prose">'.trim($inner).'</div>'."\n</div>\n</section>\n";
        }

        return $html;
    }

    /**
     * @param  int  $index  the section's place on the page (0 = first), for the hero and the backgrounds
     */
    public function convert(string $html, int $index): string
    {
        if (! self::applies($html)) {
            return $html;
        }
        if (self::isBlocks($html)) {
            return $this->blocks($html);
        }
        $html = $this->oldSections($html);
        $this->src = $html;
        $roots = DivTree::parse($html);

        $out = '';
        $pos = 0;
        foreach ($roots as $node) {
            $out .= $this->between($pos, $node['start']);
            $out .= $this->isContainer($node) ? $this->section($node, $index) : $this->widgetOrRaw($node);
            $pos = $node['end'];
        }
        $out .= $this->between($pos, strlen($html));

        return trim($out)."\n";
    }

    /**
     * The builder's older layout (<section class="x-section"> > x-container > x-column > w-wrap)
     * read as the newer one: the section a top container, columns child containers, the rest see-through.
     */
    private function oldSections(string $html): string
    {
        if (! str_contains($html, 'x-section')) {
            return $html;
        }
        // Only the x-section tags become divs: a <section> inside an HTML widget keeps its own closing tag
        $stack = [];
        $html = preg_replace_callback('#<section\b([^>]*)>|</section\s*>#i', function ($m) use (&$stack) {
            if ($m[0][1] === '/') {
                return array_pop($stack) ? '</div>' : $m[0];
            }
            if (preg_match('#^\s+class="(x-section\b[^"]*)"(.*)$#s', $m[1], $c)) {
                $stack[] = true;

                return '<div class="'.$c[1].' c-con c-parent"'.$c[2].'>';
            }
            $stack[] = false;

            return $m[0];
        }, $html);
        $html = preg_replace('#<div class="(x-container\b[^"]*)"#', '<div class="$1 c-con-inner"', $html);
        $html = preg_replace('#<div class="(w-wrap\b[^"]*)"#', '<div class="$1 c-con-inner"', $html);

        return preg_replace('#<div class="(x-column\b[^"]*)"#', '<div class="$1 c-con c-child"', $html);
    }

    // ----- Sections and containers -----

    private function section(array $node, int $index): string
    {
        $classes = ['gt-sec'];
        $inner = $this->containerBody($node);
        if (str_contains($inner, '<h1')) {
            $classes[] = 'gt-sec--hero';
        }
        $legacy = $this->classes($node);
        if (array_intersect($legacy, ['v2-sec--dark']) || array_intersect($legacy, array_keys($this->dark))) {
            $classes[] = 'gt-sec--ink';
        }
        $classes = array_merge($classes, $this->keptClasses($node));

        $attrs = $this->keptAttrs($node, ['id', 'data-slideshow', 'data-slide-ms', 'data-one']);

        return '<section class="'.implode(' ', array_unique($classes)).'"'.$attrs.'>'."\n"
            .'<div class="gt-wrap">'."\n".$inner."\n</div>\n</section>";
    }

    /** A container's children: widgets as they come, runs of two or more containers as a grid */
    private function containerBody(array $node): string
    {
        $items = $this->children($node);
        $out = [];
        $run = [];
        $buttons = [];
        // Boxes the old layout put one under the other stay that way
        $vertical = $this->directionOf($node) === 'column';
        $reverse = $this->directionOf($node) === 'row-reverse';

        $flushRun = function () use (&$run, &$out, $vertical, $reverse) {
            if (! $run) {
                return;
            }
            if (count($run) === 1 || $vertical && $this->groupOfAll($run) === null) {
                foreach ($run as $r) {
                    $out[] = $this->stack($r);
                }
            } else {
                $out[] = $this->grid($run, $reverse);
            }
            $run = [];
        };
        $flushButtons = function () use (&$buttons, &$out) {
            if (! $buttons) {
                return;
            }
            // Buttons without a link are a mock-up's chat bubbles
            $chat = ! array_filter($buttons, fn ($b) => preg_match('#<a\b[^>]*\shref=#', $b['inner']) === 1);
            $html = '';
            foreach ($buttons as $i => $b) {
                $html .= $chat ? $this->bubble($b) : $this->button($b, $i === 0 ? 'primary' : 'ghost');
            }
            if ($chat && count($buttons) === 1) {
                $html = '<span class="gt-badge">'.strip_tags($html, '<b><strong><em><i><span>').'</span>';
            }
            $out[] = $chat && count($buttons) > 1 ? '<div class="gt-chat">'.$html.'</div>' : '<div class="gt-actions">'.$html.'</div>';
            $buttons = [];
        };

        foreach ($items as $item) {
            if (is_string($item)) {
                if (trim($item) !== '') {
                    $flushRun();
                    $flushButtons();
                    $out[] = trim($item);
                }

                continue;
            }
            if ($this->isContainer($item)) {
                $flushButtons();
                // A container holding only buttons is a button row
                $kids = array_filter($this->children($item), fn ($k) => ! is_string($k) || trim($k) !== '');
                if ($kids && ! array_filter($kids, fn ($k) => is_string($k) || $this->widgetName($k) !== 'button')) {
                    $flushRun();
                    $buttons = array_values($kids);
                    $flushButtons();

                    continue;
                }
                $run[] = $item;

                continue;
            }
            $flushRun();
            if ($this->widgetName($item) === 'button') {
                $buttons[] = $item;

                continue;
            }
            $flushButtons();
            $out[] = $this->widgetOrRaw($item, $items);
        }
        $flushRun();
        $flushButtons();

        return implode("\n", $out);
    }

    private function stack(array $node): string
    {
        $classes = array_merge(['gt-stack'], $this->keptClasses($node));
        // A small row of widgets (icon, words, tag) stays a row
        if (str_starts_with((string) $this->directionOf($node), 'row') && ! array_filter($node['children'], fn ($c) => $this->isContainer($c))) {
            $classes[] = 'gt-row';
        }
        $attrs = $this->keptAttrs($node, ['id', 'data-slideshow', 'data-slide-ms', 'data-one']);

        return '<div class="'.implode(' ', $classes).'"'.$attrs.'>'."\n".$this->containerBody($node)."\n</div>";
    }

    /**
     * The containers a cell holds when it is only a group of boxes (directly or through one wrapper);
     * null when it has content of its own.
     *
     * @return array<int, array>|null
     */
    private function groupOf(array $cell): ?array
    {
        $kids = array_values(array_filter($this->children($cell), fn ($k) => ! is_string($k) || trim($k) !== ''));
        if (count($kids) === 1 && ! is_string($kids[0]) && $this->isContainer($kids[0])) {
            return $this->groupOf($kids[0]);
        }
        if (count($kids) < 2 || array_filter($kids, fn ($k) => is_string($k) || ! $this->isContainer($k))) {
            return null;
        }
        // Each box must be a card of its own (a title in it), not part of one card (its icon, its text)
        if (array_filter($kids, fn ($k) => ! str_contains($k['inner'], 'w-heading') && ! str_contains($k['inner'], 'w-icon-box'))) {
            return null;
        }

        return $kids;
    }

    /** @return array<int, array>|null every cell's group of cards, when each cell is one */
    private function groupOfAll(array $cells): ?array
    {
        $groups = array_map(fn ($c) => $this->groupOf($c), $cells);

        return in_array(null, $groups, true) ? null : $groups;
    }

    /** @param  array<int, array>  $cells */
    private function grid(array $cells, bool $reverse = false): string
    {
        // Groups of cards side by side (3 groups of 3): one grid of all the cards
        $groups = array_map(fn ($c) => $this->groupOf($c), $cells);
        if (! in_array(null, $groups, true)) {
            $cells = array_merge(...$groups);
        }
        $n = count($cells);
        if ($this->isLine($cells)) {
            return $this->line($cells);
        }
        $titled = array_filter($cells, fn ($c) => preg_match('#<h[12]\b#', $c['inner']) === 1);
        $cards = ! $titled && ($n >= 3 || ! array_filter($cells, fn ($c) => $this->isHeavy($c)));
        $kind = $cards ? 'gt-grid--cards' : 'gt-grid--split';
        $html = '';
        foreach ($cells as $cell) {
            $classes = array_merge(['gt-cell'], $this->keptClasses($cell));
            $attrs = $this->keptAttrs($cell, ['id', 'data-one']);
            $html .= '<div class="'.implode(' ', $classes).'"'.$attrs.'>'."\n".$this->containerBody($cell)."\n</div>\n";
        }

        $kind .= $reverse && ! $cards ? ' gt-grid--rev' : '';

        return '<div class="gt-grid '.$kind.'" style="--n:'.min($n, 6).'">'."\n".$html.'</div>';
    }

    /**
     * Bits of short text side by side, one of them an avatar (a mock-up's row: avatar, name, badge): one line, not cards
     *
     * @param  array<int, array>  $cells
     */
    private function isLine(array $cells): bool
    {
        // A row of a mock-up starts with an avatar: a star, a letter or two
        $lengths = array_map(fn ($c) => mb_strlen(trim(html_entity_decode(strip_tags($c['inner'])))), $cells);
        if (min($lengths) > 3) {
            return false;
        }
        foreach ($cells as $cell) {
            preg_match_all('#class="[^"]*\bw w-([a-z-]+)#', $cell['inner'], $w);
            if (! $w[1] || array_diff($w[1], ['text-editor']) || mb_strlen(trim(strip_tags($cell['inner']))) > 160) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<int, array>  $cells */
    private function line(array $cells): string
    {
        $lengths = array_map(fn ($c) => mb_strlen(trim(strip_tags($c['inner']))), $cells);
        $longest = array_search(max($lengths), $lengths, true);
        $html = '';
        foreach ($cells as $i => $cell) {
            $classes = array_merge(['gt-cell'], $i === $longest ? ['gt-cell--grow'] : [], $this->keptClasses($cell));
            $attrs = $this->keptAttrs($cell, ['id', 'data-one']);
            $html .= '<div class="'.implode(' ', $classes).'"'.$attrs.'>'."\n".$this->containerBody($cell)."\n</div>\n";
        }

        return '<div class="gt-line">'."\n".$html.'</div>';
    }

    /** A column with an image, a custom block or a lot of text: a side-by-side column, not a card */
    private function isHeavy(array $node): bool
    {
        $inner = $node['inner'];

        return str_contains($inner, 'w-image') || str_contains($inner, 'w-html') || str_contains($inner, 'w-form')
            || str_contains($inner, 'c-con-full c-flex c-con c-child') && substr_count($inner, 'c-child') > 2
            || strlen(strip_tags($inner)) > 700;
    }

    // ----- Widgets -----

    /** @param  array<int, mixed>  $siblings */
    private function widgetOrRaw(array $node, array $siblings = []): string
    {
        $name = $this->widgetName($node);

        return match (true) {
            $name === 'heading' => $this->heading($node, $siblings),
            $name === 'text-editor' => $this->text($node),
            $name === 'button' => '<div class="gt-actions">'.$this->button($node, 'primary').'</div>',
            $name === 'icon-box' => $this->iconBox($node),
            $name === 'icon-list' => $this->iconList($node),
            $name === 'image' => '<figure class="gt-media">'.trim($node['inner']).'</figure>',
            $name === 'n-carousel' => $this->carousel($node),
            $name !== null => $this->raw($node, $name),
            $this->isContainer($node) => $this->stack($node),
            default => $this->slice($node),
        };
    }

    /** @param  array<int, mixed>  $siblings */
    private function heading(array $node, array $siblings): string
    {
        if (! preg_match('#^\s*<(h[1-6]|p|span|div)\b([^>]*)>(.*)</\1>\s*$#s', $node['inner'], $m)) {
            return $this->raw($node, 'heading');
        }
        [$_, $tag, $attrs, $content] = $m;
        $content = $this->cleanInline(trim($content));
        $cls = $this->attr($attrs, 'class');
        $id = $this->attr($attrs, 'id') ?? $this->attr($node['open'], 'id');
        $idAttr = $id !== null ? ' id="'.$id.'"' : '';

        if ($tag[0] === 'h') {
            $class = match ($tag) {
                'h1' => 'gt-h1',
                'h2' => 'gt-h2',
                default => 'gt-h3',
            };
            // A small h5/h6 line over the section's title is its kicker (the tag stays)
            if (in_array($tag, ['h5', 'h6'], true) && mb_strlen(trim(strip_tags($content))) < 70 && $this->nextIsBigHeading($node, $siblings)) {
                $class = 'gt-kicker';
            }

            return "<{$tag} class=\"{$class}\"{$idAttr}>{$content}</{$tag}>";
        }

        $text = trim(strip_tags($content));
        $kicker = str_contains((string) $cls, 'v2-kicker')
            || (mb_strlen($text) < 70 && $this->nextIsBigHeading($node, $siblings));
        $class = $kicker ? 'gt-kicker' : (str_contains((string) $cls, 'v2-sublabel') ? 'gt-sublabel' : 'gt-tt');
        $block = preg_match('#<(div|p|ul|ol|h[1-6]|table)\b#i', $content) === 1;
        $tag = $block ? 'div' : 'p';

        return "<{$tag} class=\"{$class}\"{$idAttr}>{$content}</{$tag}>";
    }

    /** @param  array<int, mixed>  $siblings */
    private function nextIsBigHeading(array $node, array $siblings): bool
    {
        $seen = false;
        foreach ($siblings as $s) {
            if (is_string($s)) {
                continue;
            }
            if ($seen) {
                return $this->widgetName($s) === 'heading' && preg_match('#^\s*<h[12]\b#', $s['inner']) === 1;
            }
            $seen = $s['start'] === $node['start'];
        }

        return false;
    }

    private function text(array $node): string
    {
        $inner = trim($node['inner']);
        if ($inner === '') {
            return '';
        }
        if (! preg_match('#^<(p|ul|ol|h[1-6]|div|table|figure|blockquote|dl)\b#i', $inner)) {
            $inner = '<p>'.$inner.'</p>';
        }

        return '<div class="gt-text">'.$this->cleanInline($inner).'</div>';
    }

    private function button(array $node, string $variant): string
    {
        if (! preg_match('#<a\b([^>]*)>(.*?)</a>#s', $node['inner'], $m)) {
            return $this->slice($node);
        }
        [$_, $attrs, $body] = $m;
        $label = preg_match('#class="x-button-text"[^>]*>(.*?)</span>#s', $body, $t) ? trim($t[1]) : trim(strip_tags($body));
        $keep = '';
        foreach (['href', 'target', 'rel', 'id', 'aria-label', 'download', 'title'] as $a) {
            $v = $this->attr($attrs, $a);
            if ($v !== null) {
                $keep .= ' '.$a.'="'.$v.'"';
            }
        }
        $legacy = $this->classes($node);
        if (array_intersect($legacy, ['btn-lime', 'btn-grad', 'btn-grads'])) {
            $variant = 'primary';
        }

        return '<a class="gt-btn gt-btn--'.$variant.'"'.$keep.'><span>'.$label.'</span></a>';
    }

    private function bubble(array $node): string
    {
        $label = preg_match('#class="x-button-text"[^>]*>(.*?)</span>#s', $node['inner'], $t) ? trim($t[1]) : trim(strip_tags($node['inner']));

        return '<p class="gt-bubble">'.$label.'</p>';
    }

    private function iconBox(array $node): string
    {
        $inner = $node['inner'];
        $icon = preg_match('#<svg\b.*?</svg>#s', $inner, $s) ? $s[0] : '';
        $title = '';
        if (preg_match('#<(h[1-6]|p|div|span)\s+class="x-icon-box-title"[^>]*>(.*?)</\1>#s', $inner, $t)) {
            $tag = $t[1] === 'div' || $t[1] === 'span' ? 'p' : $t[1];
            $title = "<{$tag} class=\"gt-ibox__t\">".$this->cleanInline(trim($this->unwrapSpan($t[2])))."</{$tag}>";
        }
        $desc = preg_match('#<p\s+class="x-icon-box-description"[^>]*>(.*?)</p>#s', $inner, $d)
            ? '<div class="gt-ibox__d">'.$this->cleanInline(trim($d[1])).'</div>' : '';
        $ic = $icon !== '' ? '<span class="gt-ibox__ic" aria-hidden="true">'.$icon.'</span>' : '';
        $body = $ic.'<div class="gt-ibox__body">'.$title.$desc.'</div>';

        // The whole box is a link (glowth-card-link)
        if (preg_match('#<a\s+class="glowth-card-link"\s+href="([^"]*)"#', $inner, $l)) {
            return '<a class="gt-ibox gt-ibox--link" href="'.$l[1].'">'.$body.'</a>';
        }
        // Only the icon was a link: the title carries it instead
        if (preg_match('#class="x-icon-box-icon">\s*<a\s+href="([^"]*)"#', $inner, $l) && $title !== '' && ! str_contains($title, '<a ')) {
            $body = $ic.'<div class="gt-ibox__body">'
                .preg_replace('#^(<[^>]+>)(.*)(</[^>]+>)$#s', '$1<a href="'.$l[1].'">$2</a>$3', $title).$desc.'</div>';
        }

        return '<div class="gt-ibox">'.$body.'</div>';
    }

    /** "<span >Phone</span>" around a title: the text alone. Links stay. */
    private function unwrapSpan(string $html): string
    {
        return preg_replace('#^\s*<span\s*>\s*(.*?)\s*</span>\s*$#s', '$1', $html) ?? $html;
    }

    private function iconList(array $node): string
    {
        preg_match_all('#<li\b[^>]*>(.*?)</li>#s', $node['inner'], $m);
        $inline = in_array('x-icon-list--layout-inline', $this->classes($node), true);
        $items = '';
        foreach ($m[1] as $li) {
            $icon = preg_match('#<svg\b.*?</svg>#s', $li, $s) ? '<span class="gt-list__ic" aria-hidden="true">'.$s[0].'</span>' : '';
            $text = preg_match('#class="x-icon-list-text"[^>]*>(.*?)</span>\s*(?:</a>\s*)?$#s', trim($li), $t)
                ? trim($t[1]) : trim(strip_tags($li, '<b><strong><em><i><a>'));
            if (preg_match('#<a\b([^>]*)>#', $li, $a)) {
                $text = '<a'.$a[1].'>'.$text.'</a>';
            }
            $items .= '<li>'.$icon.'<span>'.$this->cleanInline($text).'</span></li>';
        }
        $class = 'gt-list'.($inline ? ' gt-list--inline' : '');

        return '<ul class="'.$class.'">'.$items.'</ul>';
    }

    /** A slider of containers (the old home hero): its slides' content, one after the other */
    private function carousel(array $node): string
    {
        $out = [];
        $walk = function (array $n) use (&$walk, &$out) {
            foreach ($n['children'] as $c) {
                if (in_array('swiper-slide', $this->classes($c), true)) {
                    $out[] = $this->containerBody($c);
                } else {
                    $walk($c);
                }
            }
        };
        $walk($node);

        return implode("\n", $out);
    }

    private function raw(array $node, string $name): string
    {
        $classes = array_merge(['gt-raw', 'gt-raw--'.$name], $this->keptClasses($node));
        $attrs = $this->keptAttrs($node, ['id', 'data-one']);

        return '<div class="'.implode(' ', array_unique($classes)).'"'.$attrs.'>'.trim($node['inner']).'</div>';
    }

    // ----- Helpers -----

    /** Colour spans the editor left in headings become the theme's highlight */
    private function cleanInline(string $html): string
    {
        return preg_replace('#<span\s+style="color:\s*[^"]*"\s*>#i', '<span class="hl">', $html) ?? $html;
    }

    /** @return array<int, array|string> child nodes and the text between them; c-con-inner is see-through */
    private function children(array $node): array
    {
        $items = [];
        $pos = $node['innerStart'];
        foreach ($node['children'] as $child) {
            $items[] = substr($this->src, $pos, $child['start'] - $pos);
            if (in_array('c-con-inner', $this->classes($child), true)) {
                array_push($items, ...$this->children($child));
            } else {
                $items[] = $child;
            }
            $pos = $child['end'];
        }
        $items[] = substr($this->src, $pos, $node['innerEnd'] - $pos);

        return $items;
    }

    private function isContainer(array $node): bool
    {
        return in_array('c-con', $this->classes($node), true);
    }

    private function widgetName(array $node): ?string
    {
        foreach ($this->classes($node) as $c) {
            if (preg_match('/^w-([a-z-]+)$/', $c, $m) && $m[1] !== 'mobile__width-inherit' && ! str_starts_with($m[1], 'mobile') && $m[1] !== 'container') {
                $cls = $this->classes($node);
                if (in_array('w', $cls, true)) {
                    return $m[1];
                }
            }
        }

        return null;
    }

    /** @return string[] */
    private function classes(array $node): array
    {
        return preg_split('/\s+/', trim((string) $this->attr($node['open'], 'class')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** @return string[] the node's own classes that are not the page builder's (heroo, gl-fix, bg …) */
    private function keptClasses(array $node): array
    {
        $all = $this->classes($node);
        $kept = array_values(array_filter($all, fn ($c) => ! preg_match(self::DROP_CLASS, $c)));
        if (array_intersect($all, array_keys($this->backgrounds))) {
            $kept[] = 'gt-has-bg';
        }
        if (! in_array('c-parent', $all, true) && array_intersect($all, array_keys($this->dark))) {
            $kept[] = 'gt-dark';
        }

        return $kept;
    }

    /** @param  string[]  $names */
    private function keptAttrs(array $node, array $names): string
    {
        $out = '';
        foreach ($this->classes($node) as $c) {
            if (isset($this->backgrounds[$c])) {
                $out .= ' style="--bg:url(\''.$this->backgrounds[$c].'\')"';
                break;
            }
        }
        foreach ($names as $n) {
            $v = $this->attr($node['open'], $n);
            if ($v === null) {
                continue;
            }
            $out .= $v === '' ? ' '.$n : ' '.$n.'="'.$v.'"';
        }

        return $out;
    }

    /** An attribute's raw (still escaped) value from an opening tag; '' for a bare attribute */
    private function attr(string $tag, string $name): ?string
    {
        if (preg_match('/\s'.preg_quote($name, '/').'\s*=\s*"([^"]*)"/i', $tag, $m)) {
            return $m[1];
        }
        if (preg_match("/\s".preg_quote($name, '/')."\s*=\s*'([^']*)'/i", $tag, $m)) {
            return $m[1];
        }
        if (preg_match('/\s'.preg_quote($name, '/').'(?=[\s>\/])/i', $tag)) {
            return '';
        }

        return null;
    }

    private function between(int $from, int $to): string
    {
        $s = substr($this->src, $from, $to - $from);

        return trim($s) === '' ? '' : $s;
    }

    private function slice(array $node): string
    {
        return substr($this->src, $node['start'], $node['end'] - $node['start']);
    }
}
