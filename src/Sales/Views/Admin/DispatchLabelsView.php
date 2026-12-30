<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrder;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelPlan;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Package;

/**
 * Labels of several orders: first the prices (part `prices`), afterwards the labels (part `ready`).
 */
#[LegacyName('ConfigboxViewAdmindispatchlabels')]
class DispatchLabelsView extends DispatchScreen
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admindispatchlabels';

    /** @var array<int, LabelPlan> By order id; set by the controller, none where labels are shown that exist */
    public array $plans = [];

    /** @var list<array{order: DispatchOrder, package: Package, position: int, of: int}> Labels that are ready */
    public array $ready = [];

    /** @return string */
    public function getPageTitle()
    {
        return ($this->plans !== []) ? KText::_('CBX_LABELS_BUY_TITLE', 'Buy labels') : KText::_('CBX_LABELS_READY_TITLE', 'Labels');
    }

    /**
     * @return list<LabelPlan> Those labels can be bought for
     */
    public function getBuyable(): array
    {
        return \array_values(\array_filter($this->plans, static fn (LabelPlan $plan): bool => $plan->chosen !== null));
    }

    /**
     * @return array<string, float> Currency => sum: carriers charge in their own
     */
    public function getTotals(): array
    {
        $totals = [];
        foreach ($this->getBuyable() as $plan) {
            if ($plan->chosen !== null) {
                $currency = $plan->chosen->rate->currency;
                $totals[$currency] = \round(($totals[$currency] ?? 0.0) + $plan->chosen->rate->net, 2);
            }
        }

        return $totals;
    }

    /** @return string "€ 23.16", or several joined */
    public function getTotalText(): string
    {
        $parts = [];
        foreach ($this->getTotals() as $currency => $total) {
            $parts[] = $this->texts->getMoney($total, $currency);
        }

        return \implode(' + ', $parts);
    }
}
