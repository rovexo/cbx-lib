<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxConfiguration;
use ConfigboxQuestion;
use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The SKUs of a configuration, for the model.
 */
class ConfigurationSkus
{
    /**
     * Adds the SKU picture to a projected getConfiguration result: each selection gains `sku`
     * (the question type's SKU over the STORED selection - the exact value an order line
     * freezes), and the result gains `configurationSku`, the non-empty skus joined with '/' in
     * catalog order (the selections come pre-sorted by the API).
     *
     * This is what lets the assistant answer "what is my configuration code?". The skus come from
     * the store, not from the projected selection - the projection may reshape composite
     * selections, and the SKU is defined over the stored form.
     *
     * @param array<array-key, mixed> $projected The projected result of getConfiguration
     * @return array<array-key, mixed>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::addSkusToConfiguration')]
    public function add(array $projected, int $cartPositionId): array
    {
        if (empty($projected['selections']) || !\is_array($projected['selections'])) {
            return $projected;
        }

        try {
            $configuration = $this->getConfiguration($cartPositionId);
        } catch (Exception) {
            return $projected;
        }

        $skus = [];
        $selections = $projected['selections'];

        foreach ($selections as $i => $selection) {
            if (!\is_array($selection) || !isset($selection['questionId'])) {
                continue;
            }

            try {
                $sku = $this->getSku($configuration, Loose::int($selection['questionId']));
            } catch (Exception) {
                $sku = '';
            }

            $selection['sku'] = $sku;
            $selections[$i] = $selection;

            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        $projected['selections'] = $selections;
        $projected['configurationSku'] = \implode('/', $skus);

        return $projected;
    }

    /**
     * @throws Exception
     */
    protected function getConfiguration(int $cartPositionId): ConfigboxConfiguration
    {
        return ConfigboxConfiguration::getInstance($cartPositionId);
    }

    /**
     * @return string The SKU of what is stored for the question; '' when it stands for none
     * @throws Exception
     */
    protected function getSku(ConfigboxConfiguration $configuration, int $questionId): string
    {
        $question = ConfigboxQuestion::getQuestion($questionId);

        return $question ? (string) $question->getSku($configuration->getSelection($questionId)) : '';
    }
}
