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
use Rovexo\CbxCore\Sales\Shipping\Parcels\Units;

/**
 * EasyPost (easypost.com): prices, labels and pick-ups of the many carriers a store connected there, and tracking for
 * all of them. A test key asks the test system, which makes labels nobody can send a parcel with.
 */
class EasyPostModule implements CarrierModule, TracksShipments, MakesLabels, BooksPickups
{
    protected const HOST = 'https://api.easypost.com/v2';

    /** Some carriers answer with this instead of a price */
    protected const PLACEHOLDER = 0.01;

    /** Seconds for calls that cost money: an answer nobody waited for is a label nobody has */
    protected const PATIENCE = 40;

    public function getKey(): string
    {
        return 'easypost';
    }

    public function getTitle(): string
    {
        return 'EasyPost';
    }

    public function getConfigFields(): array
    {
        return [
            ['name' => 'api_key', 'label' => KText::_('CBX_CARRIER_EASYPOST_KEY', 'API Key'), 'type' => 'secret', 'required' => true],
            LabelPaper::getField(),
        ];
    }

    public function quote(RateRequest $request, CarrierAccount $account): \Generator
    {
        $headers = $this->getHeaders($account);
        $groups = $request->getParcelGroups();
        $calls = [];
        foreach ($groups as $group) {
            $calls[] = HttpCall::postJson(self::HOST . '/shipments', ['shipment' => [
                'from_address' => $this->getAddress($request->from),
                'to_address' => $this->getAddress($request->to),
                'parcel' => $this->getParcel($group['parcel']),
            ]], $headers);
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
        $answers = yield \array_map(static fn (string $number): HttpCall => HttpCall::postJson(self::HOST . '/trackers', ['tracker' => ['tracking_code' => $number]], $headers), $numbers);

        $results = [];
        foreach ($numbers as $index => $number) {
            // 422: a number no carrier knows
            if ($answers[$index]->status !== 422) {
                $results[$number] = $this->readTracking($number, $answers[$index]->json());
            }
        }

        return $results;
    }

    public function buyLabel(LabelRequest $request, CarrierAccount $account): \Generator
    {
        $headers = $this->getHeaders($account);
        $shipment = [
            'reference' => $request->reference,
            'from_address' => $this->getAddress($request->from),
            'to_address' => $this->getAddress($request->to),
            'parcel' => $this->getParcel($request->parcel),
            'options' => ['label_format' => 'PNG', 'print_custom_1' => $request->orderNumber],
        ];
        if ($request->customs !== null) {
            $shipment['customs_info'] = $this->getCustoms($request->customs, $request->parcel);
        }
        $answers = yield [HttpCall::postJson(self::HOST . '/shipments', ['shipment' => $shipment], $headers)->withTimeout(self::PATIENCE)];
        $made = $this->readOrRefuse($answers[0]);
        $rate = $this->findRate($made, $request->service);
        if ($rate === null) {
            throw new CarrierProblem(CarrierProblem::NOT_SERVED, $this->getMessages($made));
        }
        if ($rate->float('rate') > $request->price + self::PLACEHOLDER) {
            throw new CarrierProblem(CarrierProblem::NOT_SERVED, KText::_('CBX_LABEL_PRICE_CHANGED', 'The price of the carrier has changed. Look at the new price and buy again.'));
        }

        $url = self::HOST . '/shipments/' . \rawurlencode($made->string('id'));
        $answers = yield [HttpCall::postJson($url . '/buy', ['rate' => ['id' => $rate->string('id')]], $headers)->withTimeout(self::PATIENCE)];
        if ($answers[0]->status === 0) {
            // The answer got lost: the label may be bought all the same
            $answers = yield [HttpCall::get($url, $headers)->withTimeout(self::PATIENCE)];
        }
        $bought = $this->readOrRefuse($answers[0]);
        $label = $this->rowOf($bought->raw('postage_label'));
        if ($label->string('label_url') === '') {
            throw new CarrierProblem(CarrierProblem::ANSWER, KText::_('CBX_LABEL_UNCLEAR', 'The carrier did not answer in time. Look into your account with the carrier before you buy again.'));
        }

        $files = [HttpCall::get($label->string('label_url'))->withTimeout(self::PATIENCE)];
        $form = $this->rowsOf($bought->raw('forms'))[0] ?? null;
        if ($form !== null && $form->string('form_url') !== '') {
            $files[] = HttpCall::get($form->string('form_url'))->withTimeout(self::PATIENCE);
        }
        $answers = yield $files;

        return new Label(
            $bought->string('id'),
            $bought->string('tracking_code'),
            $this->getCarrierTitle($rate->string('carrier')),
            $rate->float('rate'),
            $rate->string('currency'),
            $answers[0]->isOk() ? $answers[0]->body : '',
            (isset($answers[1]) && $answers[1]->isOk()) ? $answers[1]->body : ''
        );
    }

    public function cancelLabel(string $reference, CarrierAccount $account): \Generator
    {
        $answers = yield [HttpCall::postJson(self::HOST . '/shipments/' . \rawurlencode($reference) . '/refund', [], $this->getHeaders($account))->withTimeout(self::PATIENCE)];

        return \in_array($this->readOrRefuse($answers[0])->string('refund_status'), ['submitted', 'refunded'], true);
    }

    public function offerPickup(PickupRequest $request, CarrierAccount $account): \Generator
    {
        $headers = $this->getHeaders($account);
        $what = ['shipment' => ['id' => $request->references[0] ?? '']];
        if (\count($request->references) > 1) {
            $answers = yield [HttpCall::postJson(self::HOST . '/batches', ['batch' => ['shipments' => \array_map(static fn (string $id): array => ['id' => $id], $request->references)]], $headers)->withTimeout(self::PATIENCE)];
            $what = ['batch' => ['id' => $this->readOrRefuse($answers[0])->string('id')]];
        }
        $answers = yield [HttpCall::postJson(self::HOST . '/pickups', ['pickup' => $what + [
            'address' => $this->getAddress($request->address),
            'min_datetime' => $request->day . ' ' . $request->from . ':00',
            'max_datetime' => $request->day . ' ' . $request->until . ':00',
            'is_account_address' => false,
            // Refused without a text
            'instructions' => ($request->note !== '') ? $request->note : 'None',
        ]], $headers)->withTimeout(self::PATIENCE)];
        $pickup = $this->readOrRefuse($answers[0]);
        $rates = $this->rowsOf($pickup->raw('pickup_rates'));
        \usort($rates, static fn (Row $a, Row $b): int => $a->float('rate') <=> $b->float('rate'));
        if ($rates === []) {
            throw new CarrierProblem(CarrierProblem::NOT_SERVED, $this->getMessages($pickup));
        }

        return new PickupOffer(
            \implode('|', [$pickup->string('id'), $rates[0]->string('carrier'), $rates[0]->string('service')]),
            $rates[0]->float('rate'),
            $rates[0]->string('currency')
        );
    }

    public function bookPickup(PickupOffer $offer, PickupRequest $request, CarrierAccount $account): \Generator
    {
        [$id, $carrier, $service] = \explode('|', $offer->reference . '||');
        $answers = yield [HttpCall::postJson(self::HOST . '/pickups/' . \rawurlencode($id) . '/buy', ['carrier' => $carrier, 'service' => $service], $this->getHeaders($account))->withTimeout(self::PATIENCE)];
        $booked = $this->readOrRefuse($answers[0]);

        return ($booked->string('confirmation') !== '') ? $booked->string('confirmation') : $id;
    }

    /**
     * The answer, or a refusal in EasyPost's own words.
     *
     * @throws CarrierProblem
     */
    protected function readOrRefuse(HttpAnswer $answer): Row
    {
        $data = \json_decode($answer->body, true);
        $error = $this->rowOf($this->rowOf($data)->raw('error'));
        if ($answer->status < 400 || $error->string('message') === '') {
            return $answer->json();
        }
        $words = [$error->string('message')];
        foreach (\is_array($error->raw('errors')) ? $error->raw('errors') : [] as $detail) {
            $words[] = \is_array($detail) ? (new Row($detail))->string('message') : (\is_scalar($detail) ? (string) $detail : '');
        }

        throw new CarrierProblem(
            \in_array($answer->status, [401, 403], true) ? CarrierProblem::SETTINGS : CarrierProblem::NOT_SERVED,
            \mb_substr(\implode(' ', \array_unique(\array_filter($words, static fn (string $word): bool => $word !== ''))), 0, 500)
        );
    }

    protected function findRate(Row $shipment, string $service): ?Row
    {
        foreach ($this->rowsOf($shipment->raw('rates')) as $rate) {
            if ($rate->string('carrier') . ':' . $rate->string('service') === $service) {
                return $rate;
            }
        }

        return null;
    }

    /** @return string What the carriers behind EasyPost had against it */
    protected function getMessages(Row $answer): string
    {
        $words = \array_map(static fn (Row $message): string => $message->string('carrier') . ': ' . $message->string('message'), $this->rowsOf($answer->raw('messages')));

        return ($words !== []) ? \mb_substr(\implode(' ', $words), 0, 500) : KText::_('CBX_LABEL_NOT_OFFERED', 'The carrier does not offer this service for the parcels.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getCustoms(CustomsDeclaration $customs, Parcel $parcel): array
    {
        $items = [];
        foreach ($customs->items as $item) {
            $items[] = [
                'description' => $item->description,
                'quantity' => $item->pieces,
                'value' => \round($item->value * $item->pieces, 2),
                'weight' => \round(Units::toPounds($item->weight * $item->pieces) * 16, 1),
                'hs_tariff_number' => $item->tariffNumber,
                'origin_country' => $item->origin,
                'currency' => $customs->currency,
                'code' => $item->sku,
            ];
        }

        return [
            'contents_type' => $customs->contents,
            'contents_explanation' => ($customs->contents === 'other') ? \mb_substr(\implode(', ', \array_map(static fn (CustomsItem $item): string => $item->description, $customs->items)), 0, 255) : '',
            'non_delivery_option' => $customs->nonDelivery,
            'restriction_type' => 'none',
            'customs_certify' => true,
            'customs_signer' => $customs->signer,
            // The exemption for goods below 2,500 dollars; above it the exporter needs a number of its own
            'eel_pfc' => 'NOEEI 30.37(a)',
            'customs_items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getAddress(Address $address): array
    {
        $contact = \array_filter([
            'name' => ($address->name !== $address->company) ? $address->name : '', 'company' => $address->company, 'street2' => $address->street2, 'phone' => $address->phone, 'email' => $address->email,
        ], static fn (string $value): bool => $value !== '');

        return $contact + [
            'street1' => $address->street,
            'city' => $address->city,
            'state' => $address->state,
            'zip' => $address->postalCode,
            'country' => $address->countryCode,
            'residential' => $address->residential,
        ];
    }

    /**
     * @return array<string, float> Inches and ounces
     */
    protected function getParcel(Parcel $parcel): array
    {
        [$length, $width, $height] = \array_map(static fn (float $side): float => \round(Units::toInches($side), 1), $parcel->size->sorted());

        return ['length' => $length, 'width' => $width, 'height' => $height, 'weight' => \round(Units::toPounds($parcel->weight) * 16, 1)];
    }

    /**
     * @return list<CarrierRate>
     */
    protected function readRates(Row $answer): array
    {
        $rates = [];
        foreach ($this->rowsOf($answer->raw('rates')) as $rate) {
            $net = $rate->float('rate');
            if ($net > self::PLACEHOLDER) {
                $carrier = $rate->string('carrier');
                $rates[] = new CarrierRate(
                    $carrier . ':' . $rate->string('service'),
                    $this->getServiceTitle($rate->string('service')),
                    $this->getCarrierTitle($carrier),
                    $net,
                    $rate->string('currency'),
                    0.0,
                    $rate->intOrNull('delivery_days'),
                    CarrierRate::BASIS_NEGOTIATED
                );
            }
        }

        return $rates;
    }

    /** "GroundAdvantage" and "FEDEX_GROUND" as words */
    protected function getServiceTitle(string $service): string
    {
        return \str_contains($service, '_')
            ? \str_replace('Fedex', 'FedEx', \ucwords(\strtolower(\str_replace('_', ' ', $service))))
            : (string) \preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $service);
    }

    /** "FedExDefault" is EasyPost's own FedEx account */
    protected function getCarrierTitle(string $carrier): string
    {
        $name = (string) \preg_replace('/Default$/', '', $carrier);

        return ['DHLExpress' => 'DHL Express', 'CanadaPost' => 'Canada Post'][$name] ?? $name;
    }

    protected function readTracking(string $number, Row $answer): TrackingResult
    {
        $events = [];
        foreach ($this->rowsOf($answer->raw('tracking_details')) as $detail) {
            $place = \is_array($detail->raw('tracking_location')) ? new Row($detail->raw('tracking_location')) : new Row([]);
            $at = $detail->string('datetime_local', $detail->string('datetime'));
            $events[] = new TrackingEvent(
                \str_replace('T', ' ', \substr($at, 0, 19)),
                $detail->string('message'),
                \implode(', ', \array_filter([$place->string('city'), $place->string('state'), $place->string('country')], static fn (string $part): bool => $part !== '')),
                $this->getStatus($detail->string('status'))
            );
        }
        \usort($events, static fn (TrackingEvent $a, TrackingEvent $b): int => $b->at <=> $a->at);

        return new TrackingResult($number, $this->getStatus($answer->string('status')), $events, \substr($answer->string('est_delivery_date'), 0, 10));
    }

    protected function getStatus(string $status): TrackingStatus
    {
        return match ($status) {
            'pre_transit' => TrackingStatus::Announced,
            'in_transit' => TrackingStatus::InTransit,
            'out_for_delivery' => TrackingStatus::OutForDelivery,
            'available_for_pickup' => TrackingStatus::ReadyForPickup,
            'delivered' => TrackingStatus::Delivered,
            'return_to_sender' => TrackingStatus::Returned,
            'failure', 'cancelled', 'error' => TrackingStatus::Problem,
            default => TrackingStatus::Unknown,
        };
    }

    /**
     * @return array<string, string>
     */
    protected function getHeaders(CarrierAccount $account): array
    {
        return ['Authorization' => 'Basic ' . \base64_encode($account->need('api_key') . ':')];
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
