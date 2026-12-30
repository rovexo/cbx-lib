<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Rovexo\CbxCore\Customer\Area\CustomerArea;
use Rovexo\CbxCore\Customer\Partners\PartnerArea;
use Rovexo\CbxCore\Customer\SignIn\SafeReturnUrls;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * Where the account security section is: the "Account security" tab of the signed-in customer's area, or the
 * page of its own.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\SecurityPages`.
 */
class SecurityPages
{
    public function __construct(
        protected SafeReturnUrls $returnUrls,
        protected PartnerArea $partnerArea,
        protected CustomerArea $customerArea,
        protected Urls $urls
    ) {
    }

    /**
     * @return string The link of the page of its own, before routing. The page sends people with an area on to
     *                their area's tab
     */
    #[LegacyName('ConfigboxAccountSecurity::getPageLink')]
    public function getLink(): string
    {
        return 'index.php?option=com_configbox&view=accountsecurity';
    }

    /**
     * The account security section of the signed-in customer.
     *
     * @param string $returnUrl Where the prompt's "Not now" and the finished set-up go: an address of this site,
     *                          anything else is dropped
     * @param bool $prompt With the "Protect your account" introduction
     * @return string Routed
     */
    #[LegacyName('ConfigboxAccountSecurity::getPageUrl')]
    public function getUrl(string $returnUrl = '', bool $prompt = false): string
    {
        $query = [];

        if ($prompt) {
            $query['prompt'] = '1';
        }

        $return = $this->returnUrls->toSafe($returnUrl);

        if ($return !== '') {
            $query['return'] = \strtr(\base64_encode($return), '+/=', '-_,');
        }

        if ($this->partnerArea->isCurrentUserIn()) {
            $link = $this->partnerArea->getLink('security', $query);
        } elseif ($this->customerArea->isCurrentUserIn()) {
            $link = $this->customerArea->getLink('security', $query);
        } else {
            $link = $this->getLink() . (($query !== []) ? '&' . \http_build_query($query) : '');
        }

        return $this->urls->getRoute($link, false);
    }
}
