<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use KenedoObserver;

/**
 * Asks a store's carriers for prices, all at the same time - at checkout, for a quote, or for any parcels at any time.
 *
 * Events (KenedoObserver):
 *  - onCbxCarrierBeforeQuote(RateRequest &$request, array &$accounts): before the carriers are asked - change the
 *    parcels or leave an account out.
 *  - onCbxCarrierAfterQuote(array &$quotes, RateRequest $request): the answers (list of CarrierQuote) before anybody
 *    uses them.
 */
class CarrierRates
{
    public function __construct(
        protected CarrierModules $modules,
        protected CarrierRunner $runner
    ) {
    }

    /**
     * @param list<CarrierAccount> $accounts
     * @return list<CarrierQuote> One per account, in their order
     */
    public function ask(RateRequest $request, array $accounts): array
    {
        return $this->askAll([['request' => $request, 'accounts' => $accounts]])[0];
    }

    /**
     * Several requests at the same time, each to accounts of its own.
     *
     * @param array<int, array{request: RateRequest, accounts: list<CarrierAccount>}> $questions
     * @return array<int, list<CarrierQuote>> Under the questions' keys; one quote per account, in their order
     */
    public function askAll(array $questions): array
    {
        $quotes = [];
        $jobs = [];
        $asked = [];
        $requests = [];
        foreach ($questions as $key => ['request' => $request, 'accounts' => $accounts]) {
            KenedoObserver::triggerEvent('onCbxCarrierBeforeQuote', [&$request, &$accounts]);
            $requests[$key] = $request;
            $quotes[$key] = [];
            foreach (\array_values($accounts) as $index => $account) {
                $module = $this->modules->find($account->moduleKey);
                if ($module === null) {
                    $quotes[$key][$index] = new CarrierQuote($account, [], new CarrierProblem(CarrierProblem::SETTINGS, 'There is no carrier module "' . $account->moduleKey . '".'));
                } elseif (!$request->isComplete()) {
                    $quotes[$key][$index] = new CarrierQuote($account, [], new CarrierProblem(CarrierProblem::NOT_SERVED, 'A parcel has no weight or no complete size.'));
                } else {
                    $jobs[] = $module->quote($request, $account);
                    $asked[] = [$key, $index, $account];
                }
            }
        }

        foreach ($this->runner->run($jobs) as $number => $result) {
            [$key, $index, $account] = $asked[$number];
            $quotes[$key][$index] = ($result instanceof CarrierProblem) ? new CarrierQuote($account, [], $result) : new CarrierQuote($account, $result);
        }

        $answers = [];
        foreach ($quotes as $key => $list) {
            \ksort($list);
            $list = \array_values($list);
            KenedoObserver::triggerEvent('onCbxCarrierAfterQuote', [&$list, $requests[$key]]);
            $answers[$key] = $list;
        }

        return $answers;
    }
}
