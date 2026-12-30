<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\SignIn;

use Rovexo\CbxCore\Customer\AccountSecurity\SecurityPages;
use Rovexo\CbxCore\Customer\AccountSecurity\SecurityPrompt;
use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Where a customer goes right after signing in.
 *
 * A store replaces this class with `CbxCustom\Customer\SignIn\AfterSignIn`.
 */
class AfterSignIn
{
    public function __construct(
        protected SecurityPrompt $prompt,
        protected SecurityPages $pages,
        protected RequestCustomer $requestCustomer,
        protected SafeReturnUrls $returnUrls
    ) {
    }

    /**
     * The account security prompt when the store wants the customer to set up a second step (recommended or
     * required), otherwise where they were going.
     *
     * @param string $redirect Where they were going
     */
    #[LegacyName('ConfigboxLoginHelper::getAfterSignInUrl')]
    public function getUrl(string $redirect): string
    {
        if ($this->prompt->getMode($this->requestCustomer->getId()) === '') {
            return $redirect;
        }

        $url = $this->returnUrls->toSafe($this->pages->getUrl($redirect, true));

        return ($url !== '') ? $url : $redirect;
    }
}
