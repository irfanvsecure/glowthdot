<?php

namespace App\Support;

/**
 * A conservative JavaScript minifier: drops comments and white space, and nothing else (no renaming).
 * Strings, template literals and regular expressions are copied untouched. A space goes only where two
 * words or operators would otherwise run together. A line break goes only where it could end a
 * statement: lines are joined after a character that cannot end one ({ ( [ , ; = : ? & | and the like)
 * or before one that cannot start one (} ) ] ,), so automatic semicolon insertion works as before.
 */
class JsMinifier
{
    /** Part of the /js/min/ file names: a change here gives every script a new file */
    public const VERSION = 2;

    public function minify(string $js): string
    {
        $out = '';
        $n = strlen($js);
        $i = 0;
        $space = false;      // white space seen since the last character written
        $newline = false;    // a line break seen since the last character written
        $last = '';          // last significant character written (for telling / from a regex)
        $lastWord = '';

        while ($i < $n) {
            $c = $js[$i];
            $next = $js[$i + 1] ?? '';

            // Comments
            if ($c === '/' && $next === '/') {
                while ($i < $n && $js[$i] !== "\n") {
                    $i++;
                }

                continue;
            }
            if ($c === '/' && $next === '*') {
                $end = strpos($js, '*/', $i + 2);
                $comment = substr($js, $i, $end === false ? $n - $i : $end + 2 - $i);
                $i += strlen($comment);
                // A comment that spanned lines still separates statements
                $newline = $newline || str_contains($comment, "\n");
                $space = true;

                continue;
            }

            // Strings and template literals: copy as they are
            if ($c === '"' || $c === "'" || $c === '`') {
                $start = $i++;
                while ($i < $n && $js[$i] !== $c) {
                    if ($js[$i] === '\\') {
                        $i++;
                    } elseif ($c === '`' && $js[$i] === '$' && ($js[$i + 1] ?? '') === '{') {
                        $i = $this->skipTemplateExpression($js, $i + 2);

                        continue;
                    }
                    $i++;
                }
                $i++;
                $this->gap($out, $c, $space, $newline);
                $out .= substr($js, $start, $i - $start);
                $last = $c;
                $lastWord = '';

                continue;
            }

            // Regular expression literals
            if ($c === '/' && $this->regexCanStart($last, $lastWord)) {
                $start = $i++;
                $inClass = false;
                while ($i < $n && $js[$i] !== "\n") {
                    $ch = $js[$i];
                    if ($ch === '\\') {
                        $i += 2;

                        continue;
                    }
                    if ($ch === '[') {
                        $inClass = true;
                    } elseif ($ch === ']') {
                        $inClass = false;
                    } elseif ($ch === '/' && ! $inClass) {
                        break;
                    }
                    $i++;
                }
                $i++;
                while ($i < $n && ctype_alpha($js[$i])) {
                    $i++;
                }
                $this->gap($out, '/', $space, $newline);
                $out .= substr($js, $start, $i - $start);
                $last = '/';
                $lastWord = '';

                continue;
            }

            // Whitespace
            if ($c === "\n" || $c === "\r") {
                $newline = $space = true;
                $i++;

                continue;
            }
            if ($c === ' ' || $c === "\t" || $c === "\f" || $c === "\v") {
                $space = true;
                $i++;

                continue;
            }

            $this->gap($out, $c, $space, $newline);
            $out .= $c;
            $last = $c;
            $lastWord = (ctype_alnum($c) || $c === '_' || $c === '$') ? $lastWord.$c : '';
            $i++;
        }

        return $out === '' ? '' : $out."\n";
    }

    /** What goes between the last character written and $next, after the white space seen since */
    private function gap(string &$out, string $next, bool &$space, bool &$newline): void
    {
        $prev = substr($out, -1);
        if ($prev !== '' && $newline && ! str_contains('{([,;=:?&|<>*%^!~', $prev) && ! str_contains('})],', $next)) {
            $out .= "\n";
        } elseif ($prev !== '' && $space && $this->needsSpace($prev, $next)) {
            $out .= ' ';
        }
        $space = $newline = false;
    }

    /** Whether two characters with white space between them must keep a space */
    private function needsSpace(string $prev, string $next): bool
    {
        $word = fn (string $c) => ctype_alnum($c) || $c === '_' || $c === '$' || ord($c) > 127;
        if ($word($prev) && $word($next)) {
            return true;
        }
        // Characters that would merge into something else: /x/ in y (flags), a / /re/ and a / *b (comments),
        // a + +b, a - -b, 1 .x, a < !--b, a-- > b
        return ($prev === '/' && ($word($next) || $next === '/' || $next === '*'))
            || ($prev === $next && ($prev === '+' || $prev === '-'))
            || ($next === '.' && ctype_digit($prev))
            || ($prev === '<' && $next === '!') || ($prev === '-' && $next === '>');
    }

    /** Index just after the } that closes a ${ … } inside a template literal */
    private function skipTemplateExpression(string $js, int $i): int
    {
        $depth = 1;
        $n = strlen($js);
        while ($i < $n && $depth > 0) {
            $c = $js[$i];
            if ($c === '"' || $c === "'" || $c === '`') {
                $i++;
                while ($i < $n && $js[$i] !== $c) {
                    $i += $js[$i] === '\\' ? 2 : 1;
                }
            } elseif ($c === '{') {
                $depth++;
            } elseif ($c === '}') {
                $depth--;
            }
            $i++;
        }

        return $i;
    }

    private function regexCanStart(string $last, string $lastWord): bool
    {
        if (in_array($lastWord, ['return', 'typeof', 'case', 'do', 'else', 'in', 'of', 'new', 'delete', 'void', 'throw', 'instanceof', 'yield', 'await'], true)) {
            return true;
        }

        return $last === '' || str_contains('(,=:[!&|?{};+-*%<>~^', $last);
    }
}
