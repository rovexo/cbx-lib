<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Checkout;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Framework\Platform\HostOrders;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * The checkout of a host that runs it itself (Magento): whether this host does, and whether an order that nobody
 * places at the screen - an AI agent's, a purchasing system's - becomes an order of the host's shop by itself.
 *
 * Where the host runs checkout, an accepted quote goes into the host's cart instead of becoming a ConfigBox
 * order, and ConfigBox's checkout, payment and exit pages, its payment, checkout and invoice settings and the
 * storefront's order tools are not offered. That does not depend on the Commerce mode.
 *
 * An order becomes a host order by itself when the store switched that on for where the order comes from
 * (`agent_host_orders`, `punchout_host_orders`) and chose a payment and a shipping method for it that the host's
 * shop still offers. The answer asks the shop for its methods, and every quote of a list asks: it is remembered
 * for the request, for the three settings it was decided from. When one of them changes, the shop is asked again.
 */
class HostCheckout
{
    /** Where an order comes from that nobody places at the screen: an AI agent */
    public const ORIGIN_AGENT = 'agent';

    /** Where an order comes from that nobody places at the screen: a purchasing system (PunchOut) */
    public const ORIGIN_PURCHASE_ORDER = 'punchout';

    /** What the host said about running checkout; null before it was asked. A host does not change its mind during a request, and half of the storefront asks */
    protected ?bool $runByHost = null;

    /** @var array<string, array{settings: string, answer: bool}> Per origin: the settings an answer was decided from, and the answer */
    protected array $hostOrderAnswers = [];

    /**
     * @param HostOrders|null $hostOrders The host's own orders; null on a host that places none
     */
    public function __construct(
        protected CommerceSettings $settings,
        protected HostCommerce $hostCommerce,
        protected ?HostOrders $hostOrders = null
    ) {
    }

    /**
     * Whether the host runs checkout (payment, order numbers, order mails, invoices).
     */
    #[LegacyName('ConfigboxCommerce2Settings::hostOwnsCheckout')]
    public function isRunByHost(): bool
    {
        return $this->runByHost ??= $this->hostCommerce->hostOwnsCheckout();
    }

    /**
     * Whether an AI agent's order becomes an order of the host's shop by itself.
     */
    #[LegacyName('ConfigboxCommerce2Settings::agentsMayPlaceHostOrders')]
    public function agentsPlaceHostOrders(): bool
    {
        return $this->placesHostOrdersFor(self::ORIGIN_AGENT);
    }

    /**
     * Whether a purchasing system's purchase order becomes an order of the host's shop by itself. The same rule
     * as for agents, with settings of its own.
     */
    #[LegacyName('ConfigboxCommerce2Settings::purchaseOrdersBecomeHostOrders')]
    public function purchaseOrdersBecomeHostOrders(): bool
    {
        return $this->placesHostOrdersFor(self::ORIGIN_PURCHASE_ORDER);
    }

    /**
     * Makes the next questions ask the host again: whether it runs checkout, and its shop for its payment and
     * shipping methods.
     */
    public function forget(): void
    {
        $this->runByHost = null;
        $this->hostOrderAnswers = [];
    }

    /**
     * @param string $origin agent | punchout: the settings are named after it
     */
    protected function placesHostOrdersFor(string $origin): bool
    {
        if ($this->hostOrders === null || !$this->isRunByHost()) {
            return false;
        }

        $switch = (string) $this->settings->get($origin . '_host_orders', '0');
        $payment = (string) $this->settings->get($origin . '_host_payment_method', '');
        $shipping = (string) $this->settings->get($origin . '_host_shipping_method', '');

        // The settings are part of what is remembered: an answer never outlives the choice it was made for
        $settings = $switch . "\n" . $payment . "\n" . $shipping;

        if (($this->hostOrderAnswers[$origin]['settings'] ?? null) !== $settings) {
            $this->hostOrderAnswers[$origin] = [
                'settings' => $settings,
                'answer' => $this->decide($this->hostOrders, $switch, $payment, $shipping),
            ];
        }

        return $this->hostOrderAnswers[$origin]['answer'];
    }

    protected function decide(HostOrders $hostOrders, string $switch, string $payment, string $shipping): bool
    {
        if ($switch !== '1' || $payment === '' || $shipping === '') {
            return false;
        }

        // Both lists are asked for, as they always were: a shop that fails on one of them fails here either way
        $payments = $hostOrders->getHostAgentPaymentMethods();
        $shippings = $hostOrders->getHostAgentShippingMethods();

        return \array_key_exists($payment, $payments) && \array_key_exists($shipping, $shippings);
    }
}
