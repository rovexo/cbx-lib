<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * Talks to one carrier. A store adds its own as a class in `<customization>/src/Sales/Shipping/Carriers/Modules/`
 * (`CbxCustom\Sales\Shipping\Carriers\Modules\...`); one of the same name as a core module replaces it.
 *
 * A module sends nothing itself: it yields the calls it needs and gets their answers back, so that all carriers of a
 * store are asked at the same time.
 *
 *     [$answer] = yield [new HttpCall('GET', 'https://...')];
 */
interface CarrierModule
{
    /** @return string Short and lasting: accounts and orders keep it */
    public function getKey(): string;

    public function getTitle(): string;

    /**
     * What the store enters for an account, declared as payment providers and part sources declare theirs.
     *
     * @return list<array<string, mixed>> Each with name, label, type (text, secret, select, ...)
     */
    public function getConfigFields(): array;

    /**
     * @return \Generator<int, list<HttpCall>, list<HttpAnswer>, list<CarrierRate>>
     * @throws CarrierProblem
     */
    public function quote(RateRequest $request, CarrierAccount $account): \Generator;
}
