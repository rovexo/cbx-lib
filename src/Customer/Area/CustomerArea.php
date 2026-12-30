<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Area;

use Rovexo\CbxCore\Customer\Partners\PartnerArea;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * The storefront area of a customer who buys for themselves: its links, and who it is for.
 *
 * The area is one page (`view=commerce2customer`) with tabs: overview, quotes, orders, approvals, addresses,
 * company. It is for everybody who is signed in and does not work for a sales partner - a private person sees
 * their own quotes, orders and addresses; somebody of a company that buys for itself also sees their
 * colleagues' documents, what waits for their approval, and the company. A sales partner's people have the
 * partner area instead (PartnerArea).
 */
class CustomerArea
{
    /** The area's link before routing */
    public const LINK = 'index.php?option=com_configbox&view=commerce2customer';

    /** The link of the page a company account is asked for on, before routing */
    public const REQUEST_LINK = 'index.php?option=com_configbox&view=commerce2customerrequest';

    public function __construct(
        protected CommerceMode $commerceMode,
        protected HostUsers $hostUsers,
        protected Urls $urls,
        protected PartnerArea $partnerArea
    ) {
    }

    /**
     * The link of a page of the area, before routing. The router turns the parameters into the words of the
     * address, in the visitor's language: /customer-area/quotes/12, /kundenbereich/angebote/12/pdf.
     *
     * @param string $tab quotes | orders | approvals | addresses | company; '' or overview for the overview
     * @param array<array-key, mixed> $params Further parameters: quote_id, order_id, address_id, act, filters,
     *                                        page; return_to (a link before routing) travels as base64url
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getAreaLink')]
    public function getLink(string $tab = '', array $params = []): string
    {
        $link = self::LINK . (($tab !== '' && $tab !== 'overview') ? '&tab=' . rawurlencode($tab) : '');

        foreach ($params as $key => $value) {
            $value = \is_scalar($value) ? (string) $value : '';

            // A link in a link: the router hands its ? and & on undecoded, so it travels as base64url
            if ($key === 'return_to') {
                $value = $this->encodeReturnLink($value);
            }

            $link .= '&' . rawurlencode((string) $key) . '=' . rawurlencode($value);
        }

        return $link;
    }

    /**
     * @param string $link A link before routing
     * @return string The same as a URL-safe word (base64url), as `return_to` carries it
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::encodeReturnLink')]
    public function encodeReturnLink(string $link): string
    {
        return rtrim(strtr(base64_encode($link), '+/', '-_'), '=');
    }

    /**
     * @return string The link of the page a company account is asked for on, before routing
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getRequestLink')]
    public function getRequestLink(): string
    {
        return self::REQUEST_LINK;
    }

    /**
     * @return bool Whether the signed-in person's quote and order pages live inside the customer area:
     *              everybody who is signed in and is not one of a sales partner's people
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::isCurrentUserInArea')]
    public function isCurrentUserIn(): bool
    {
        if (!$this->commerceMode->isEnabled() || !$this->hostUsers->isLoggedIn()) {
            return false;
        }

        // Links built in the back office (a mail sent from there) are not this person's own
        if ($this->urls->isAdminArea()) {
            return false;
        }

        if ($this->partnerArea->isCurrentUserIn()) {
            return false;
        }

        // Every signed-in customer has the area - also one who never bought anything and so has no party
        // record yet (the area opens for them all the same)
        return true;
    }
}
