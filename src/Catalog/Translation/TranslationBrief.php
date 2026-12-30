<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

/**
 * What a store asks of a translation: the languages, the tone and its own words.
 */
class TranslationBrief
{
    /**
     * @param string                $model    A model choice of ConfigboxAiModels
     * @param string                $from     Language tag of the source texts (en-GB)
     * @param string                $to       Language tag to translate into (fr-FR)
     * @param bool                  $isFormal Whether customers are addressed formally (vous, Sie)
     * @param list<string>          $context  What helps to understand the shop, a line each
     * @param array<string, string> $words    Terms with their fixed translation; a name that stays has itself
     */
    public function __construct(
        public readonly string $model,
        public readonly string $from,
        public readonly string $to,
        public readonly bool $isFormal = true,
        public readonly array $context = [],
        public readonly array $words = []
    ) {
    }

    /**
     * @return self The same for texts that are written in another language
     */
    public function withSource(string $from): self
    {
        return new self($this->model, $from, $this->to, $this->isFormal, $this->context, $this->words);
    }
}
