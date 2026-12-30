<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KenedoModel;
use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Checkout\HostCheckout;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * What the store's checkout offers people to pay and to ship with, as the step "Payment and shipping", its check
 * and the legal texts read it.
 *
 * A store decides otherwise with onConfigboxSetupPaymentsThroughProviders(&$providers), or replaces this class
 * with `CbxCustom\Store\SetupAssistant\CheckoutPayments`.
 */
class CheckoutPayments
{
    public function __construct(
        protected CommerceMode $commerceMode,
        protected HostCheckout $hostCheckout,
        protected Database $database
    ) {
    }

    /**
     * Whether the store's checkout takes its payments through Commerce's payment providers rather than the classic
     * payment methods: while Commerce is switched on (evaluation or live), the cart's checkout is Commerce's. Never
     * where the host runs the cart and the checkout (Magento: the host's checkout takes the payments).
     */
    #[LegacyName('ConfigboxSetupAssistant::checkoutPaysThroughProviders')]
    public function areThroughProviders(): bool
    {
        $providers = $this->commerceMode->isEnabled() && !$this->hostCheckout->isRunByHost();

        KenedoObserver::triggerEvent('onConfigboxSetupPaymentsThroughProviders', [&$providers]);

        return (bool) $providers;
    }

    /**
     * @return string The back-office list of what the checkout offers to pay with: adminpaymentproviders while
     *                Commerce is on, adminpaymentmethods otherwise
     */
    #[LegacyName('ConfigboxSetupAssistant::getCheckoutPaymentController')]
    public function getController(): string
    {
        return $this->areThroughProviders() ? 'adminpaymentproviders' : 'adminpaymentmethods';
    }

    /**
     * How many ways to pay the checkout offers people now: the Commerce providers that are published, installed,
     * fully set up and not for AI agents only - or the published classic payment methods.
     */
    #[LegacyName('ConfigboxSetupAssistant::countCheckoutPaymentMethods')]
    public function count(): int
    {
        if ($this->areThroughProviders()) {
            return \count($this->getEnabledProviders());
        }

        return (int) $this->database->getValue("SELECT COUNT(*) FROM `#__cbx_payment_methods` WHERE `published` = '1'");
    }

    /**
     * @return int How many published shipping methods there are
     */
    public function countShippingMethods(): int
    {
        return (int) $this->database->getValue("SELECT COUNT(*) FROM `#__cbx_shipping_methods` WHERE `published` = '1'");
    }

    /**
     * The ways to pay and to ship the store's checkout offers people now, by name in the admin's language - what a
     * legal text (the terms, the delivery information) is written from. The same lists the step "Payment and
     * shipping" shows. Where the platform runs the checkout (Magento), CBX does not know them.
     *
     * @return array{checkout: string, payment: list<string>, shipping: list<string>} checkout: commerce | classic |
     *                                                                                platform
     */
    #[LegacyName('ConfigboxSetupAssistant::getCheckoutMethodNames')]
    public function getMethodNames(): array
    {
        if ($this->hostCheckout->isRunByHost()) {
            return ['checkout' => 'platform', 'payment' => [], 'shipping' => []];
        }

        $commerce = $this->areThroughProviders();

        return [
            'checkout' => $commerce ? 'commerce' : 'classic',
            'payment' => $this->titlesOf($commerce ? $this->getEnabledProviders() : $this->getRecords('ConfigboxModelPaymentMethods')),
            'shipping' => $this->titlesOf($this->getRecords('ConfigboxModelShippingMethods')),
        ];
    }

    /**
     * @param array<array-key, mixed> $records
     * @return list<string> The titles of the published ones, once each
     */
    protected function titlesOf(array $records): array
    {
        $out = [];

        foreach ($records as $record) {
            if (\is_object($record) && !empty($record->published) && \trim(StepValues::text($record->title ?? '')) !== '') {
                $out[] = \trim(StepValues::text($record->title ?? ''));
            }
        }

        return \array_values(\array_unique($out));
    }

    /**
     * @return array<array-key, mixed> The Commerce payment providers the checkout offers
     */
    protected function getEnabledProviders(): array
    {
        $model = KenedoModel::getModel('ConfigboxModelPaymentProvider');

        return \method_exists($model, 'getEnabledProviders') ? StepValues::map($model->getEnabledProviders()) : [];
    }

    /**
     * @return array<array-key, mixed> A model's records, in their order
     */
    protected function getRecords(string $modelName): array
    {
        return StepValues::map(KenedoModel::getModel($modelName)->getRecords([], [], [['propertyName' => 'ordering', 'direction' => 'ASC']]));
    }
}
