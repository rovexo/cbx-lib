<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers\Modules;

use KText;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Shipping\Carriers\AccessTokens;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccount;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModule;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierProblem;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierRate;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HasFixedCurrency;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HttpAnswer;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HttpCall;
use Rovexo\CbxCore\Sales\Shipping\Carriers\RateRequest;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingEvent;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingResult;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingStatus;
use Rovexo\CbxCore\Sales\Shipping\Carriers\TracksShipments;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Parcel;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Units;

/**
 * United States Postal Service (developers.usps.com): retail prices for parcels from the USA, one parcel per call, and
 * tracking.
 */
class UspsModule implements CarrierModule, TracksShipments, HasFixedCurrency
{
    protected const HOST = 'https://apis.usps.com';

    protected const TEST_HOST = 'https://apis-tem.usps.com';

    /** Only for books, media and printed matter: a buyer must not get their price */
    protected const RESTRICTED = ['MEDIA_MAIL', 'LIBRARY_MAIL', 'BOUND_PRINTED_MATTER'];

    /** Prices of USPS's own flat-rate boxes and envelopes, which the goods are not packed in */
    protected const FLAT_RATE = ['E4', 'E6', 'E7', 'FA', 'FB', 'FE', 'FP', 'FS', 'PL', 'PM'];

    /** Numbers one tracking call takes */
    protected const TRACKING_BATCH = 35;

    public function __construct(protected AccessTokens $tokens)
    {
    }

    public function getKey(): string
    {
        return 'usps';
    }

    public function getCurrency(): string
    {
        return 'USD';
    }

    public function getTitle(): string
    {
        return 'USPS';
    }

    public function getConfigFields(): array
    {
        return [
            ['name' => 'consumer_key', 'label' => KText::_('CBX_CARRIER_USPS_KEY', 'Consumer Key'), 'type' => 'text', 'required' => true],
            ['name' => 'consumer_secret', 'label' => KText::_('CBX_CARRIER_USPS_SECRET', 'Consumer Secret'), 'type' => 'secret', 'required' => true],
        ];
    }

    public function quote(RateRequest $request, CarrierAccount $account): \Generator
    {
        if ($request->from->countryCode !== 'US') {
            throw new CarrierProblem(CarrierProblem::NOT_SERVED, 'USPS only takes parcels sent from the USA.');
        }

        $host = $account->test ? self::TEST_HOST : self::HOST;
        $token = yield from $this->getToken($host, $account);
        $groups = $request->getParcelGroups();
        $domestic = ($request->to->countryCode === 'US');

        $calls = [];
        foreach ($groups as $group) {
            $calls[] = HttpCall::postJson(
                $host . ($domestic ? '/shipments/v3/options/search' : '/international-prices/v3/total-rates/search'),
                $this->getBody($request, $group['parcel'], $domestic),
                ['Authorization' => 'Bearer ' . $token]
            );
        }
        $answers = yield $calls;

        $parts = [];
        foreach ($groups as $index => $group) {
            $parts[] = ['count' => $group['count'], 'rates' => $this->readRates($answers[$index]->json())];
        }

        return CarrierRate::addUp($parts);
    }

    public function track(array $numbers, CarrierAccount $account): \Generator
    {
        $host = $account->test ? self::TEST_HOST : self::HOST;
        $token = yield from $this->getToken($host, $account);

        $calls = [];
        foreach (\array_chunk($numbers, self::TRACKING_BATCH) as $batch) {
            $calls[] = HttpCall::postJson(
                $host . '/tracking/v3r2/tracking',
                \array_map(static fn (string $number): array => ['trackingNumber' => $number], $batch),
                ['Authorization' => 'Bearer ' . $token]
            );
        }
        $answers = yield $calls;

        $results = [];
        foreach ($answers as $answer) {
            // 404: USPS knows none of the batch. It names single unknown ones by an "error" instead of a status.
            foreach (($answer->status === 404) ? [] : $this->rowsOf($answer->json()->all()) as $item) {
                if (!$item->has('error') && $item->string('trackingNumber') !== '') {
                    $results[$item->string('trackingNumber')] = $this->readTracking($item);
                }
            }
        }

        return $results;
    }

    protected function readTracking(Row $item): TrackingResult
    {
        $events = [];
        foreach ($this->rowsOf($item->raw('trackingEvents')) as $event) {
            $events[] = new TrackingEvent(
                \str_replace('T', ' ', \substr($event->string('eventTimestamp'), 0, 19)),
                $event->string('eventType'),
                \implode(', ', \array_filter([$event->string('eventCity'), $event->string('eventState'), $event->string('eventCountry')], static fn (string $part): bool => $part !== '')),
                $this->getStatus($event->string('eventType'))
            );
        }

        $dates = $item->raw('deliveryDateExpectation');
        $dates = new Row(\is_array($dates) ? $dates : []);

        return new TrackingResult(
            $item->string('trackingNumber'),
            $this->getStatus($item->string('statusCategory')),
            $events,
            $dates->string('predictedDeliveryDate', $dates->string('expectedDeliveryDate', $dates->string('guaranteedDeliveryDate')))
        );
    }

