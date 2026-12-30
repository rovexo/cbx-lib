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

/**
 * Canada Post (its developer portal of 2026): prices for parcels from Canada, one parcel per call, and tracking.
 * Test and live share one address; the key decides. The test system answers every call with the same example.
 */
class CanadaPostModule implements CarrierModule, TracksShipments, HasFixedCurrency
{
    protected const HOST = 'https://api.canadapost-postescanada.ca/prod/devportal-portaildesdeveloppeurs';

    public function __construct(protected AccessTokens $tokens)
    {
    }

    public function getKey(): string
    {
        return 'canadapost';
    }

    public function getCurrency(): string
    {
        return 'CAD';
    }

    public function getTitle(): string
    {
        return 'Canada Post';
    }

    public function getConfigFields(): array
    {
        return [
            ['name' => 'api_key', 'label' => KText::_('CBX_CARRIER_CANADAPOST_KEY', 'API Key'), 'type' => 'text', 'required' => true],
            ['name' => 'api_secret', 'label' => KText::_('CBX_CARRIER_CANADAPOST_SECRET', 'API Secret'), 'type' => 'secret', 'required' => true],
            ['name' => 'customer_number', 'label' => KText::_('CBX_CARRIER_CANADAPOST_CUSTOMER', 'Customer number'), 'type' => 'text',
                'tooltip' => KText::_('CBX_CARRIER_CANADAPOST_CUSTOMER_TIP', 'With it Canada Post gives the prices of your account, without it those everybody pays at the counter.')],
            ['name' => 'contract_number', 'label' => KText::_('CBX_CARRIER_CANADAPOST_CONTRACT', 'Contract number'), 'type' => 'text'],
        ];
    }

    public function quote(RateRequest $request, CarrierAccount $account): \Generator
    {
        if ($request->from->countryCode !== 'CA') {
            throw new CarrierProblem(CarrierProblem::NOT_SERVED, 'Canada Post only takes parcels sent from Canada.');
        }

        $headers = yield from $this->getHeaders($account);
        $groups = $request->getParcelGroups();
        $calls = [];
        foreach ($groups as $group) {
            $calls[] = HttpCall::postJson(self::HOST . '/rating/v1/prices', $this->getBody($request, $group['parcel'], $account), $headers);
        }
        $answers = yield $calls;

        $parts = [];
        foreach ($groups as $index => $group) {
            $parts[] = ['count' => $group['count'], 'rates' => $this->readRates($answers[$index]->json(), $account)];
        }

        return CarrierRate::addUp($parts);
    }

