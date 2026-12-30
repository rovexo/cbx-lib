<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;
use Rovexo\CbxCore\Pricing\PriceFormatter;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Parcel;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Size;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Units;

/**
 * "Try it" at a carrier account: what the carrier charges for one parcel to an address, and what buyers would pay.
 */
class CarrierTrial
{
    public function __construct(
        protected CarrierAccounts $accounts,
        protected CarrierRates $rates,
        protected CarrierModules $modules,
        protected CarrierAnswers $answers,
        protected ShipFrom $shipFrom,
        protected CurrencyRepository $currencies,
        protected PriceFormatter $prices
    ) {
    }

    /**
     * The parcel that is sent, in the store's unit of length.
     *
     * @return array{length: float, width: float, height: float, unit: string}
     */
    public function getParcel(string $lengthUnit): array
    {
        if (\in_array(\strtolower($lengthUnit), ['in', 'inch', 'inches', '"', 'ft', 'foot', 'feet', "'"], true)) {
            return ['length' => 16.0, 'width' => 12.0, 'height' => 8.0, 'unit' => 'in'];
        }

        return ['length' => 40.0, 'width' => 30.0, 'height' => 20.0, 'unit' => 'cm'];
    }

    /**
     * The account as the form has it, saved or not. A secret the form left alone is the stored one.
     *
     * @param array<string, string> $typed The module's settings by name
     */
    public function getTypedAccount(int $accountId, string $moduleKey, array $typed, bool $test, SellingTerms $terms): CarrierAccount
    {
        $saved = ($accountId > 0) ? $this->accounts->find($accountId) : null;
        $settings = [];
        foreach ($this->modules->find($moduleKey)?->getConfigFields() ?? [] as $field) {
            $name = \is_scalar($field['name'] ?? null) ? (string) $field['name'] : '';
            $stored = ($saved !== null && $saved->moduleKey === $moduleKey) ? $saved->get($name) : '';
            $isSecret = ($field['type'] ?? '') === 'secret';
            $settings[$name] = (!isset($typed[$name]) || ($isSecret && \trim($typed[$name]) === '')) ? $stored : $typed[$name];
        }

        return new CarrierAccount($accountId, $moduleKey, ($saved !== null) ? $saved->title : '', $settings, $test, $terms);
    }

    /**
     * @param float $weight In $weightUnit
     *
     * @return array{ok: bool, message: string, rates: list<array{service: string, title: string, carrier: string, days: int|null, price: string, sells: string}>}
     */
    public function run(CarrierAccount $account, Address $to, float $weight, string $weightUnit, string $lengthUnit): array
    {
        $from = $this->shipFrom->getAddress();
        if ($from === null) {
            return $this->fail(KText::_('CBX_CARRIER_CHECK_NO_START', 'Store Information has no address yet. Carriers need to know where your parcels start.'));
        }
        if ($weight <= 0) {
            return $this->fail(KText::_('CBX_CARRIER_TRY_WEIGHT', 'Enter the weight of the parcel.'));
        }
        $side = $this->getParcel($lengthUnit);
        $size = new Size(...\array_map(static fn (float $value): float => Units::toCentimetres($value, $side['unit']), [$side['length'], $side['width'], $side['height']]));
        $request = new RateRequest($from, $to, [new Parcel(Units::toKilograms($weight, $weightUnit), $size)], (new \DateTimeImmutable('+1 weekday'))->format('Y-m-d'));

        $quote = $this->rates->ask($request, [$account])[0] ?? null;
        if ($quote === null) {
            return $this->fail(KText::_('CBX_CARRIER_TRY_NOTHING', 'The carrier has no price for this parcel.'));
        }
        if ($this->isSaved($account)) {
            $this->answers->note($quote);
        }
        if ($quote->problem !== null) {
            return $this->fail($this->getProblemText($quote->problem));
        }
        $rates = \array_map(fn (CarrierRate $rate): array => $this->describe($rate, $account->terms), $quote->rates);
        $count = \count($rates);
        if ($count === 0) {
            return $this->fail(KText::_('CBX_CARRIER_TRY_NOTHING', 'The carrier has no price for this parcel.'));
        }

        return [
            'ok' => true,
            'message' => ($count === 1)
                ? KText::_('CBX_CARRIER_TRY_FOUND_ONE', 'The carrier answered with one service.')
                : \sprintf(KText::_('CBX_CARRIER_TRY_FOUND', 'The carrier answered with %s services. Tick the ones buyers can choose.'), (string) $count),
            'rates' => $rates,
        ];
    }

    /** @return bool Whether these are the settings in use, so that the answer says something about them */
    protected function isSaved(CarrierAccount $account): bool
    {
        $saved = ($account->id > 0) ? $this->accounts->find($account->id) : null;

        return $saved !== null && $saved->moduleKey === $account->moduleKey && $saved->test === $account->test
            && $this->modules->getChanged($account->moduleKey, $saved, $account) === [];
    }

    /**
     * @return array{service: string, title: string, carrier: string, days: int|null, price: string, sells: string}
     */
    protected function describe(CarrierRate $rate, SellingTerms $terms): array
    {
        $factor = $this->currencies->find($rate->currency)->rate ?? 0.0;
        $base = $this->currencies->getBase();

        return [
            'service' => $rate->service,
            'title' => $rate->title,
            'carrier' => $rate->carrier,
            'days' => $rate->days,
            'price' => ($factor > 0) ? $this->prices->formatIn($rate->net, $rate->currency) : \number_format($rate->net, 2) . ' ' . $rate->currency,
            'sells' => ($factor > 0 && $base !== null)
                ? $this->prices->formatIn($terms->getPrice($rate->net / $factor), $base->code)
                : \sprintf(KText::_('CBX_CARRIER_TRY_NO_RATE', 'No exchange rate for %s'), $rate->currency),
        ];
    }

    protected function getProblemText(CarrierProblem $problem): string
    {
        $text = match ($problem->kind) {
            CarrierProblem::SETTINGS => KText::_('CBX_CARRIER_TRY_SETTINGS', 'The carrier does not accept the settings: %s'),
            CarrierProblem::NOT_SERVED => KText::_('CBX_CARRIER_TRY_NOT_SERVED', 'The carrier has no price for this parcel: %s'),
            CarrierProblem::UNREACHABLE => KText::_('CBX_CARRIER_TRY_UNREACHABLE', 'The carrier did not answer. Try it again in a moment. %s'),
            default => KText::_('CBX_CARRIER_TRY_ERROR', 'The carrier answered with an error: %s'),
        };

        return \trim(\sprintf($text, $problem->getMessage()));
    }

    /**
     * @return array{ok: bool, message: string, rates: list<array{service: string, title: string, carrier: string, days: int|null, price: string, sells: string}>}
     */
    protected function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'rates' => []];
    }
}
