<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Briefing;

use ConfigboxConfiguratorApiHelper;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;

/**
 * What the visitor of the request is shown of prices: the questions the services that brief the model ask the
 * configurator's API about prices, in one place.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Briefing\PriceVisibility` in
 * `<customization>/src/Assistant/Advisor/Briefing/`.
 */
class PriceVisibility
{
    /**
     * @return bool False for a customer group with pricing switched off, and where prices are given in a quote
     */
    public function canSee(): bool
    {
        return (bool) ConfigboxConfiguratorApiHelper::canSeePricing();
    }

    /**
     * @return bool Whether the product shows what its questions and answers cost (the visitor sees prices and
     *              the product's own switch allows it)
     */
    public function mayShowQuestionPrices(int $productId): bool
    {
        return (bool) ConfigboxConfiguratorApiHelper::mayShowQuestionPrices($productId);
    }

    /**
     * @return array<array-key, mixed> The product's own price switches: prices, questionPrices, recurring,
     *                                 recurringQuestionPrices, usesRecurring
     */
    public function getProductVisibility(int $productId): array
    {
        return LooseValue::items(ConfigboxConfiguratorApiHelper::productPriceVisibility($productId));
    }
}
