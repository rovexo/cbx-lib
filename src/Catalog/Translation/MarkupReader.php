<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

/**
 * Takes a stored text apart for translation (MarkupText says how).
 *
 * A store replaces this class with `CbxCustom\Catalog\Translation\MarkupReader`, for instance to keep an element
 * of its own from being translated (KEPT) or to have another attribute translated (READ_ATTRIBUTES).
 */
class MarkupReader
{
    /** Tags that stand inside a sentence. Any other tag ends the piece. */
    protected const INLINE = ['a', 'abbr', 'b', 'bdi', 'bdo', 'big', 'br', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'font', 'i', 'img',
        'ins', 'kbd', 'label', 'mark', 'q', 's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'tt', 'u', 'var', 'wbr'];

    protected const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

    /** Elements that are kept with everything in them */
    protected const KEPT = ['script', 'style', 'pre', 'code', 'kbd', 'samp', 'textarea', 'svg', 'math', 'template', 'iframe', 'object', 'noscript'];

    /** Attributes people read */
    protected const READ_ATTRIBUTES = ['alt', 'title', 'aria-label', 'placeholder', 'summary'];

    protected const TAG = '</?[A-Za-z][^\s/>]*(?:"[^"]*"|\'[^\']*\'|[^"\'>])*>';

    protected const TOKEN = '~<!--.*?-->|<!\[CDATA\[.*?\]\]>|<[!?][^>]*>|' . self::TAG . '~s';

    public function read(string $text): MarkupText
    {
        if (!\preg_match(self::TOKEN, $text) && !\preg_match('/&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);/i', $text)) {
            return $this->readPlain($text);
        }

        $tokens = $this->tokenize($text);
        $parts = [];
        $pieces = [];
        $run = [];

        $ends = $this->findEnds($tokens);

        foreach ($tokens as $index => $token) {
            if ($ends[$index]) {
                $this->addRun($run, $parts, $pieces);
                $run = [];
                $parts[] = $this->readTag($token['text'], $pieces);
            } else {
                $run[] = $token;
            }
        }

        $this->addRun($run, $parts, $pieces);

        return new MarkupText($parts, $pieces);
    }

    protected function readPlain(string $text): MarkupText
    {
        if (!$this->hasWords($text)) {
            return new MarkupText([$text], []);
        }

        [$before, $words, $after] = $this->splitSpace($text);

        return new MarkupText([$before, 1, $after], [1 => new MarkupPiece($words)]);
    }

    /**
     * @return list<array{text: string, tag: string, kind: string}> kind: words, open, close, void, kept
     */
    protected function tokenize(string $text): array
    {
        $tokens = [];
        $offset = 0;
        $length = \strlen($text);

        while ($offset < $length) {
            if (!\preg_match(self::TOKEN, $text, $match, \PREG_OFFSET_CAPTURE, $offset)) {
                $tokens[] = ['text' => \substr($text, $offset), 'tag' => '', 'kind' => 'words'];
                break;
            }

            [$markup, $start] = $match[0];

            if ($start > $offset) {
                $tokens[] = ['text' => \substr($text, $offset, $start - $offset), 'tag' => '', 'kind' => 'words'];
            }

            $offset = $start + \strlen($markup);

            if (!\preg_match('~^<(/?)([A-Za-z][^\s/>]*)~', $markup, $name)) {
                $tokens[] = ['text' => $markup, 'tag' => '', 'kind' => 'kept'];
                continue;
            }

            $tag = \strtolower($name[2]);

            if ($name[1] !== '') {
                $tokens[] = ['text' => $markup, 'tag' => $tag, 'kind' => 'close'];
            } elseif (\in_array($tag, static::VOID, true) || \str_ends_with($markup, '/>')) {
                $tokens[] = ['text' => $markup, 'tag' => $tag, 'kind' => 'void'];
            } elseif ($this->isKept($tag, $markup)) {
                $end = $this->findEnd($text, $tag, $offset);
                $tokens[] = ['text' => \substr($text, $start, $end - $start), 'tag' => $tag, 'kind' => 'kept'];
                $offset = $end;
            } else {
                $tokens[] = ['text' => $markup, 'tag' => $tag, 'kind' => 'open'];
            }
        }

        return $tokens;
    }

    protected function isKept(string $tag, string $markup): bool
    {
        return \in_array($tag, static::KEPT, true)
            || (bool) \preg_match('~\stranslate\s*=\s*["\']?no\b|\sclass\s*=\s*["\'][^"\']*\bnotranslate\b~i', $markup);
    }

    /**
     * @return int Where the element that was opened before $offset ends, elements of its name inside it counted;
     *             the end of the text if it is never closed
     */
    protected function findEnd(string $text, string $tag, int $offset): int
    {
        $depth = 1;

        while (\preg_match('~<(/?)' . \preg_quote($tag, '~') . '(?=[\s/>])[^>]*>~i', $text, $match, \PREG_OFFSET_CAPTURE, $offset)) {
            $offset = $match[0][1] + \strlen($match[0][0]);
            $depth += ($match[1][0] !== '') ? -1 : 1;

            if ($depth === 0) {
                return $offset;
            }
        }

        return \strlen($text);
    }

    /**
     * Says of each token whether it ends a piece: block tags do, and a tag of a sentence whose partner is in
     * another piece (or missing) - as a mark it could be moved to where it breaks the text.
     *
     * @param list<array{text: string, tag: string, kind: string}> $tokens
     * @return array<int, bool> By the token's index
     */
    protected function findEnds(array $tokens): array
    {
        $ends = [];

        foreach ($tokens as $index => $token) {
            $ends[$index] = $token['kind'] !== 'words' && !\in_array($token['tag'], static::INLINE, true);
        }

        do {
            $lost = $this->findTagsWithoutPartner($tokens, $ends);

            foreach ($lost as $index) {
                $ends[$index] = true;
            }
        } while ($lost !== []);

        return $ends;
    }

    /**
     * @param list<array{text: string, tag: string, kind: string}> $tokens
     * @param array<int, bool>                                     $ends
     * @return list<int> The tags of a sentence that are opened or closed only once between two ends
     */
    protected function findTagsWithoutPartner(array $tokens, array $ends): array
    {
        $lost = [];
        $open = [];

        foreach ($tokens as $index => $token) {
            if ($ends[$index]) {
                \array_push($lost, ...$open);
                $open = [];
            } elseif ($token['kind'] === 'open') {
                $open[] = $index;
            } elseif ($token['kind'] === 'close') {
                $last = \array_pop($open);

                if ($last === null) {
                    $lost[] = $index;
                } elseif ($tokens[$last]['tag'] !== $token['tag']) {
                    \array_push($lost, $index, $last);
                }
            }
        }

        \array_push($lost, ...$open);

        return $lost;
    }

    /**
     * Adds what stands between two ends: one piece if there are words in it.
     *
     * @param list<array{text: string, tag: string, kind: string}> $run
     * @param list<string|int>        $parts
     * @param array<int, MarkupPiece> $pieces
     */
    protected function addRun(array $run, array &$parts, array &$pieces): void
    {
        $hasWords = false;

        foreach ($run as $token) {
            $hasWords = $hasWords || ($token['kind'] === 'words' && $this->hasWords($this->decode($token['text'])));
        }

        if (!$hasWords) {
            foreach ($run as $token) {
                $parts[] = ($token['kind'] === 'words') ? $token['text'] : $this->readTag($token['text'], $pieces);
            }

            return;
        }

        $words = '';
        $tags = [];
        $open = [];
        $number = 0;
        $namesSpaces = false;

        foreach ($run as $token) {
            if ($token['kind'] === 'words') {
                $namesSpaces = $namesSpaces || \str_contains($token['text'], '&nbsp;');
                // The brackets of the marks, should a text have them: they would read as a mark
                $words .= \strtr($this->decode($token['text']), ['⟦' => '[', '⟧' => ']']);
                continue;
            }

            if ($token['kind'] === 'close') {
                $mark = '⟦/' . \array_pop($open) . '⟧';
            } else {
                $number++;
                $mark = '⟦' . $number . '⟧';

                if ($token['kind'] === 'open') {
                    $open[] = $number;
                }
            }

            $words .= $mark;
            $tags[$mark] = $this->readTag($token['text'], $pieces);
        }

        [$before, $words, $after] = $this->splitSpace($words);
        $parts[] = $namesSpaces ? $this->encodeSpace($before) : $before;
        $next = \count($pieces) + 1;
        $pieces[$next] = new MarkupPiece($words, $tags, MarkupPiece::ESCAPE_HTML, $namesSpaces);
        $parts[] = $next;
        $parts[] = $namesSpaces ? $this->encodeSpace($after) : $after;
    }

    /**
     * A tag as it goes back into the text, with the attributes people read made into pieces: where one stood is
     * its slot (MarkupText::slot()), filled when the text is put together.
     *
     * @param array<int, MarkupPiece> $pieces
     */
    protected function readTag(string $markup, array &$pieces): string
    {
        if (!\preg_match('~^<[A-Za-z]~', $markup) || !\preg_match('~^' . static::TAG . '$~s', $markup)) {
            return $markup;
        }

        $pattern = '~(\s(?:' . \implode('|', static::READ_ATTRIBUTES) . ')\s*=\s*)(?:"([^"]*)"|\'([^\']*)\')~i';

        return (string) \preg_replace_callback($pattern, function (array $match) use (&$pieces): string {
            $value = $match[3] ?? $match[2];
            $words = $this->decode($value);

            if (!$this->hasWords($words)) {
                return $match[0];
            }

            [, $words] = $this->splitSpace($words);
            $number = \count($pieces) + 1;
            $pieces[$number] = new MarkupPiece($words, [], MarkupPiece::ESCAPE_ATTRIBUTE);

            return $match[1] . '"' . MarkupText::slot($number) . '"';
        }, $markup);
    }

    protected function decode(string $text): string
    {
        return \html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }

    protected function encodeSpace(string $space): string
    {
        return \str_replace("\u{A0}", '&nbsp;', $space);
    }

    /**
     * @return bool Whether there is anything to translate: a letter outside of placeholders ("120 × 80" has none)
     */
    protected function hasWords(string $text): bool
    {
        return (bool) \preg_match('/\p{L}/u', (string) \preg_replace(MarkupPiece::PLACEHOLDER, '', $text));
    }

    /**
     * @return array{0: string, 1: string, 2: string} The white space before, the words, the white space after
     */
    protected function splitSpace(string $text): array
    {
        if (!\preg_match('/^([\s\x{A0}]*)(.*?)([\s\x{A0}]*)$/su', $text, $match)) {
            return ['', $text, ''];
        }

        return [$match[1], $match[2], $match[3]];
    }
}
