<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\SignIn;

use CbSettings;
use KLink;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * Where customers sign in. ConfigBox has a sign-in page of its own (view user, layout login - also served as
 * a modal); the store's setting `login_page` decides whether the storefront sends people there or to the
 * host's own login page (Joomla com_users, WordPress wp-login, Magento customer/account/login). Every "please
 * sign in" link, redirect and "login required" answer of ConfigBox gets its address here, so the setting is
 * obeyed in one place.
 *
 * A store replaces this class with `CbxCustom\Customer\SignIn\LoginPages`.
 */
class LoginPages
{
    /** The host's own login page */
    public const HOST = 'platform';

    /** ConfigBox's sign-in page */
    public const OWN = 'configbox';

    public function __construct(
        protected Urls $urls,
        protected HostUsers $hostUsers,
        protected SafeReturnUrls $returnUrls
    ) {
    }

    /**
     * @return string OWN or HOST - the store's setting, except that a host without a login page of its own
     *                (standalone) always uses ConfigBox's
     */
    #[LegacyName('ConfigboxLoginHelper::getLoginPage')]
    public function getKind(): string
    {
        if ($this->urls->getPlatformLoginLink() === '') {
            return self::OWN;
        }

        $setting = CbSettings::getInstance()->get('login_page');

        return ($setting === self::OWN) ? self::OWN : self::HOST;
    }

    /**
     * @return bool Whether customers sign in on ConfigBox's own page
     */
    #[LegacyName('ConfigboxLoginHelper::usesOwnLoginPage')]
    public function usesOwn(): bool
    {
        return $this->getKind() === self::OWN;
    }

    /**
     * The sign-in page the store uses, set to bring the customer back afterwards.
     *
     * @param string $returnUrl Where to come back to: an address of this site (absolute, or a path from the
     *                          root) or a link before routing (index.php?...). Anything else is dropped - the
     *                          page then lands on its default after signing in
     */
    #[LegacyName('ConfigboxLoginHelper::getLoginUrl')]
    public function getUrl(string $returnUrl = ''): string
    {
        $return = $this->returnUrls->toSafe($returnUrl);

        if ($this->usesOwn()) {
            return $this->getOwnUrl($return);
        }

        if ($return !== '') {
            // '' from a host that has no login page with a way back
            $hostLogin = $this->urls->getPlatformLoginLinkTo($return);

            if ($hostLogin !== '') {
                return $hostLogin;
            }
        }

        return $this->urls->getPlatformLoginLink();
    }

    /**
     * ConfigBox's own sign-in page, whatever the setting says.
     *
     * @param string $returnUrl An address of this site, '' for none
     */
    #[LegacyName('ConfigboxLoginHelper::getOwnLoginUrl')]
    public function getOwnUrl(string $returnUrl = ''): string
    {
        // Shareable: the address is printed into pages a full-page cache hands to everybody (Magento's header
        // Sign In) and into redirects, so it must not carry the session's form key
        $login = $this->getShareableRoute('index.php?option=com_configbox&view=user&layout=login');
        $return = $this->returnUrls->toSafe($returnUrl);

        if ($return === '') {
            return $login;
        }

        return $login . ((\strpos($login, '?') === false) ? '?' : '&') . 'return_success=' . \rawurlencode($return);
    }

    /**
     * @return bool Whether the sign-in form offers "Keep me signed in": where the host can keep a customer
     *              signed in
     */
    #[LegacyName('ConfigboxLoginHelper::supportsRememberedLogin')]
    public function offersRememberedSignIn(): bool
    {
        return $this->hostUsers->supportsRememberedLogin();
    }

    /**
     * @param string $link The page's link before routing
     * @return string The page's address without anything of the visitor's session in it
     */
    protected function getShareableRoute(string $link): string
    {
        return (string) KLink::getShareableRoute($link);
    }
}
