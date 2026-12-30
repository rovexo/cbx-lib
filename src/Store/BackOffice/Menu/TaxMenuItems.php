<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\Menu;

use Rovexo\CbxCore\Pricing\Tax\TaxExemptions;
use Rovexo\CbxCore\Pricing\Tax\TaxFigures;
use Rovexo\CbxCore\Store\Compliance\FeatureSwitches;

/**
 * The menu's entries about tax: the figures for the VAT returns and the customers who pay no tax. They stand in the
 * Commerce group, or beside the classic checkout's orders while Commerce is off.
 */
class TaxMenuItems
{
    public function __construct(protected TaxFigures $figures, protected TaxExemptions $exemptions, protected FeatureSwitches $features)
    {
    }

    /**
     * @return array<string, array<string, mixed>> Each only while its feature is switched on (Settings, Legal and tax)
     */
    public function getItems(): array
    {
        if (!$this->figures->isOffered()) {
            return [];
        }

        $items = [];

        // The One-Stop Shop return and the EC Sales List
        if ($this->features->isFeatureOn('oss') || $this->features->isFeatureOn('eu_b2b_exemption')) {
            $items['adminossreport'] = ['title' => ['OSS_REPORT_MENU', 'VAT reports'], 'controller' => 'adminossreport'];
        }

        if ($this->exemptions->isEnabled()) {
            $items['admintaxexemptions'] = ['title' => ['TAX_EXEMPTIONS_TITLE', 'Tax exemptions'], 'controller' => 'admintaxexemptions'];
        }

        return $items;
    }
}
