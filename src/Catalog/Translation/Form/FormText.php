<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation\Form;

/**
 * A text as it stands in a form, with what the form knows about it. Nothing of it needs to be saved yet.
 */
class FormText
{
    /**
     * @param int                   $type    The kind of text, the property's langType
     * @param int                   $id      The record; 0 for one that is not saved yet
     * @param string                $text    The text in the store's default language
     * @param string                $title   The record's title in the form, '' for a record without one
     * @param array<string, string> $others  The same text in other languages, as far as the form has it: tag => text
     * @param array<string, int>    $parents What the record belongs to: `question_id` => 12
     */
    public function __construct(
        public readonly int $type,
        public readonly int $id,
        public readonly string $text,
        public readonly string $title = '',
        public readonly array $others = [],
        public readonly array $parents = []
    ) {
    }
}
