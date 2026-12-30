<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

/**
 * One piece of a text to translate: the words, with the tags inside them as numbered marks.
 *
 * @see MarkupText
 */
class MarkupPiece
{
    /** A mark: ⟦1⟧ opens, ⟦/1⟧ closes, a tag without a partner (<br>) has the first form only */
    public const MARK = '/⟦(\/?)(\d+)⟧/u';

    /** What the shop fills in: {order_id}, {{name}}, %s, %1$s, %d. "100 % silk" is none. */
    public const PLACEHOLDER = '/\{\{?[A-Za-z_][\w.:-]*\}?\}|%(?:\d+\$)?[sdf](?![A-Za-z])/u';

    public const PROBLEM_EMPTY = 'empty';
    public const PROBLEM_MARKUP = 'markup';
    public const PROBLEM_PLACEHOLDER = 'placeholder';

    /** Words of an HTML text: < > & are written as entities */
    public const ESCAPE_HTML = 'html';
    /** Words of an attribute: its quote is written as an entity too */
    public const ESCAPE_ATTRIBUTE = 'attribute';
    /** A text without markup is stored as it is */
    public const ESCAPE_NONE = 'none';

    /**
     * @param string                $text   The words with the marks, as people read them (no entities)
     * @param array<string, string> $tags   Mark => the tag it stands for, in the order they appear
     * @param string                $escape ESCAPE_*
     * @param bool                  $namesSpaces Whether the source writes a non-breaking space as &nbsp;, not as the character
     */
    public function __construct(protected string $text, protected array $tags = [], protected string $escape = self::ESCAPE_NONE, protected bool $namesSpaces = false)
    {
    }

    public function getText(): string
    {
        return $this->text;
    }

    /**
     * Whether a translation can take the piece's place: it says something, has every mark once and well nested,
     * and the same placeholders.
     *
     * @return string PROBLEM_*, '' if it can
     */
    public function getProblem(string $translation): string
    {
        $words = \preg_replace(self::MARK, '', $translation);

        if ($words === null || \trim($words) === '') {
            return self::PROBLEM_EMPTY;
        }

        if (!$this->hasSameMarks($translation)) {
            return self::PROBLEM_MARKUP;
        }

        return ($this->getPlaceholders($translation) === $this->getPlaceholders($this->text)) ? '' : self::PROBLEM_PLACEHOLDER;
    }

    /**
     * @return string The translation as it is stored, the tags back in place
     * @throws \InvalidArgumentException when the translation has a problem
     */
    public function build(string $translation): string
    {
        $problem = $this->getProblem($translation);

        if ($problem !== '') {
            throw new \InvalidArgumentException('The translation cannot be used: ' . $problem . '.');
        }

        return \strtr($this->escape(\trim($translation)), $this->tags);
    }

    protected function hasSameMarks(string $translation): bool
    {
        \preg_match_all(self::MARK, $translation, $found, \PREG_SET_ORDER);

        $marks = \array_column($found, 0);
        $expected = \array_keys($this->tags);
        \sort($marks);
        \sort($expected);

        if ($marks !== $expected) {
            return false;
        }

        $open = [];

        foreach ($found as [, $slash, $number]) {
            if ($slash !== '') {
                if (\array_pop($open) !== $number) {
                    return false;
                }
            } elseif (isset($this->tags['⟦/' . $number . '⟧'])) {
                $open[] = $number;
            }
        }

        return true;
    }

    /**
     * @return list<string> Sorted: a translation may put them in another order
     */
    protected function getPlaceholders(string $text): array
    {
        \preg_match_all(self::PLACEHOLDER, $text, $found);
        \sort($found[0]);

        return $found[0];
    }

    protected function escape(string $text): string
    {
        if ($this->escape === self::ESCAPE_NONE) {
            return $text;
        }

        $escaped = \strtr($text, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;'] + ($this->namesSpaces ? ["\u{A0}" => '&nbsp;'] : []));

        return ($this->escape === self::ESCAPE_ATTRIBUTE) ? \strtr($escaped, ['"' => '&quot;', "'" => '&#039;']) : $escaped;
    }
}
