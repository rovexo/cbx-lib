<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

use ConfigboxConfiguration;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Reads a configuration (a cart position) into what a link to it holds.
 */
class LinkPayloads
{
    public function __construct(
        protected LinkSettings $settings,
        protected LinkCodec $codec,
        protected ProductQuestions $questions
    ) {
    }

    /**
     * What a link to a configuration holds.
     *
     * Each question's type says what a link carries of its selection (getLinkSelection(): null keeps the question
     * out). A question the customer emptied although it starts with an answer is in it as null, so that opening
     * the link does not give it that answer back. Sorted by question, so that one configuration always gives the
     * same payload: a short link is found again by it.
     *
     * @param int $positionId The cart position
     */
    #[LegacyName('ConfigboxConfigurationLinks::getPayload')]
    public function get(int $positionId): LinkPayload
    {
        $configuration = ConfigboxConfiguration::getInstance($positionId);
        $productId = $configuration->getProductId();
        $productId = \is_scalar($productId) ? (int) $productId : 0;
        $stored = $configuration->getSelections(false);
        $selections = [];

        foreach ($this->questions->getIdsOfProduct($productId) as $questionId) {
            $question = $this->questions->get($questionId);

            if (!$question->takesSelection()) {
                continue;
            }

            $selection = $stored[$questionId] ?? '';
            $selection = \is_scalar($selection) ? (string) $selection : '';

            if ($selection !== '') {
                $value = $question->getLinkSelection($selection);
                if ($value !== null) {
                    $selections[$questionId] = \is_scalar($value) ? (string) $value : '';
                }
            } elseif ($question->getInitialValue() !== null) {
                $selections[$questionId] = null;
            }
        }

        \ksort($selections);

        return new LinkPayload($productId, $selections);
    }

    /**
     * The code the configurator page keeps in the address bar and puts into the full link.
     *
     * @param int $positionId The cart position. The caller looks whether there is one: 0 gives the code of a
     *                        configuration without a product, which opens nothing
     * @return string '' where the store uses no full links
     */
    #[LegacyName('ConfigboxConfigurationLinks::getCodeForPage')]
    public function getCodeForPage(int $positionId): string
    {
        if (!$this->settings->hasFullLinks()) {
            return '';
        }

        return $this->codec->encode($this->get($positionId));
    }

    /**
     * The code the configurator page starts its configuration anew with (LinkOpening::restore()). It is the full
     * link's code, made whatever the store's link settings are: it never leaves the page.
     *
     * @param int $positionId The cart position. The caller looks whether there is one
     */
    #[LegacyName('ConfigboxConfigurationLinks::getRestoreCode')]
    public function getRestoreCode(int $positionId): string
    {
        return $this->codec->encode($this->get($positionId));
    }
}
