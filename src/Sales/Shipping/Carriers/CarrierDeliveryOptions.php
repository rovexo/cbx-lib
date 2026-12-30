<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use KLog;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;
use Rovexo\CbxCore\Sales\Delivery\DeliveryContext;
use Rovexo\CbxCore\Sales\Delivery\DeliveryOption;
use Rovexo\CbxCore\Sales\Delivery\DeliveryOptionSource;

/**
 * The carriers' live prices as delivery options of the Commerce checkout and of quotes.
 *
 * A carrier that gives no price is left out and the reason logged: the store's own shipping
 * methods are offered beside the carriers' and stay when none answers.
 */
class CarrierDeliveryOptions implements DeliveryOptionSource
{
    /** The kind of an option that is a carrier's live price */
    public const KIND = 'carrier';

    public function __construct(
        protected CarrierAccounts $accounts,
        protected CarrierRates $rates,
        protected KeptQuotes $kept,
        protected ShipFrom $shipFrom,
        protected StateCodes $stateCodes,
        protected CurrencyRepository $currencies,
        protected CarrierAnswers $answers,
        protected FrozenParcels $frozenParcels
    ) {
    }

    public function getOptions(DeliveryContext $context): array
    {
        // A country alone has no price; some countries have no postal codes, so the city is enough
        if (!$context->hasAddress() || $context->postalCode . $context->city === '' || $context->parcels === []) {
            return [];
        }

        $accounts = $this->accounts->getActive();
        $from = ($accounts !== []) ? $this->shipFrom->getAddress() : null;
        if ($from === null) {
            return [];
        }

        $request = new RateRequest($from, $this->getDestination($context), $context->parcels, $this->getShipDate());
        $options = [];
        foreach ($this->getQuotes($request, $accounts) as $quote) {
            foreach ($quote->rates as $rate) {
                $option = $quote->account->terms->offers($rate->service) ? $this->toOption($rate, $quote->account) : null;
                if ($option !== null) {
                    $option->extra[FrozenParcels::FIELD] = $this->frozenParcels->freeze($context->parcels);
                    $options[] = $option;
                }
            }
        }

        return $options;
    }

    /**
     * @param list<CarrierAccount> $accounts
     * @return list<CarrierQuote>
     */
    protected function getQuotes(RateRequest $request, array $accounts): array
    {
        $quotes = [];
        $toAsk = [];
        foreach ($accounts as $account) {
            $quote = $this->kept->find($request, $account);
            if ($quote !== null) {
                $quotes[] = $quote;
            } else {
                $toAsk[] = $account;
            }
        }

        foreach (($toAsk !== []) ? $this->rates->ask($request, $toAsk) : [] as $quote) {
            $this->kept->keep($request, $quote);
            $this->answers->note($quote);
            if ($quote->problem !== null) {
                $this->log($quote->account, $quote->problem->getMessage(), $quote->problem->kind === CarrierProblem::NOT_SERVED ? 'debug' : 'warning');
            }
            $quotes[] = $quote;
        }

        return $quotes;
    }

    protected function toOption(CarrierRate $rate, CarrierAccount $account): ?DeliveryOption
    {
        // A price in a currency the store has no exchange rate for cannot be sold
        $currency = $this->currencies->find($rate->currency);
        $factor = ($currency !== null) ? $currency->rate : 0.0;
        if ($factor <= 0) {
            $this->log($account, 'Prices come in ' . $rate->currency . ', which is not among the store\'s currencies.', 'warning');

            return null;
        }

        $option = new DeliveryOption();
        $option->kind = self::KIND;
        // Service codes hold characters a form's values and ids should not
        $option->key = self::KIND . '-' . $account->id . '-' . \substr(\hash('sha256', $rate->service), 0, 12);
        $option->title = $rate->title;
        $option->carrier = $rate->carrier;
        $option->deliveryDays = $rate->days;
        $option->taxClassId = $account->terms->taxClassId;
        $option->ordering = $account->terms->ordering;
        $option->setPrice($account->terms->getPrice($rate->net / $factor), 0.0);
        $option->extra = [
            'carrierAccountId' => $account->id,
            'carrierModule' => $account->moduleKey,
            'carrierService' => $rate->service,
            'carrierPrice' => $rate->net,
            'carrierCurrency' => $rate->currency,
            'carrierTest' => $account->test,
        ];

        return $option;
    }

    protected function getDestination(DeliveryContext $context): Address
    {
        return new Address(
            $context->countryCode,
            $context->postalCode,
            $context->city,
            ($context->stateCode !== '') ? $this->stateCodes->shorten($context->stateCode) : $this->stateCodes->getOf($context->stateId),
            $context->street,
            $context->buyerType !== 'company'
        );
    }

    /** @return string The next working day, Y-m-d */
    protected function getShipDate(): string
    {
        return (new \DateTimeImmutable('+1 weekday'))->format('Y-m-d');
    }

    protected function log(CarrierAccount $account, string $message, string $level): void
    {
        KLog::log('Carrier "' . $account->title . '" (' . $account->moduleKey . '): ' . $message, $level);
    }
}
