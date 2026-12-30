<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use CbSettings;
use ConfigboxCurrencyHelper;
use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Address;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Size;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Units;

/**
 * What the dispatch screens and papers say about orders and parcels, in the store's own units.
 */
class DispatchTexts
{
    /** Countries whose addresses are written with the state */
    protected const STATE_COUNTRIES = ['US', 'CA', 'AU', 'BR', 'MX', 'IN'];

    public function __construct(protected DispatchFeatures $features, protected Customs $customs)
    {
    }

    /** @return string "Today", "3 days" */
    public function getWaiting(DispatchOrder $order): string
    {
        $since = \strtotime($order->row->string('created_at') . ' UTC');
        $days = ($since !== false) ? (int) \floor((\time() - $since) / 86400) : 0;

        return match (true) {
            $days < 1 => KText::_('CBX_DISPATCH_TODAY', 'Today'),
            $days === 1 => KText::_('CBX_DISPATCH_ONE_DAY', '1 day'),
            default => \sprintf(KText::_('CBX_DISPATCH_DAYS', '%s days'), $days),
        };
    }

    /** @return string "10115 Berlin, Germany" */
    public function getPlace(DispatchOrder $order): string
    {
        return \implode(', ', \array_filter([\trim($order->shipTo->postalCode . ' ' . $order->shipTo->city), $order->countryName], static fn (string $part): bool => $part !== ''));
    }

    /**
     * @return list<string> The address as it stands on a parcel
     */
    public function getAddressLines(Address $address, string $countryName): array
    {
        $lines = [$address->company, $address->name, $address->street, $address->street2, \trim($address->postalCode . ' ' . $address->city . (($address->state !== '' && \in_array($address->countryCode, self::STATE_COUNTRIES, true)) ? ' ' . $address->state : '')), $countryName];

        return \array_values(\array_unique(\array_filter($lines, static fn (string $line): bool => $line !== '')));
    }

    /**
     * @return array{text: string, tone: string} tone: neutral | attention
     */
    public function getState(DispatchOrder $order): array
    {
        if ($this->features->hasLabels() && $this->customs->isMissing($order)) {
            return ['text' => KText::_('CBX_DISPATCH_STATE_CUSTOMS', 'Customs details missing'), 'tone' => 'attention'];
        }

        return ['tone' => 'neutral', 'text' => match (true) {
            $order->isPickup() => KText::_('CBX_DISPATCH_STATE_PICKUP', 'To be picked up'),
            $order->countSent() > 0 => KText::_('CBX_ORDER_STATUS_PARTLY_SHIPPED', 'Partly shipped'),
            $order->getPackages(Package::PACKED) !== [] => KText::_('CBX_DISPATCH_STATE_PARTLY_PACKED', 'Partly packed'),
            $order->getPackages(Package::DRAFT) !== [] => KText::_('CBX_DISPATCH_STATE_PACKING', 'Being packed'),
            $order->row->string('pick_list_at') !== '' => KText::_('CBX_DISPATCH_STATE_PICKED', 'Pick list printed'),
            default => KText::_('CBX_DISPATCH_STATE_READY', 'Ready to pack'),
        }];
    }

    public function countPieces(int $pieces): string
    {
        return ($pieces === 1) ? KText::_('CBX_DISPATCH_ONE_PIECE', '1 piece') : \sprintf(KText::_('CBX_DISPATCH_PIECES', '%s pieces'), $pieces);
    }

    public function countParcels(int $parcels): string
    {
        return ($parcels === 1) ? KText::_('CBX_DISPATCH_ONE_PARCEL', '1 parcel') : \sprintf(KText::_('CBX_DISPATCH_PARCELS', '%s parcels'), $parcels);
    }

    /** @return string "2.5 kg", '' for an unknown weight */
    public function getWeight(float $kilograms): string
    {
        return ($kilograms > 0) ? $this->toNumber($this->fromKilograms($kilograms)) . ' ' . $this->getWeightUnit() : '';
    }

