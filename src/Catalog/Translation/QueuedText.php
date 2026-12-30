<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

/**
 * A text that was handed to a worker and is reserved for it.
 */
class QueuedText
{
    /**
     * @param string                $from      Language of the source: the plan's, or another one the text exists in only
     * @param string                $where     What it is: `Answer to "Colour" (Workbench)`
     * @param array<string, string> $readAlong The same text in other languages of the store
     * @param array<string, string> $neighbours The other answers of the question => their translation, '' for none yet
     * @param array{title: string, translated: string, about: string}|null $product The product it belongs to
     * @param array{was: string, wish: string}|null $again A translation a person sent back, and what is to be different
     */
    public function __construct(
        public readonly TranslatableField $field,
        public readonly int $key,
        public readonly string $from,
        public readonly string $source,
        public readonly string $where,
        public readonly array $readAlong = [],
        public readonly array $neighbours = [],
        public readonly ?array $product = null,
        public readonly ?array $again = null
    ) {
    }

    /**
     * @return string `5:1234`: the type of text and the record
     */
    public function getId(): string
    {
        return $this->field->type . ':' . $this->key;
    }

    /**
     * @param string|null $was  A translation nobody wants, when it is not known from the queue
     * @param string      $wish What is to be different
     */
    public function toSourceText(?string $was = null, string $wish = ''): SourceText
    {
        return new SourceText($this->getId(), $this->source, $this->where, $this->readAlong, $this->neighbours, $this->product, ($was === null) ? $this->again : ['was' => $was, 'wish' => $wish]);
    }
}
