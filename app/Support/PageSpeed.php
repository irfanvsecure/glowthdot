<?php

namespace App\Support;

/**
 * Speeds up the first paint of the pages as they are served: one stylesheet instead of several
 * and an early hero image request. (Fonts and their preloads are in resources/views/layouts/site.blade.php.)
 */
class PageSpeed
{
    private const BUNDLE_DIR = '/css/bundle';

    public function optimize(string $html): string
    {
        $parts = preg_split('#(</head>)#i', $html, 2, PREG_SPLIT_DELIM_CAPTURE);
        if (count($parts) !== 3) {
            return $html;
        }
        [$head, $close, $body] = $parts;

        $head = $this->bundleStyles($head);
        $head = $this->preloadHeroImage($head, $body);
        $body = $this->earlyHeroPhoto($body);

        return $this->dropIndentation($this->minifyScripts($head.$close.$this->classesForInlineVars($body)));
    }

    /**
     * Local scripts are served minified from /js/min/ (App\Support\JsMinifier): same code, no comments
     * or indentation. The name holds the source's path and modification time, so an edit gets a new file.
     */
    private function minifyScripts(string $html): string
    {
        return preg_replace_callback(
            "#(<script\b[^>]*\bsrc=)(['\"])(/js/(?!min/)[^'\"?]+\.js)(?:\?[^'\"]*)?\\2#i",
            function ($m) {
                $file = public_path($m[3]);
                if (! is_file($file)) {
                    return $m[0];
                }
                // /js/pages/home.js -> /js/min/pages/home.<hash>.js
                $url = '/js/min/'.substr($m[3], 4, -3).'.'.substr(md5($m[3].'@'.filemtime($file).'@'.JsMinifier::VERSION), 0, 12).'.js';
                $target = public_path($url);
                if (! is_file($target)) {
                    $js = (new JsMinifier)->minify((string) file_get_contents($file));
                    if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
                        return $m[0];
                    }
                    $tmp = $target.'.'.getmypid().'.tmp';
                    if (@file_put_contents($tmp, $js) === false || ! @rename($tmp, $target)) {
                        return $m[0];
                    }
                }

                return $m[1].$m[2].$url.$m[2];
            },
            $html
        ) ?? $html;
    }

    /**
     * Line breaks plus indentation between tags become a single line break: the page renders the same
     * (a line break is white space, like the tabs were), with less markup. <pre>, <textarea>, <script>
     * and <style> are left exactly as they are.
     */
    private function dropIndentation(string $html): string
    {
        $parts = preg_split('#(<(pre|textarea|script|style)\b.*?</\2>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }
        $out = '';
        for ($i = 0, $n = count($parts); $i < $n; $i++) {
            if ($i % 3 === 0) {
                $out .= preg_replace('/[ \t]*\r?\n\s*/', "\n", $parts[$i]) ?? $parts[$i];
            } elseif ($i % 3 === 1) {
                $out .= $parts[$i];
            }
            // $i % 3 === 2 is the captured tag name, already part of the block above
        }

        return $out;
    }

    /**
     * Early hints go right after the viewport meta, ahead of every stylesheet and script.
     */
    private function addEarly(string $head, string $tags): string
    {
        $result = preg_replace('#<meta[^>]*name=["\']viewport["\'][^>]*>#i', '$0'.$tags, $head, 1, $count);

        return $count ? $result : preg_replace('#<head\b[^>]*>#i', '$0'.$tags, $head, 1);
    }

    /**
     * Every local stylesheet and inline <style> in <head> goes into one file, in document order,
     * so the cascade is unchanged. The file name is a hash of the inputs, so browsers can keep
     * it for a year and an edited snapshot or stylesheet gets a new name.
     */
    private function bundleStyles(string $head): string
    {
        $pattern = "#<link\b(?=[^>]*\brel=['\"]stylesheet['\"])[^>]*>|<style\b[^>]*>.*?</style>#is";
        if (! preg_match_all($pattern, $head, $tags, PREG_OFFSET_CAPTURE)) {
            return $head;
        }

        $items = [];
        foreach ($tags[0] as [$tag, $offset]) {
            if (stripos($tag, '<style') === 0) {
                if (preg_match('#\bmedia=["\']([^"\']+)#i', $tag, $media) && strtolower($media[1]) !== 'all') {
                    continue;
                }
                $items[] = ['tag' => $tag, 'offset' => $offset, 'css' => preg_replace('#^<style\b[^>]*>|</style>$#i', '', $tag)];

                continue;
            }

            if (! preg_match("#\bhref=['\"]([^'\"]+)['\"]#i", $tag, $href)) {
                continue;
            }
            $path = parse_url(html_entity_decode($href[1]), PHP_URL_PATH);
            $file = $path ? public_path($path) : '';
            // Leave external and missing stylesheets where they are
            if (preg_match('#^(?:https?:)?//#i', $href[1]) || ! str_ends_with((string) $path, '.css') || ! is_file($file)) {
                continue;
            }
            preg_match("#\bmedia=['\"]([^'\"]+)['\"]#i", $tag, $media);
            $media = trim($media[1] ?? 'all');
            if (in_array(strtolower($media), ['print', 'none'], true)) {
                continue;
            }

            $items[] = ['tag' => $tag, 'offset' => $offset, 'file' => $file, 'path' => $path, 'media' => $media];
        }

        if (count($items) < 2) {
            return $head;
        }

        $key = '';
        foreach ($items as $item) {
            $key .= isset($item['file']) ? $item['path'].'@'.filemtime($item['file']).'|'.$item['media'] : md5($item['css']);
            $key .= "\n";
        }
        $url = self::BUNDLE_DIR.'/'.substr(md5($key), 0, 16).'.css';

        if (! is_file(public_path($url)) && ! $this->writeBundle(public_path($url), $items)) {
            return $head;
        }

        // Remove from the end so earlier offsets stay valid; the bundle takes the first tag's place
        foreach (array_reverse($items) as $i => $item) {
            $isFirst = $i === count($items) - 1;
            $replacement = $isFirst ? "<link rel='stylesheet' id='glowth-bundle-css' href='".$url."' media='all' />" : '';
            $head = substr_replace($head, $replacement, $item['offset'], strlen($item['tag']));
        }

        return $head;
    }

    private function writeBundle(string $target, array $items): bool
    {
        $css = '';
        foreach ($items as $item) {
            if (! isset($item['file'])) {
                $css .= $item['css']."\n";

                continue;
            }

            $part = $this->absoluteCssUrls((string) file_get_contents($item['file']), dirname($item['path']));
            // @charset is only valid at the very start of a file
            $part = preg_replace('#@charset\s+[^;]+;#i', '', $part) ?? $part;
            $css .= '/* '.$item['path']." */\n";
            $css .= strtolower($item['media']) === 'all' ? $part : '@media '.$item['media'].'{'.$part.'}';
            $css .= "\n";
        }

        $css = $this->minifyCss($css);

        if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
            return false;
        }
        // Write then rename, so a visitor never gets a half-written file
        $tmp = $target.'.'.getmypid().'.tmp';

        return @file_put_contents($tmp, $css) !== false && @rename($tmp, $target);
    }

    /**
     * A conservative CSS minifier for the bundle: comments (but the file markers), line breaks, indentation and the spaces
     * around { } ; , > and ~ go, and the last ; before }. Strings and url() values are kept as they are.
     * Spaces next to : are left alone, because in a selector ("a :hover") they change the meaning.
     */
    public function minifyCss(string $css): string
    {
        $keep = [];
        $css = preg_replace_callback(
            '#"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'|url\(\s*[^)\'"\n]*\)#',
            function ($m) use (&$keep) {
                $keep[] = $m[0];

                return "\x00".(count($keep) - 1)."\x00";
            },
            $css
        ) ?? $css;
        // comments go, except the short "/* /css/file.css */" markers that say where each part came from
        $css = preg_replace('#/\*(?! /[^*\s]+\.css \*/).*?\*/#s', '', $css) ?? $css;
        $css = preg_replace('#\s+#', ' ', $css) ?? $css;
        $css = preg_replace('#\s*([{};,>~])\s*#', '$1', $css) ?? $css;
        $css = str_replace(';}', '}', $css);
        $css = preg_replace_callback("#\x00(\d+)\x00#", fn ($m) => $keep[(int) $m[1]], $css) ?? $css;

        return trim($css)."\n";
    }

    /**
     * Card grids carry their column count as style="--n:5"; a class (gt-n-5, in theme.css) does the
     * same without an inline style. Only that exact attribute is changed.
     */
    private function classesForInlineVars(string $html): string
    {
        return preg_replace_callback(
            '#<([a-z][a-z0-9]*)\b([^>]*?)\sstyle="--n:\s*(\d{1,2});?"([^>]*)>#i',
            function ($m) {
                $attrs = $m[2].$m[4];
                $class = 'gt-n-'.(int) $m[3];
                if (preg_match('#\sclass="([^"]*)"#', $attrs)) {
                    $attrs = preg_replace('#\sclass="([^"]*)"#', ' class="$1 '.$class.'"', $attrs, 1);
                } else {
                    $attrs .= ' class="'.$class.'"';
                }

                return '<'.$m[1].$attrs.'>';
            },
            $html
        ) ?? $html;
    }

    /**
     * Relative url() values in a stylesheet point next to the original file; the bundle lives elsewhere.
     */
    private function absoluteCssUrls(string $css, string $dir): string
    {
        return preg_replace_callback(
            '#url\(\s*([\'"]?)(?!data:|https?:|//|/|\#)([^\'")]+)\1\s*\)#i',
            function ($m) use ($dir) {
                $segments = [];
                foreach (explode('/', trim($dir, '/').'/'.$m[2]) as $segment) {
                    if ($segment === '..') {
                        array_pop($segments);
                    } elseif ($segment !== '.' && $segment !== '') {
                        $segments[] = $segment;
                    }
                }

                return 'url('.$m[1].'/'.implode('/', $segments).$m[1].')';
            },
            $css
        ) ?? $css;
    }

    /**
     * The home hero's first photo is in the page itself, where theme.js would put it (.gh-bg), instead of waiting
     * for the scripts: it is the largest thing on the first screen (LCP). theme.js removes it once its own slideshow
     * is in place.
     */
    private function earlyHeroPhoto(string $body): string
    {
        if (! preg_match('#<(?:section|div)\b[^>]*\bid="bg"[^>]*\sdata-slideshow="\[&quot;([^&]+)&quot;[^>]*>#', $body, $m, PREG_OFFSET_CAPTURE)) {
            return $body;
        }
        $url = str_replace('\/', '/', $m[1][0]);
        if (! preg_match('#^/[\w./-]+\.(?:jpe?g|png|webp)$#i', $url)) {
            return $body;
        }
        $at = $m[0][1] + strlen($m[0][0]);
        return substr($body, 0, $at)
            .'<div class="gh-bg gh-bg--early" aria-hidden="true"><div class="slideshow__slide is-on"><img src="'.$url.'" alt="" fetchpriority="high"></div></div>'
            .substr($body, $at);
    }

    /**
     * The hero slideshow image is the largest paint, but the browser only finds it once
     * public/js/site.js builds the slideshow from data-slideshow. Ask for it straight away.
     */
    private function preloadHeroImage(string $head, string $body): string
    {
        if (! preg_match('#\sdata-slideshow="\[&quot;([^&]+)&quot;#', $body, $m)) {
            return $head;
        }
        $url = str_replace('\/', '/', $m[1]);
        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return $head;
        }

        return $this->addEarly($head, '<link rel="preload" href="'.htmlspecialchars($url).'" as="image" fetchpriority="high">');
    }
}