    public function track(array $numbers, CarrierAccount $account): \Generator
    {
        $headers = yield from $this->getHeaders($account);
        $answers = yield \array_map(static fn (string $number): HttpCall => HttpCall::get(self::HOST . '/tracking/v1/pins/' . \rawurlencode($number) . '/details', $headers), $numbers);

        $results = [];
        foreach ($numbers as $index => $number) {
            // A number Canada Post does not know (yet) says nothing about the others
            if ($answers[$index]->status !== 404) {
                $results[$number] = $this->readTracking($number, $answers[$index]->json());
            }
        }

        return $results;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getBody(RateRequest $request, Parcel $parcel, CarrierAccount $account): array
    {
        [$length, $width, $height] = \array_map(static fn (float $side): float => \round($side, 1), $parcel->size->sorted());
        $to = $request->to;

        $body = [
            'quoteType' => ($account->get('customer_number') !== '') ? 'commercial' : 'counter',
            'expectedMailingDate' => $request->shipDate,
            'parcelCharacteristics' => [
                'weight' => \round($parcel->weight, 3),
                'dimensions' => ['length' => $length, 'width' => $width, 'height' => $height],
            ],
            'originPostalCode' => $request->from->plainPostalCode(),
            'destination' => match ($to->countryCode) {
                'CA' => ['domestic' => ['postalCode' => $to->plainPostalCode()]],
                'US' => ['unitedStates' => ['zipCode' => $to->plainPostalCode()]],
                default => ['international' => ['countryCode' => $to->countryCode]],
            },
        ];
        if ($account->get('customer_number') !== '') {
            $body['customerNumber'] = $account->get('customer_number');
            if ($account->get('contract_number') !== '') {
                $body['contractId'] = $account->get('contract_number');
            }
        }

        return $body;
    }

    /**
     * @return list<CarrierRate>
     */
    protected function readRates(Row $answer, CarrierAccount $account): array
    {
        $rates = [];
        foreach ($answer->all() as $entry) {
            if (!\is_array($entry)) {
                continue;
            }
            $service = new Row($entry);
            $price = $this->rowOf($service->raw('priceDetails'));
            $tax = 0.0;
            foreach ($this->rowOf($price->raw('taxes'))->all() as $part) {
                $tax += $this->rowOf($part)->float('amt');
            }
            // "due" has the tax in it
            $net = $price->float('due') - $tax;
            if ($net > 0) {
                $rates[] = new CarrierRate(
                    $service->string('serviceCode'),
                    $service->string('serviceName'),
                    'Canada Post',
                    \round($net, 4),
                    'CAD',
                    $tax,
                    $this->rowOf($service->raw('serviceStandard'))->intOrNull('expectedTransitTime'),
                    ($account->get('customer_number') !== '') ? CarrierRate::BASIS_NEGOTIATED : CarrierRate::BASIS_LIST
                );
            }
        }

        return $rates;
    }

    protected function readTracking(string $number, Row $answer): TrackingResult
    {
        $events = [];
        $list = $answer->raw('significantEvents');
        foreach (\is_array($list) ? $list : [] as $entry) {
            $event = $this->rowOf($entry);
            $text = $event->string('eventDescription');
            $events[] = new TrackingEvent(
                \trim($event->string('eventDate') . ' ' . $event->string('eventTime')),
                $text,
                \implode(', ', \array_filter([$event->string('eventSite'), $event->string('eventProvince')], static fn (string $part): bool => $part !== '')),
                $this->getStatus($text)
            );
        }
        \usort($events, static fn (TrackingEvent $a, TrackingEvent $b): int => $b->at <=> $a->at);

        $status = ($answer->string('actualDeliveryDate') !== '') ? TrackingStatus::Delivered : ($events[0]->status ?? TrackingStatus::Unknown);

        return new TrackingResult($number, $status, $events, $answer->string('expectedDeliveryDate'));
    }

    /**
     * Canada Post names what happened in words.
     */
    protected function getStatus(string $text): TrackingStatus
    {
        $text = \strtolower($text);

        return match (true) {
            \str_contains($text, 'electronic information submitted') => TrackingStatus::Announced,
            \str_contains($text, 'return') => TrackingStatus::Returned,
            \str_contains($text, 'out for delivery') => TrackingStatus::OutForDelivery,
            \str_contains($text, 'pickup') || \str_contains($text, 'pick up') => TrackingStatus::ReadyForPickup,
            \str_contains($text, 'attempt') || \str_contains($text, 'refused') || \str_contains($text, 'delay') => TrackingStatus::Problem,
            \str_contains($text, 'delivered') => TrackingStatus::Delivered,
            default => TrackingStatus::InTransit,
        };
    }

    /**
     * @return \Generator<int, list<HttpCall>, list<HttpAnswer>, array<string, string>>
     */
    protected function getHeaders(CarrierAccount $account): \Generator
    {
        $key = $account->need('api_key');
        $secret = $account->need('api_secret');
        $cacheKey = \hash('sha256', 'canadapost|' . $key . '|' . $secret);
        $token = $this->tokens->find($cacheKey);

        if ($token === null) {
            $answers = yield [HttpCall::postForm(self::HOST . '/cpc-api-native-oauth-provider/oauth2/token', [
                'grant_type' => 'client_credentials', 'scope' => 'merchant', 'client_id' => $key, 'client_secret' => $secret,
            ])];
            $answer = $answers[0]->json();
            $token = $answer->string('access_token');
            $this->tokens->keep($cacheKey, $token, $answer->int('expires_in'));
        }

        return ['Authorization' => 'Bearer ' . $token, 'Accept-Language' => 'en-CA'];
    }

    protected function rowOf(mixed $value): Row
    {
        return new Row(\is_array($value) ? $value : []);
    }
}
