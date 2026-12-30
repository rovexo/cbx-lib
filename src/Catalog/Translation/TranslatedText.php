<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

/**
 * What became of a text: its translation, ready to be stored, or why there is none.
 */
class TranslatedText
{
    /** The model gave no answer for it, twice */
    public const PROBLEM_MISSING = 'missing';

    /**
     * @param string|null $text    The translation with the markup of the source; null if there is none
     * @param string      $note    What the translator was unsure of, '' for nothing: a text worth a look
     * @param string      $problem Why there is no translation: MarkupPiece::PROBLEM_* or PROBLEM_MISSING
     */
    public function __construct(
        public readonly ?string $text,
        public readonly string $note = '',
        public readonly string $problem = ''
    ) {
    }
}
