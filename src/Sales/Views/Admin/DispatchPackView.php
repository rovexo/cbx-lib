<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Views\Admin;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModules;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Customs;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchLine;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrder;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrders;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelPlan;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Labels;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Package;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\PackingSuggestion;

/**
 * Packing an order: its parcels, where they go, and their labels or tracking numbers. Parts to override alone:
 * `parcels` with `parcel` and `item`, `packed` (parcels that are ready), `address`, `label` (with an account that makes
 * labels), `own` (a label made elsewhere, or none).
 */
#[LegacyName('ConfigboxViewAdmindispatchpack')]
class DispatchPackView extends DispatchScreen
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admindispatchpack';

    /** Set by the controller */
    public ?DispatchOrder $order = null;

    /** @var list<Package> The parcels being packed: begun ones, or as suggested */
    public array $packages = [];

    /** @var bool Whether the parcels are a suggestion nobody has touched */
    public bool $isSuggested = false;

    /** For the parts `parcel` and `item`: the key of the parcel in $packages, and the line */
    public int $key = 0;

    public ?DispatchLine $line = null;

    /** @var bool Whether size and weight are asked for: carriers need them, others need not be bothered */
    public bool $showMeasures = false;

    /** The services and prices, null in a store without labels */
    public ?LabelPlan $plan = null;

    public bool $needsCustoms = false;

    public bool $lacksCustoms = false;

    /** What the buyer chose: carrierPrice, carrierCurrency ... */
    public Row $chosen;

    public int $nextId = 0;

    /** @var list<string> Names offered in the field "Carrier" */
    public array $carrierNames = [];

    /** @return string */
    public function getPageTitle()
    {
        return ($this->order !== null) ? \sprintf(KText::_('CBX_PACK_TITLE', 'Pack order %s'), $this->order->getNumber()) : KText::_('CBX_DISPATCH', 'Dispatch');
    }

    public function prepareTemplateVars(): void
    {
        parent::prepareTemplateVars();
        $this->chosen = new Row([]);
        if ($this->order === null) {
            return;
        }
        $this->isSuggested = $this->order->getPackages(Package::DRAFT) === [];
        $this->packages = Cbx::get(PackingSuggestion::class)->getOpenPackages($this->order);
        $labels = $this->features->hasLabels() && !$this->order->isPickup();
        $this->showMeasures = $labels || \array_filter($this->packages, static fn (Package $package): bool => $package->size->isComplete() || $package->weight > 0) !== [];
        $this->nextId = Cbx::get(DispatchOrders::class)->getNextAfter($this->order->getId());

        if ($labels) {
            $service = Cbx::get(Labels::class);
            $this->chosen = $service->getChosen($this->order);
            $this->plan = $service->plan([$this->order], [$this->order->getId() => $this->packages], true)[$this->order->getId()];
            $this->needsCustoms = Cbx::get(Customs::class)->isNeeded($this->order);
            $this->lacksCustoms = $this->needsCustoms && Cbx::get(Customs::class)->isMissing($this->order);
        }

        $names = ['DHL', 'DPD', 'FedEx', 'GLS', 'UPS'];
        if ($this->order->delivery !== null && $this->order->delivery->carrier !== '') {
            $names[] = $this->order->delivery->carrier;
        }
        foreach (Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccounts::class)->getActive() as $account) {
            $names[] = (string) Cbx::get(CarrierModules::class)->find($account->moduleKey)?->getTitle();
        }
        $names = \array_unique(\array_filter($names, static fn (string $name): bool => $name !== ''));
        \natcasesort($names);
        $this->carrierNames = \array_values($names);
    }

    /** @return float What the buyer paid for the delivery, before tax, in the order's currency */
    public function getPaidDelivery(): float
    {
        return $this->order->delivery->net ?? 0.0;
    }

    /** @return string The name of a form field of the parcel the parts draw now */
    public function getFieldName(string $name): string
    {
        return 'package[' . $this->key . '][' . $name . ']';
    }

    /** @return string "Parcel 3": the open parcels are counted on from those that are packed */
    public function getParcelName(int $key): string
    {
        $packed = ($this->order !== null) ? \count($this->order->getPackages(Package::PACKED, Package::HANDED_OVER)) : 0;

        return \sprintf(KText::_('CBX_PACK_PARCEL_N', 'Parcel %s'), $packed + $key + 1);
    }

    /** @return array<int, int> Line id => pieces that would be in no parcel */
    public function getLoosePieces(): array
    {
        return ($this->isSuggested || $this->order === null) ? [] : $this->order->getLoosePieces();
    }
}
