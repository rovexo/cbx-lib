<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxBuyingOptions;
use Rovexo\CbxCore\Customer\Parties\RequestParty;
use Rovexo\CbxCore\Customer\SignIn\LoginPages;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * The partner area of the storefront: the pages for the people of an approved sales partner - their quotes,
 * orders, customers and company - and the page a sales partner account is requested on.
 *
 * Links are given before routing (`view=`), so the router can turn them into the address of the menu item (or,
 * without one, into .../partner-area).
 */
class PartnerArea
{
    /** The partner area's link, before routing and without a tab */
    public const LINK = 'index.php?option=com_configbox&view=commerce2partner';

    /** The link of the page a sales partner account is requested on, before routing */
    public const REQUEST_LINK = 'index.php?option=com_configbox&view=commerce2partnerrequest';

    public function __construct(
        protected PartnerProgram $program,
        protected Partners $partners,
        protected HostUsers $hostUsers,
        protected RequestParty $requestParty,
        protected Urls $urls,
        protected LoginPages $loginPages
    ) {
    }

    /**
     * The link of a page of the partner area, before routing.
     *
     * Everything in the area has an address under it; the router turns the parameters into words:
     *   tab=quotes                          .../quotes
     *   tab=quotes, quote_id=12             .../quotes/12
     *   tab=quotes, quote_id=12, act=pdf    .../quotes/12/pdf
     *   tab=customers, act=new              .../customers/new
     * The words are the language's own (.../angebote/12/pdf in German) - AddressWords holds them. The
     * parameters given here are always the logical, English names. Anything else in $params stays a query
     * parameter (the list filters).
     *
     * @param string $tab quotes | orders | customers | company ...; '' for the area's first tab
     * @param array<array-key, mixed> $params Further parameters: quote_id, order_id, customer_party_id, act, filters
     */
    #[LegacyName('ConfigboxCommerce2Partner::getAreaLink')]
    public function getLink(string $tab = '', array $params = []): string
    {
        $link = self::LINK . (($tab !== '') ? '&tab=' . \rawurlencode($tab) : '');

        foreach ($params as $key => $value) {
            $link .= '&' . \rawurlencode((string) $key) . '=' . \rawurlencode(\is_scalar($value) ? (string) $value : '');
        }

        return $link;
    }

    /**
     * @return string The link of the page a sales partner account is requested on, before routing
     */
    #[LegacyName('ConfigboxCommerce2Partner::getRequestLink')]
    public function getRequestLink(): string
    {
        return self::REQUEST_LINK;
    }

    /**
     * @return bool Whether the signed-in person works for an approved sales partner - the people the partner
     *              area is for, and whose quote and order pages live inside it
     */
    #[LegacyName('ConfigboxCommerce2Partner::isCurrentUserInArea')]
    public function isCurrentUserIn(): bool
    {
        if (!$this->program->isEnabled() || !$this->hostUsers->isLoggedIn()) {
            return false;
        }

        $partyId = (int) $this->requestParty->getId();

        return $partyId !== 0 && $this->partners->getApprovedOfParty($partyId) !== null;
    }

    /**
     * The store's sign-in page - ConfigBox's or the platform's, the setting `login_page` decides - set to bring
     * the customer back to a page of the partner pages.
     *
     * @param string $link Where to come back to, before routing
     */
    #[LegacyName('ConfigboxCommerce2Partner::getLoginUrl')]
    public function getLoginUrl(string $link): string
    {
        return $this->getLoginUrlTo($this->urls->getRoute($link, false));
    }

    /**
     * Which buttons finish a configuration for this visitor. Kept for templates and views that ask here; the
     * answer is ConfigboxBuyingOptions::forConfigurator()'s, for everybody and not only a sales partner's people.
     *
     * @param int $productId The product configured; 0 = leave the product's own price switches out
     * @return array<array-key, mixed> quote, cart, quoteNeedsLogin (bool) and message
     */
    #[LegacyName('ConfigboxCommerce2Partner::getConfiguratorFinishOptions')]
    public function getFinishOptions(int $productId = 0): array
    {
        return $this->getBuyingOptions($productId);
    }

    /**
     * @return array<array-key, mixed> What ConfigboxBuyingOptions says about the configurator's buttons
     */
    protected function getBuyingOptions(int $productId): array
    {
        return (array) ConfigboxBuyingOptions::forConfigurator($productId);
    }

    /**
     * @param string $returnUrl Where to come back to: an address of this site
     * @return string The address of the store's sign-in page
     */
    protected function getLoginUrlTo(string $returnUrl): string
    {
        return $this->loginPages->getUrl($returnUrl);
    }
}