    /**
     * USPS names categories and events in words.
     */
    protected function getStatus(string $text): TrackingStatus
    {
        $text = \strtolower($text);

        return match (true) {
            $text === '' => TrackingStatus::Unknown,
            \str_contains($text, 'pre-shipment') || \str_contains($text, 'label created') || \str_contains($text, 'awaiting item') => TrackingStatus::Announced,
            \str_contains($text, 'return') => TrackingStatus::Returned,
            \str_contains($text, 'out for delivery') || \str_contains($text, 'out-for-delivery') => TrackingStatus::OutForDelivery,
            \str_contains($text, 'available for pickup') => TrackingStatus::ReadyForPickup,
            \str_contains($text, 'alert') || \str_contains($text, 'attempt') || \str_contains($text, 'undeliverable') || \str_contains($text, 'refused') => TrackingStatus::Problem,
            \str_starts_with($text, 'delivered') => TrackingStatus::Delivered,
            default => TrackingStatus::InTransit,
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function getBody(RateRequest $request, Parcel $parcel, bool $domestic): array
    {
        [$length, $width, $height] = \array_map(static fn (float $side): float => \round(Units::toInches($side), 2), $parcel->size->sorted());

        $measures = [
            'weight' => \round(Units::toPounds($parcel->weight), 4),
            'length' => $length,
            'width' => $width,
            'height' => $height,
            'mailingDate' => $request->shipDate,
        ];
        $origin = \substr($request->from->plainPostalCode(), 0, 5);

        return $domestic
            ? [
                'originZIPCode' => $origin,
                'destinationZIPCode' => \substr($request->to->plainPostalCode(), 0, 5),
                'packageDescription' => $measures + ['mailClass' => 'ALL_OUTBOUND'],
                'pricingOptions' => [['priceType' => 'RETAIL']],
            ]
            : $measures + [
                'originZIPCode' => $origin,
                'destinationCountryCode' => $request->to->countryCode,
                'foreignPostalCode' => $request->to->plainPostalCode(),
                'priceType' => 'RETAIL',
                'mailClass' => 'ALL',
            ];
    }

    /**
     * One rate per mail class: the lowest of those that fit goods in their own box. Within the USA the options come per
     * mail class and with the days, abroad as one list without.
     *
     * @return list<CarrierRate>
     */
    protected function readRates(Row $answer): array
    {
        $options = $this->rowsOf($answer->raw('rateOptions'));
        foreach ($this->rowsOf($answer->raw('pricingOptions')) as $pricing) {
            foreach ($this->rowsOf($pricing->raw('shippingOptions')) as $shipping) {
                \array_push($options, ...$this->rowsOf($shipping->raw('rateOptions')));
            }
        }

        $best = [];
        foreach ($options as $option) {
            $price = $option->float('totalBasePrice');
            $rate = $this->rowsOf($option->raw('rates'))[0] ?? null;
            if ($rate === null || $price <= 0) {
                continue;
            }
            $class = $rate->string('mailClass');
            if (!$this->isForGoods($class, $rate)) {
                continue;
            }
            if (!isset($best[$class]) || $price < $best[$class]->net) {
                $best[$class] = new CarrierRate($class, $this->getServiceTitle($class, $rate->string('productName')), 'USPS', $price, 'USD', 0.0, $this->readDays($option));
            }
        }

        return \array_values($best);
    }

    /**
     * Whether a buyer may be offered it: not a price for media mail, envelopes, USPS's own boxes, or parcels brought to
     * a sorting centre.
     */
    protected function isForGoods(string $class, Row $rate): bool
    {
        return !\in_array($class, self::RESTRICTED, true)
            && !\in_array($rate->string('rateIndicator'), self::FLAT_RATE, true)
            && !\in_array($rate->string('processingCategory'), ['FLATS', 'LETTERS'], true)
            && \in_array($rate->string('destinationEntryFacilityType', 'NONE'), ['', 'NONE', 'INTERNATIONAL_SERVICE_CENTER'], true);
    }

    /** "2 Days" */
    protected function readDays(Row $option): ?int
    {
        $commitment = $option->raw('commitment');
        $name = \is_array($commitment) ? (new Row($commitment))->string('name') : '';

        return (\preg_match('/^(\d+)/', $name, $match) === 1) ? (int) $match[1] : null;
    }

    protected function getServiceTitle(string $class, string $name): string
    {
        return ($name !== '') ? $name : \ucwords(\strtolower(\str_replace('_', ' ', $class)));
    }

    /**
     * @return \Generator<int, list<HttpCall>, list<HttpAnswer>, string>
     */
    protected function getToken(string $host, CarrierAccount $account): \Generator
    {
        $key = $account->need('consumer_key');
        $secret = $account->need('consumer_secret');
        $cacheKey = \hash('sha256', $host . '|' . $key . '|' . $secret);
        $token = $this->tokens->find($cacheKey);

        if ($token === null) {
            $answers = yield [HttpCall::postJson($host . '/oauth2/v3/token', ['client_id' => $key, 'client_secret' => $secret, 'grant_type' => 'client_credentials'])];
            $answer = $answers[0]->json();
            $token = $answer->string('access_token');
            $this->tokens->keep($cacheKey, $token, $answer->int('expires_in'));
        }

        return $token;
    }

    /**
     * @return list<Row>
     */
    protected function rowsOf(mixed $value): array
    {
        return \is_array($value) ? \array_values(\array_map(static fn (array $row): Row => new Row($row), \array_filter($value, '\is_array'))) : [];
    }
}
