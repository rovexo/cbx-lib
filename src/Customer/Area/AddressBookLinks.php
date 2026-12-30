<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Area;

use ConfigboxStepAddresses;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;

/**
 * The links between a cart's way out and the customer area's address book: where "Add an address" leads, and
 * where the Addresses tab leads back to after one was added.
 */
class AddressBookLinks
{
    /** What a link back may be: a link of this component before routing, so it stays on this site */
    protected const OWN_LINK = '/^index\.php\?option=com_configbox(&[A-Za-z0-9_\-]+=[A-Za-z0-9_\-.%]*)*$/';

    public function __construct(protected CustomerArea $area, protected CurrentRequest $currentRequest)
    {
    }

    /**
     * Where "Add an address" and "Manage addresses" lead: the customer area's Addresses tab, with the form
     * open, and back to this page after saving (return_to; the new address is chosen then). A sales partner's
     * people have no address book in their area and keep the address page of the checkout.
     *
     * @param string $way The way out of the cart it leads back to (ConfigboxStepAddresses::WAY_QUOTE, WAY_CHECKOUT)
     * @return string The link before routing
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getAddAddressLink')]
    public function getAddLink(int $cartId, string $way = ''): string
    {
        if ($this->area->isCurrentUserIn()) {
            return $this->area->getLink('addresses', [
                'act' => 'new',
                'return_to' => $this->getCartExitLink($cartId, $way),
            ]);
        }

        return $this->getCheckoutAddressesLink($cartId, $way);
    }

    /**
     * Where the Addresses tab leads back to after an address was added: the request's `return_to`, a link of
     * this component before routing (index.php?option=com_configbox&...) - so it stays on this site. The cart
     * exit's "Add an address" sends its own link; the new address's id is added to it on the way back
     * (address_id). Anything else is ignored.
     *
     * @return string The link before routing, '' when there is none or it is not one of ours
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getReturnLink')]
    public function getReturnLink(): string
    {
        $link = trim((string) $this->currentRequest->get()->getString('return_to', ''));

        // Carried as base64url (CustomerArea::getLink()); a plain link of ours is taken as well
        if ($link !== '' && !str_starts_with($link, 'index.php')) {
            $decoded = base64_decode(strtr($link, '-_', '+/'), true);
            $link = ($decoded === false) ? '' : trim($decoded);
        }

        if (preg_match(static::OWN_LINK, $link) !== 1) {
            return '';
        }

        return $link;
    }

    /**
     * @return string The link of the way out of a cart, before routing
     */
    protected function getCartExitLink(int $cartId, string $way): string
    {
        $link = ConfigboxStepAddresses::getExitLink($cartId, $way);

        return \is_string($link) ? $link : '';
    }

    /**
     * @return string The link of the checkout's address page, before routing
     */
    protected function getCheckoutAddressesLink(int $cartId, string $way): string
    {
        $link = ConfigboxStepAddresses::getAddressesLink($cartId, $way);

        return \is_string($link) ? $link : '';
    }
}