    /** @return string "40 × 30 × 20 cm", '' for an unknown size */
    public function getSize(Size $size): string
    {
        return $size->isComplete()
            ? \implode(' × ', \array_map(fn (float $side): string => $this->toNumber($this->fromCentimetres($side)), [$size->length, $size->width, $size->height])) . ' ' . $this->getLengthUnit()
            : '';
    }

    /**
     * @param array<int, int> $items Line id => pieces
     * @return string "2 × LED work light, 1 × Workshop stool"
     */
    public function getContents(DispatchOrder $order, array $items): string
    {
        $words = [];
        foreach ($items as $lineId => $pieces) {
            $words[] = $pieces . ' × ' . ($order->lines[$lineId]->title ?? '?');
        }

        return \implode(', ', $words);
    }

    /** @return string For an input field: '' where nothing is known */
    public function toField(float $value): string
    {
        return ($value > 0) ? $this->toNumber($value) : '';
    }

    public function fromCentimetres(float $centimetres): float
    {
        return Units::fromCentimetres($centimetres, $this->getLengthUnit());
    }

    public function fromKilograms(float $kilograms): float
    {
        return Units::fromKilograms($kilograms, $this->getWeightUnit());
    }

    public function toCentimetres(float $value): float
    {
        return Units::toCentimetres($value, $this->getLengthUnit());
    }

    public function toKilograms(float $value): float
    {
        return Units::toKilograms($value, $this->getWeightUnit());
    }

    /** @return string The store's unit, centimetres where it has none that is known */
    public function getLengthUnit(): string
    {
        $unit = $this->getSetting('dimensionunits');

        return Units::isLength($unit) ? $unit : 'cm';
    }

    public function getWeightUnit(): string
    {
        $unit = $this->getSetting('weightunits');

        return Units::isWeight($unit) ? $unit : 'kg';
    }

    public function getMoney(float $amount, string $currency): string
    {
        return ConfigboxCurrencyHelper::getFormattedIn($amount, $currency);
    }

    public function getDate(string $utc): string
    {
        return ($utc !== '') ? KenedoTimeHelper::getFormatted($utc, 'date') : '';
    }

    /** @return string Day and time in the reader's time zone */
    public function getTime(string $utc): string
    {
        return ($utc !== '') ? KenedoTimeHelper::getFormatted($utc) : '';
    }

    /** @return string Why no label can be bought, for the staff */
    public function getProblem(LabelPlan $plan): string
    {
        $problem = match ($plan->problem) {
            LabelPlan::NO_SIZE => KText::_('CBX_LABEL_PROBLEM_SIZE', 'Enter the size and the weight of every parcel to see the price of the carrier.'),
            LabelPlan::NO_CUSTOMS => KText::_('CBX_DISPATCH_STATE_CUSTOMS', 'Customs details missing'),
            LabelPlan::NO_ADDRESS => KText::_('CBX_LABEL_PROBLEM_FROM', 'Your own address is not complete. Enter it in the store information.'),
            LabelPlan::PICKUP => KText::_('CBX_DISPATCH_STATE_PICKUP', 'To be picked up'),
            LabelPlan::NO_PRICE => KText::_('CBX_LABEL_PROBLEM_PRICE', 'No carrier has a price for these parcels.'),
            LabelPlan::NOTHING => KText::_('CBX_DISPATCH_NOTHING_PACKED', 'There is nothing in the parcels yet.'),
            default => '',
        };

        return ($plan->detail !== '' && $problem !== '') ? $problem . ' ' . $plan->detail : $problem;
    }

    /** @return string What a parcel goes with: "USPS, Ground Advantage" */
    public function getService(Package $package): string
    {
        return \implode(', ', \array_unique(\array_filter([$package->carrier, $package->serviceTitle], static fn (string $part): bool => $part !== '')));
    }

    protected function toNumber(float $value): string
    {
        return \rtrim(\rtrim(\number_format($value, 2, '.', ''), '0'), '.');
    }

    protected function getSetting(string $name): string
    {
        $value = CbSettings::getInstance()->get($name);

        return \is_scalar($value) ? (string) $value : '';
    }
}
