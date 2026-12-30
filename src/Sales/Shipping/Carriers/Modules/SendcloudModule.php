<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers\Modules;

use KText;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Address;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccount;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModule;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierProblem;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierRate;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HttpAnswer;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HttpCall;
use Rovexo\CbxCore\Sales\Shipping\Carriers\RateRequest;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingEvent;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingResult;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingStatus;
use Rovexo\CbxCore\Sales\Shipping\Carriers\TracksShipments;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\BooksPickups;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\CustomsDeclaration;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\CustomsItem;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Label;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelPaper;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelRequest;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\MakesLabels;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\PickupOffer;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\PickupRequest;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Parcel;

/**
 * Sendcloud (sendcloud.com): prices of the European carriers a store switched on there. It has no test system: asking
 * for prices is free, and keys that may only read are enough; labels and pick-ups need keys that may write. It tells the status only of parcels it knows: those with a
 * label from there, or registered there for tracking.
 */
class SendcloudModule implements CarrierModule, TracksShipments, MakesLabels, BooksPickups
{
    protected const HOST = 'https://panel.sendcloud.sc/api/v3';

    /** Events about claims and Sendcloud's own bookkeeping, not about where the parcel is */
    protected const NOT_THE_PARCEL = ['claim', 'internal'];

    /** What an event tells besides the phase and that is no reason to act: a late parcel still comes */
    protected const NO_PROBLEM = [
        '', 'none', 'changed', 'relabelled', 'claim', 'claimable', 'customer_support', 'cancellation_failed', 'unknown',
        'delay_unknown', 'delivery_delay', 'handover_delay', 'sorting_delay',
    ];

    /** What Sendcloud calls the contents customs is told about */
    protected const EXPORT_REASONS = [
        'merchandise' => 'commercial_goods', 'sample' => 'commercial_sample', 'gift' => 'gift', 'returned_goods' => 'returned_goods', 'documents' => 'documents',
    ];

    /** Seconds for calls that cost money */
    protected const PATIENCE = 40;

    /** Sendcloud's own entries that carry nothing */
    protected const NO_CARRIERS = ['sendcloud', 'test_carrier'];

    public function getKey(): string
    {
        return 'sendcloud';
    }

    public function getTitle(): string
    {
        return 'Sendcloud';
    }

    public function getConfigFields(): array
    {
        return [
            ['name' => 'public_key', 'label' => KText::_('CBX_CARRIER_SENDCLOUD_PUBLIC', 'Public Key'), 'type' => 'text', 'required' => true],
            ['name' => 'secret_key', 'label' => KText::_('CBX_CARRIER_SENDCLOUD_SECRET', 'Secret Key'), 'type' => 'secret', 'required' => true],
            LabelPaper::getField(),
        ];
    }

