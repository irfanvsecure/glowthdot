<?php

namespace App\Support\Retheme;

/**
 * The <div> nesting of an HTML fragment, by byte offsets into the original string, so parts of it
 * can be copied unchanged. Other tags are not parsed; <div> inside comments is ignored.
 */
class DivTree
{
    /**
     * @return array<int, array{open: string, start: int, innerStart: int, innerEnd: int, end: int, inner: string, children: array}>
     */
    public static function parse(string $html): array
    {
        // Comments must not open or close divs
        $masked = preg_replace_callback('/<!--.*?-->/s', fn ($m) => str_repeat(' ', strlen($m[0])), $html);
        preg_match_all('#<div\b[^>]*>|</div\s*>#i', $masked, $m, PREG_OFFSET_CAPTURE);

        $root = ['children' => []];
        $stack = [&$root];
        foreach ($m[0] as [$tag, $offset]) {
            if ($tag[1] !== '/') {
                $node = [
                    'open' => substr($html, $offset, strlen($tag)),
                    'start' => $offset,
                    'innerStart' => $offset + strlen($tag),
                    'children' => [],
                ];
                $parent = &$stack[count($stack) - 1];
                $parent['children'][] = $node;
                $stack[] = &$parent['children'][count($parent['children']) - 1];
                unset($parent);

                continue;
            }
            if (count($stack) === 1) {
                continue; // a stray closing tag
            }
            $node = &$stack[count($stack) - 1];
            $node['innerEnd'] = $offset;
            $node['end'] = $offset + strlen($tag);
            $node['inner'] = substr($html, $node['innerStart'], $offset - $node['innerStart']);
            unset($node);
            array_pop($stack);
        }

        // Unclosed divs run to the end
        while (count($stack) > 1) {
            $node = &$stack[count($stack) - 1];
            $node['innerEnd'] = $node['end'] = strlen($html);
            $node['inner'] = substr($html, $node['innerStart']);
            unset($node);
            array_pop($stack);
        }

        return $root['children'];
    }
}
