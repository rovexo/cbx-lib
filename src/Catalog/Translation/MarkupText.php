<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

/**
 * A stored text taken apart into the pieces a translator works on, and put together again with the translations.
 *
 * Everything that is not words stays outside the pieces and goes back byte for byte: tags with their attributes,
 * comments, scripts, styles, code, the white space around the words. The text is read as a row of tokens, not
 * through a DOM, which would rewrite it.
 *
 * A piece is what stands between two block tags (a paragraph, a list item, a table cell). Tags inside a sentence
 * (<strong>, <a>, <br>) become numbered marks - `⟦1⟧steel⟦/1⟧` - so that the sentence is translated whole and the
 * mark moves with its word. Titles, alternative texts and other attributes people read are pieces of their own.
 *
 * A text without markup is one piece. Made by MarkupReader.
 */
class MarkupText
{
    /**
     * @param list<string|int>          $parts  The text in order: a string goes out as it is, a number is a piece
     * @param array<int, MarkupPiece>   $pieces By number
     */
    public function __construct(protected array $parts, protected array $pieces)
    {
    }

    /**
     * @return string What stands in a tag for a piece until the text is put together; no stored text has a NUL
     */
    public static function slot(int $number): string
    {
        return "\0" . $number . "\0";
    }

    /**
     * @return array<int, string> The words to translate, by piece number; empty for a text without words
     */
    public function getTexts(): array
    {
        return \array_map(static fn (MarkupPiece $piece): string => $piece->getText(), $this->pieces);
    }

    /**
     * What is wrong with a piece's translation, '' if nothing is.
     */
    public function getProblem(int $number, string $translation): string
    {
        return isset($this->pieces[$number]) ? $this->pieces[$number]->getProblem($translation) : 'unknown';
    }

    /**
     * @param array<int, string> $translations By piece number, all of them
     * @return string The text with the translations in place
     * @throws \InvalidArgumentException when one is missing or would damage the text (getProblem())
     */
    public function build(array $translations): string
    {
        $text = '';
        $slots = [];

        foreach ($this->pieces as $number => $piece) {
            if (!isset($translations[$number])) {
                throw new \InvalidArgumentException('Piece ' . $number . ' has no translation.');
            }

            $slots[self::slot($number)] = $piece->build($translations[$number]);
        }

        foreach ($this->parts as $part) {
            $text .= \is_string($part) ? $part : self::slot($part);
        }

        // Twice: a sentence's tag may hold a slot itself (the alternative text of a picture)
        return \strtr(\strtr($text, $slots), $slots);
    }
}
