<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;

/**
 * Whether the store's tax figures are ConfigBox's to give.
 *
 * The VAT reports (One-Stop Shop return, EC Sales List), tax exemptions, the One-Stop Shop settings and their
 * dashboard warnings and setup checks all ask here, so that the menu, the controllers and the settings agree.
 *
 * Event: onConfigboxTaxReportIsOffered(&$offered) - a customization answers otherwise.
 */
class TaxFigures
{
    public function __construct(protected HostCommerce $commerce)
    {
    }

    /**
     * Whether ConfigBox offers its tax figures here. Not where the host has the checkout: it computes the tax of the
     * orders with its own rules and ConfigBox keeps only mirrors of them - the figures would not be the store's.
     */
    #[LegacyName('ConfigboxTaxReport::isOffered')]
    public function isOffered(): bool
    {
        return (bool) $this->askObservers(!$this->commerce->hostOwnsCheckout());
    }

    /**
     * Lets the store's observers of onConfigboxTaxReportIsOffered have their say.
     *
     * @return mixed What they left in its place
     */
    protected function askObservers(mixed $offered): mixed
    {
        KenedoObserver::triggerEvent('onConfigboxTaxReportIsOffered', [&$offered]);

        return $offered;
    }
}
