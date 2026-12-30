<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

/**
 * A stored text to be translated, with what helps to understand it.
 */
class SourceText
{
    /**
     * @param string                $id        The caller's name for it; the translation comes back under it
     * @param string                $text      The text as it is stored
     * @param string                $where     What it is, in English: "Answer to the question 'Top' of the product 'Workbench'"
     * @param array<string, string> $readAlong The same text in other languages of the store: tag => text
     * @param array<string, string> $neighbours The other answers of the question => their translation, '' for none yet
     * @param array{title: string, translated: string, about: string}|null $product The product it belongs to
     * @param array{was: string, wish: string}|null $again A translation a person sent back, and what is to be different
     */
    public function __construct(
        public readonly string $id,
        public readonly string $text,
        public readonly string $where = '',
        public readonly array $readAlong = [],
        public readonly array $neighbours = [],
        public readonly ?array $product = null,
        public readonly ?array $again = null
    ) {
    }
}
