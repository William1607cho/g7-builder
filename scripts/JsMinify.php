<?php

namespace G7BuilderDev;

/**
 * A small, safe pass over the public script — comments out, indentation, trailing spaces and blank lines out.
 * Line breaks stay (no statement is joined to the next, so automatic semicolons work as before) and nothing inside a
 * string, a template literal or a regular expression literal is touched. Deterministic: the same input gives the same
 * bytes, and a second pass changes nothing. Used by build-icons.php on the bundle it writes.
 *
 * A `/` starts a regular expression literal when the code before it cannot end an expression: nothing yet, one of
 * `( , = : [ ! & | ? { } ; + - * % < > ~ ^`, or a keyword that takes an expression (`return`, `typeof`, …).
 *
 * Known limits (none of them occurs in resources/js/main.js today; check when the script changes):
 * - a regular expression literal right after `)`, `]` or a name (`if (x) /a\/\/b/.test(s)`) is read as a division, so a
 *   `//` or `/*` inside it would be taken for a comment;
 * - a string continued on the next line with a backslash loses the leading blanks of that next line.
 */
final class JsMinify
{
    private const REGEX_AFTER = '(,=:[!&|?{};+-*%<>~^';

    private const REGEX_KEYWORDS = ['return', 'typeof', 'instanceof', 'in', 'of', 'new', 'delete', 'void', 'throw', 'case', 'do', 'else', 'yield', 'await'];

    /** Stands for a line break inside a template literal while lines are trimmed (put back at the end) */
    private const KEEP_NL = "\x00";

    public static function strip(string $src): string
    {
        $out = '';
        $n = strlen($src);
        $i = 0;
        // template literal nesting: for each open `${`, the brace depth at which it closes
        $tpl = [];
        $depth = 0;
        $last = '';      // last significant character of code
        $word = '';      // last identifier word of code (for keywords before `/`)

        while ($i < $n) {
            $c = $src[$i];
            $next = $i + 1 < $n ? $src[$i + 1] : '';

            // comments
            if ($c === '/' && $next === '/') {
                $i = ($end = strpos($src, "\n", $i)) === false ? $n : $end;

                continue;
            }
            if ($c === '/' && $next === '*') {
                $i = self::blockComment($src, $i, $out);

                continue;
            }

            // strings
            if ($c === "'" || $c === '"') {
                $i = self::copyLiteral($src, $i, self::skipQuoted($src, $i, $c), $out, $last, $word, $c);

                continue;
            }

            // template literal (and the end of a `${ … }` inside one)
            if ($c === '`' || ($c === '}' && $tpl !== [] && end($tpl) === $depth)) {
                if ($c === '}') {
                    array_pop($tpl);
                }
                $out .= $c;
                $i = self::templatePart($src, $i + 1, $out, $tpl, $depth, $last, $word);

                continue;
            }

            // regular expression literal
            if ($c === '/' && ($last === '' || str_contains(self::REGEX_AFTER, $last) || in_array($word, self::REGEX_KEYWORDS, true))) {
                $i = self::copyLiteral($src, $i, self::regexEnd($src, $i), $out, $last, $word, '/');

                continue;
            }

            self::plain($c, $out, $depth, $last, $word);
            $i++;
        }

        return self::trimLines($out);
    }

    /** Copies a string or regular expression literal [$i, $j) as it is; it counts as `$mark` for what may follow */
    private static function copyLiteral(string $src, int $i, int $j, string &$out, string &$last, string &$word, string $mark): int
    {
        $out .= substr($src, $i, $j - $i);
        $last = $mark;
        $word = '';

        return $j;
    }

    /** One ordinary code character: brace depth, the last significant character and the current word are kept up */
    private static function plain(string $c, string &$out, int &$depth, string &$last, string &$word): void
    {
        if ($c === '{') {
            $depth++;
        } elseif ($c === '}') {
            $depth--;
        }
        if (self::ident($c)) {
            // a word goes on only when the character just before it (not the last significant one) is part of it
            $word = $out !== '' && self::ident($out[strlen($out) - 1]) ? $word.$c : $c;
        } elseif (! ctype_space($c)) {
            $word = '';
        }
        if (! ctype_space($c)) {
            $last = $c;
        }
        $out .= $c;
    }

    /**
     * Skips a block comment starting at $i. Between two code characters it leaves one space; at the start of a line it
     * also drops the blanks after it. Returns the position after the comment.
     */
    private static function blockComment(string $src, int $i, string &$out): int
    {
        $n = strlen($src);
        $end = strpos($src, '*/', $i + 2);
        $i = $end === false ? $n : $end + 2;
        $prev = $out === '' ? "\n" : $out[strlen($out) - 1];
        $after = $i < $n ? $src[$i] : "\n";
        if (! ctype_space($prev) && ! ctype_space($after)) {
            $out .= ' ';
        } elseif (ctype_space($prev)) {
            while ($i < $n && ($src[$i] === ' ' || $src[$i] === "\t")) {
                $i++;
            }
        }

        return $i;
    }

    /**
     * Copies template literal text from $j up to its closing backtick or the next `${` (which opens a nesting level at
     * the current brace depth). Returns the position after what it copied.
     *
     * @param  list<int>  $tpl
     */
    private static function templatePart(string $src, int $j, string &$out, array &$tpl, int $depth, string &$last, string &$word): int
    {
        $n = strlen($src);
        while ($j < $n) {
            $d = $src[$j];
            if ($d === '\\') {
                $out .= substr($src, $j, 2);
                $j += 2;

                continue;
            }
            if ($d === '`') {
                $out .= '`';
                $last = '`';
                $word = '';

                return $j + 1;
            }
            if ($d === '$' && ($src[$j + 1] ?? '') === '{') {
                $out .= '${';
                $tpl[] = $depth;
                $last = '{';
                $word = '';

                return $j + 2;
            }
            // a line break inside a template literal is part of the string: kept as it is (see trimLines())
            $out .= $d === "\n" ? self::KEEP_NL : $d;
            $j++;
        }

        return $j;
    }

    /** End of the regular expression literal starting at $i (flags included) */
    private static function regexEnd(string $src, int $i): int
    {
        $n = strlen($src);
        $j = $i + 1;
        $class = false;
        while ($j < $n) {
            $d = $src[$j];
            if ($d === '\\') {
                $j += 2;

                continue;
            }
            if ($d === '[') {
                $class = true;
            } elseif ($d === ']') {
                $class = false;
            } elseif ($d === '/' && ! $class) {
                $j++;

                break;
            } elseif ($d === "\n") {
                break;
            }
            $j++;
        }
        while ($j < $n && ctype_alpha($src[$j])) {
            $j++;
        }

        return $j;
    }

    /** Trims every line, drops empty ones and puts template literal line breaks back */
    private static function trimLines(string $out): string
    {
        $lines = [];
        foreach (explode("\n", $out) as $line) {
            $line = trim($line, " \t\r");
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return str_replace(self::KEEP_NL, "\n", implode("\n", $lines));
    }

    private static function ident(string $c): bool
    {
        return ctype_alnum($c) || $c === '_' || $c === '$' || ord($c) >= 0x80;
    }

    private static function skipQuoted(string $src, int $i, string $q): int
    {
        $n = strlen($src);
        $j = $i + 1;
        while ($j < $n) {
            if ($src[$j] === '\\') {
                $j += 2;

                continue;
            }
            if ($src[$j] === $q || $src[$j] === "\n") {
                return $j + 1;
            }
            $j++;
        }

        return $n;
    }
}
