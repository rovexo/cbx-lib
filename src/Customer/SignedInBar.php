<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoPlatform;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * "Signed in as <name>" with a Log out button, for the head of the customer's own pages (partner area, customer
 * area, account), and what any Log out button needs.
 *
 * The button needs the script module configbox/signout in the view's getJsInitCallsOnce(); it signs out through the
 * user controller's logoutUser task (the host's session ends too) and then opens the store's home.
 */
class SignedInBar
{
    public function __construct(
        protected RequestCustomer $requestCustomer,
        protected Customers $customers
    ) {
    }

    /**
     * What a Log out button needs (configbox/signout reads data-return and data-busy-label of a .cb-sign-out): the
     * bar below and the areas' tab menu on a phone.
     *
     * @return array{label: string, busy: string, return: string} return: where Log out lands - the storefront's home
     *         in the visitor's language or store where the host knows it (optional seam getStorefrontHomeUrl(),
     *         e.g. Magento's store-view home), else the site's base
     */
    #[LegacyName('ConfigboxUserHelper::getSignOutTarget')]
    public function getSignOutTarget(): array
    {
        $platform = KenedoPlatform::p();
        $homeUrl = '';

        if (\method_exists($platform, 'getStorefrontHomeUrl')) {
            $home = $platform->getStorefrontHomeUrl();
            $homeUrl = \is_scalar($home) ? (string) $home : '';
        }

        if ($homeUrl === '') {
            $base = $platform->getUrlBase();
            $homeUrl = (\is_scalar($base) ? (string) $base : '') . '/';
        }

        return [
            'label' => KText::_('SIGNED_IN_BAR_LOG_OUT', 'Log out'),
            'busy' => KText::_('SIGNED_IN_BAR_LOGGING_OUT', 'Logging out...'),
            'return' => $homeUrl,
        ];
    }

    /**
     * "Signed in as ..." with Log out, for the pages of somebody's account.
     *
     * @param string $buttonClass The look of Log out; the storefront's pages pass a class of storefront.css
     * @return string The HTML; '' where nobody is signed in and in the back office
     */
    #[LegacyName('ConfigboxUserHelper::getSignedInBarHtml')]
    public function getHtml(string $buttonClass = 'btn btn-outline-secondary btn-sm'): string
    {
        if ($this->requestCustomer->isInBackOffice() || !$this->requestCustomer->isSignedInAtHost()) {
            return '';
        }

        $customer = Row::of($this->customers->get());
        $name = '';

        if ($customer !== null) {
            $name = \trim($customer->string('billing_first_name') . ' ' . $customer->string('billing_last_name'));
            if ($name === '') {
                $name = \trim($customer->string('billing_email'));
            }
        }

        $signOut = $this->getSignOutTarget();

        // The whitespace is the one the markup always had
        $html = "\t\t<div class=\"cb-signed-in\">\n\t\t\t";

        if ($name !== '') {
            $html .= "\t\t\t\t<span class=\"cb-signed-in-name\">"
                . \sprintf(\hsc(KText::_('SIGNED_IN_BAR_AS', 'Signed in as %s')), '<strong>' . \hsc($name) . '</strong>') . "</span>\n\t\t\t";
        }

        $html .= "\t\t\t<button type=\"button\" class=\"" . \hsc($buttonClass) . ' cb-sign-out" data-return="' . \hsc($signOut['return'])
            . '" data-busy-label="' . \hsc($signOut['busy']) . '">' . \hsc($signOut['label']) . "</button>\n\t\t</div>\n\t\t";

        return $html;
    }
}
