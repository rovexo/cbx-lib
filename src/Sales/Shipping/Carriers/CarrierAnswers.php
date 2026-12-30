<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Remembers with each account how its carrier answered last. A refused password shows in the list of carriers this
 * way: buyers only miss the carrier's prices, and nobody would tell the store.
 */
class CarrierAnswers
{
    public function __construct(protected Database $database)
    {
    }

    public function note(CarrierQuote $quote): void
    {
        // "Not to this address" is a working carrier's answer
        $problem = ($quote->problem !== null && $quote->problem->kind !== CarrierProblem::NOT_SERVED) ? $quote->problem : null;
        $this->database->run(
            'UPDATE `#__cbx_carrier_accounts` SET `answered_at` = :now, `problem_kind` = :kind, `problem` = :problem WHERE `id` = :id',
            [
                'now' => \gmdate('Y-m-d H:i:s'),
                'kind' => ($problem !== null) ? $problem->kind : '',
                'problem' => ($problem !== null) ? \mb_substr($problem->getMessage(), 0, 500) : '',
                'id' => $quote->account->id,
            ]
        );
    }

    /**
     * After the account was changed: what the carrier said to the old settings says nothing about the new ones.
     */
    public function forget(int $accountId): void
    {
        $this->database->run("UPDATE `#__cbx_carrier_accounts` SET `answered_at` = NULL, `problem_kind` = '', `problem` = '' WHERE `id` = :id", ['id' => $accountId]);
    }
}
