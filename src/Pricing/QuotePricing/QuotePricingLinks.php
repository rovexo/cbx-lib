<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use ConfigboxAgentAccessMail;
use ConfigboxMailHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * Where the storefront's pricing pages are: the list "Quotes" and the pricing of one quote.
 */
class QuotePricingLinks
{
    /**
     * @param int $quoteId 0: the list
     * @return string The storefront page, unrouted
     */
    #[LegacyName('ConfigboxQuotePricing::getPageLink')]
    public function getPageLink(int $quoteId = 0): string
    {
        return 'index.php?option=com_configbox&view=quotepricing' . ($quoteId ? '&layout=quote&id=' . $quoteId : '');
    }

    /**
     * @param string $link A storefront page, unrouted
     * @return string In full, also when asked from the back office or the command line
     */
    #[LegacyName('ConfigboxQuotePricing::getStorefrontUrl')]
    public function getStorefrontUrl(string $link): string
    {
        try {
            $url = ConfigboxAgentAccessMail::storefrontUrl($link);

            return \is_scalar($url) ? (string) $url : '';
        } catch (Throwable $e) {
            $base = ConfigboxMailHelper::getSiteBase();

            return \rtrim(\is_scalar($base) ? (string) $base : '', '/') . '/' . $link;
        }
    }
}
