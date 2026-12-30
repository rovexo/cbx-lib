<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Discovery;

use KText;

/**
 * What a person might ask that this store can answer: the questions an index for assistants finds the store by. They
 * are made from the names of products everybody may see.
 *
 * A store replaces this class with `CbxCustom\Agents\Discovery\SampleQuestions` in
 * `<customization>/src/Agents/Discovery/`, rewords the questions in its overrides.ini, or changes the finished
 * catalogue (AiCatalog::EVENT).
 */
class SampleQuestions
{
    /** The catalogue's standard asks for two to five. */
    public const MAX = 5;

    public function __construct(protected PublicProducts $products)
    {
    }

    /**
     * @return list<string> Two to five
     */
    public function get(string $storeName): array
    {
        $questions = [
            \sprintf(KText::_('CBX_AGENT_QUESTION_PRODUCTS', 'Which products can I configure at %s?'), $storeName),
        ];
        $products = $this->products->getFirst(2);

        foreach ($products as $product) {
            $questions[] = \sprintf(KText::_('CBX_AGENT_QUESTION_CONFIGURE', 'Help me configure this product: %s.'), $product['title']);
        }

        foreach ($products as $product) {
            // Where everybody may see its price: else the question promises what the store does not tell
            if ($product['showsPrice']) {
                $questions[] = \sprintf(KText::_('CBX_AGENT_QUESTION_PRICE', 'What does this product cost the way I need it: %s?'), $product['title']);
            }
        }

        if (\count($questions) === 1) {
            $questions[] = KText::_('CBX_AGENT_QUESTION_FIT', 'Which product fits what I need?');
        }

        return \array_slice($questions, 0, static::MAX);
    }
}