    public function quote(RateRequest $request, CarrierAccount $account): \Generator
    {
        $headers = $this->getHeaders($account);
        $groups = $request->getParcelGroups();
        $calls = [];
        foreach ($groups as $group) {
            $calls[] = HttpCall::postJson(self::HOST . '/shipping-options', $this->getBody($request, $group['parcel']), $headers);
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
        $headers = $this->getHeaders($account);
        $answers = yield \array_map(static fn (string $number): HttpCall => HttpCall::get(self::HOST . '/parcels/tracking/' . \rawurlencode($number), $headers), $numbers);

        $results = [];
        foreach ($numbers as $index => $number) {
            // 404: no parcel of this account
            if ($answers[$index]->status !== 404) {
                $results[$number] = $this->readTracking($number, $answers[$index]->json());
            }
        }

        return $results;
    }

    public function buyLabel(LabelRequest $request, CarrierAccount $account): \Generator
    {
        $headers = $this->getHeaders($account);
        [$length, $width, $height] = \array_map(static fn (float $side): string => \number_format($side, 1, '.', ''), $request->parcel->size->sorted());
        $parcel = [
            'weight' => ['value' => \number_format($request->parcel->weight, 3, '.', ''), 'unit' => 'kg'],
            'dimensions' => ['length' => $length, 'width' => $width, 'height' => $height, 'unit' => 'cm'],
        ];
        $body = [
            'from_address' => $this->getAddress($request->from),
            'to_address' => $this->getAddress($request->to),
            'ship_with' => ['type' => 'shipping_option_code', 'properties' => ['shipping_option_code' => $request->service]],
            'order_number' => $request->orderNumber,
            // The same parcel again is the same shipment there: a lost answer does not buy a second label
            'external_reference_id' => $request->reference,
        ];
        if ($request->customs !== null) {
            $parcel['parcel_items'] = $this->getCustomsItems($request->customs);
            $body['customs_information'] = ['invoice_number' => $request->customs->invoiceNumber, 'export_reason' => self::EXPORT_REASONS[$request->customs->contents] ?? 'commercial_goods'];
        }
        $body['parcels'] = [$parcel];
        $call = HttpCall::postJson(self::HOST . '/shipments/announce', $body, $headers)->withTimeout(self::PATIENCE);
        $answers = yield [$call];
        if ($answers[0]->status === 0) {
            $answers = yield [$call];
        }
        $shipment = $this->rowOf($this->readOrRefuse($answers[0], true)->raw('data'));
        $made = $this->rowsOf($shipment->raw('parcels'))[0] ?? new Row([]);
        if ($made->int('id') === 0 || $this->rowOf($made->raw('status'))->string('code') === 'ANNOUNCEMENT_FAILED') {
            throw new CarrierProblem(CarrierProblem::NOT_SERVED, $this->getWords($this->rowsOf($shipment->raw('errors'))));
        }

        $url = self::HOST . '/parcels/' . $made->int('id') . '/documents/';
        $files = [(new HttpCall('GET', $url . 'label?dpi=300&paper_size=A6', ['Accept' => 'image/png'] + $headers))->withTimeout(self::PATIENCE)];
        if ($request->customs !== null) {
            $files[] = (new HttpCall('GET', $url . 'customs-declaration', ['Accept' => 'application/pdf'] + $headers))->withTimeout(self::PATIENCE);
        }
        $answers = yield $files;

        // It names no price: the one it was asked for before stands
        return new Label(
            $shipment->string('id'),
            $made->string('tracking_number'),
            $this->rowOf($shipment->raw('carrier'))->string('name'),
            null,
            '',
            $answers[0]->isOk() ? $answers[0]->body : '',
            (isset($answers[1]) && $answers[1]->isOk()) ? $answers[1]->body : ''
        );
    }

    public function cancelLabel(string $reference, CarrierAccount $account): \Generator
    {
        $answers = yield [HttpCall::postJson(self::HOST . '/shipments/' . \rawurlencode($reference) . '/cancel', [], $this->getHeaders($account))->withTimeout(self::PATIENCE)];

        return \in_array($this->rowOf($this->readOrRefuse($answers[0])->raw('data'))->string('status'), ['cancelled', 'queued'], true);
    }

    public function offerPickup(PickupRequest $request, CarrierAccount $account): \Generator
    {
        // Sendcloud names no price before (or after) the booking
        yield [];

        return new PickupOffer('', null, '');
    }

    public function bookPickup(PickupOffer $offer, PickupRequest $request, CarrierAccount $account): \Generator
    {
        $answers = yield [HttpCall::postJson(self::HOST . '/pickups', [
            // "postnl:standard" is a service of the carrier "postnl"
            'carrier_code' => \explode(':', $request->service)[0],
            'address' => $this->getAddress($request->address),
            'time_slots' => [['start_at' => $this->toUtc($request->day, $request->from), 'end_at' => $this->toUtc($request->day, $request->until)]],
            'items' => [['quantity' => \count($request->references), 'container_type' => 'parcel', 'total_weight' => ['value' => \number_format($request->weight, 2, '.', ''), 'unit' => 'kg']]],
            'special_instructions' => $request->note,
        ], $this->getHeaders($account))->withTimeout(self::PATIENCE)];

        return $this->rowOf($this->readOrRefuse($answers[0])->raw('data'))->string('id');
    }

    protected function toUtc(string $day, string $time): string
    {
        return \gmdate('Y-m-d\TH:i:s\Z', (int) \strtotime($day . ' ' . $time));
    }

    /**
     * @return array<string, string>
     */
    protected function getAddress(Address $address): array
    {
        return \array_filter([
            'name' => ($address->name !== '') ? $address->name : $address->company,
            'company_name' => $address->company,
            'address_line_1' => $address->street,
            'address_line_2' => $address->street2,
            'postal_code' => $address->postalCode,
            'city' => $address->city,
            'country_code' => $address->countryCode,
            'state_province_code' => ($address->state !== '') ? $address->countryCode . '-' . $address->state : '',
            'phone_number' => $address->phone,
            'email' => $address->email,
        ], static fn (string $value): bool => $value !== '');
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function getCustomsItems(CustomsDeclaration $customs): array
    {
        return \array_map(static fn (CustomsItem $item): array => [
            'description' => \mb_substr($item->description, 0, 255),
            'quantity' => $item->pieces,
            'weight' => ['value' => \round($item->weight, 3), 'unit' => 'kg'],
            'price' => ['value' => \number_format($item->value, 2, '.', ''), 'currency' => $customs->currency],
            'hs_code' => \substr($item->tariffNumber, 0, 12),
            'origin_country' => $item->origin,
            'sku' => $item->sku,
        ], $customs->items);
    }

    /**
     * The answer, or a refusal in Sendcloud's own words.
     *
     * @param bool $orExisting Whether 409 is fine: the shipment is there already
     * @throws CarrierProblem
     */
    protected function readOrRefuse(HttpAnswer $answer, bool $orExisting = false): Row
    {
        $data = $this->rowOf(\json_decode($answer->body, true));
        if ($orExisting && $answer->status === 409 && \is_array($data->raw('data'))) {
            return $data;
        }
        $errors = $this->rowsOf($data->raw('errors'));
        if ($answer->status < 400 || $errors === []) {
            return $answer->json();
        }

        throw new CarrierProblem(\in_array($answer->status, [401, 403], true) ? CarrierProblem::SETTINGS : CarrierProblem::NOT_SERVED, $this->getWords($errors));
    }

    /**
     * @param list<Row> $errors
     */
    protected function getWords(array $errors): string
    {
        $words = [];
        foreach ($errors as $error) {
            // "/to_address/name" says which field "This field is required." means
            $field = \str_replace(['/', '_'], ' ', \trim($this->rowOf($error->raw('source'))->string('pointer'), '/'));
            $words[] = (($field !== '') ? $field . ': ' : '') . (($error->string('detail') !== '') ? $error->string('detail') : $error->string('title'));
        }

        return ($words !== []) ? \mb_substr(\implode(' ', $words), 0, 500) : KText::_('CBX_LABEL_NOT_OFFERED', 'The carrier does not offer this service for the parcels.');
    }

    protected function readTracking(string $number, Row $answer): TrackingResult
    {
        $events = [];
        foreach ($this->rowsOf($answer->raw('events')) as $event) {
            if (!\in_array($event->string('event_type'), self::NOT_THE_PARCEL, true)) {
                $events[] = new TrackingEvent(
                    \str_replace('T', ' ', \substr($event->string('event_at'), 0, 19)),
                    $event->string('description'),
                    '',
                    $this->getStatus($event->string('phase'), $event->string('exception'))
                );
            }
        }
        \usort($events, static fn (TrackingEvent $a, TrackingEvent $b): int => $b->at <=> $a->at);

        return new TrackingResult($number, $this->getCurrentStatus($events), $events, \substr($this->rowOf($answer->raw('details'))->string('expected_delivery_date'), 0, 10));
    }

    /**
     * The newest event that says something: a changed address comes without a phase.
     *
     * @param list<TrackingEvent> $events
     */
    protected function getCurrentStatus(array $events): TrackingStatus
    {
        foreach ($events as $event) {
            if ($event->status !== TrackingStatus::Unknown) {
                return $event->status;
            }
        }

        return TrackingStatus::Unknown;
    }

    protected function getStatus(string $phase, string $exception): TrackingStatus
    {
        if ($exception === 'returned_sender') {
            return TrackingStatus::Returned;
        }
        if (!\in_array($exception, self::NO_PROBLEM, true)) {
            return TrackingStatus::Problem;
        }

        return match ($phase) {
            'no_label', 'announcing', 'announced', 'ready_to_send', 'labelled' => TrackingStatus::Announced,
            'dropped', 'accepted', 'sorted', 'in_transit', 'customs', 'attempted' => TrackingStatus::InTransit,
            'in_delivery' => TrackingStatus::OutForDelivery,
            'pup' => TrackingStatus::ReadyForPickup,
            'delivered', 'delivery_forced' => TrackingStatus::Delivered,
            default => TrackingStatus::Unknown,
        };
    }

    /**
     * @return array<string, string>
     */
    protected function getHeaders(CarrierAccount $account): array
    {
        return ['Authorization' => 'Basic ' . \base64_encode($account->need('public_key') . ':' . $account->need('secret_key'))];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getBody(RateRequest $request, Parcel $parcel): array
    {
        [$length, $width, $height] = \array_map(static fn (float $side): string => \number_format($side, 1, '.', ''), $parcel->size->sorted());

        return [
            'from_country_code' => $request->from->countryCode,
            'from_postal_code' => $request->from->postalCode,
            'to_country_code' => $request->to->countryCode,
            'to_postal_code' => $request->to->postalCode,
            'parcels' => [[
                'weight' => ['value' => \number_format($parcel->weight, 3, '.', ''), 'unit' => 'kg'],
                'dimensions' => ['length' => $length, 'width' => $width, 'height' => $height, 'unit' => 'cm'],
            ]],
            'calculate_quotes' => true,
        ];
    }

    /**
     * @return list<CarrierRate>
     */
    protected function readRates(Row $answer): array
    {
        $rates = [];
        foreach ($this->rowsOf($answer->raw('data')) as $option) {
            $carrier = $this->rowOf($option->raw('carrier'));
            $quote = $this->rowsOf($option->raw('quotes'))[0] ?? null;
            if ($quote === null || !$this->isForGoods($option, $carrier)) {
                continue;
            }
            $total = $this->rowOf($this->rowOf($quote->raw('price'))->raw('total'));
            if ($total->float('value') > 0) {
                $hours = $quote->intOrNull('lead_time');
                $rates[] = new CarrierRate(
                    $option->string('code'),
                    $option->string('name'),
                    $carrier->string('name'),
                    $total->float('value'),
                    $total->string('currency'),
                    0.0,
                    ($hours !== null) ? (int) \ceil($hours / 24) : null,
                    CarrierRate::BASIS_NEGOTIATED
                );
            }
        }

        return $rates;
    }

    /**
     * Whether a buyer may be offered it: no returns, no letters, and nothing that needs a pick-up point nobody chose.
     */
    protected function isForGoods(Row $option, Row $carrier): bool
    {
        $features = $this->rowOf($option->raw('functionalities'));

        return !\in_array($carrier->string('code'), self::NO_CARRIERS, true)
            && !$features->bool('returns')
            && \in_array($features->string('form_factor', 'parcel'), ['', 'parcel'], true)
            && !$this->rowOf($option->raw('requirements'))->bool('is_service_point_required');
    }

    protected function rowOf(mixed $value): Row
    {
        return new Row(\is_array($value) ? $value : []);
    }

    /**
     * @return list<Row>
     */
    protected function rowsOf(mixed $value): array
    {
        return \is_array($value) ? \array_values(\array_map(static fn (array $row): Row => new Row($row), \array_filter($value, '\is_array'))) : [];
    }
}
