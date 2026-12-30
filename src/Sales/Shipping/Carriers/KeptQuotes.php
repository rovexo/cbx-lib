<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The carriers' answers, kept for a short time (table cbx_carrier_quotes): the price a buyer chose still holds when
 * the order is placed, and a carrier that is down is not waited for on every page. The question is kept as a hash.
 */
class KeptQuotes
{
    /** Seconds an answer is used */
    protected const VALID = 1800;

    /** Seconds before a carrier that gave no answer is asked again */
    protected const VALID_PROBLEM = 60;

    public function __construct(protected Database $database)
    {
    }

    public function find(RateRequest $request, CarrierAccount $account): ?CarrierQuote
    {
        $json = $this->database->getValue(
            'SELECT `answer` FROM `#__cbx_carrier_quotes` WHERE `question` = :question AND `valid_until` > :now',
            ['question' => $this->getQuestion($request, $account), 'now' => \time()]
        );
        $data = ($json !== null) ? \json_decode($json, true) : null;
        if (!\is_array($data)) {
            return null;
        }

        $answer = new Row($data);
        if ($answer->has('problem')) {
            return new CarrierQuote($account, [], new CarrierProblem($answer->string('problem'), $answer->string('message')));
        }

        $rates = [];
        $list = $answer->raw('rates');
        foreach (\is_array($list) ? $list : [] as $entry) {
            if (\is_array($entry)) {
                $rate = new Row($entry);
                $rates[] = new CarrierRate(
                    $rate->string('service'),
                    $rate->string('title'),
                    $rate->string('carrier'),
                    $rate->float('net'),
                    $rate->string('currency'),
                    $rate->float('tax'),
                    $rate->intOrNull('days'),
                    $rate->string('basis')
                );
            }
        }

        return new CarrierQuote($account, $rates);
    }

    public function keep(RateRequest $request, CarrierQuote $quote): void
    {
        $answer = ($quote->problem !== null)
            ? ['problem' => $quote->problem->kind, 'message' => $quote->problem->getMessage()]
            : ['rates' => \array_map('\get_object_vars', $quote->rates)];

        $this->database->run('DELETE FROM `#__cbx_carrier_quotes` WHERE `valid_until` < :now', ['now' => \time()]);
        $this->database->run(
            'REPLACE INTO `#__cbx_carrier_quotes` (`question`, `valid_until`, `answer`) VALUES (:question, :until, :answer)',
            [
                'question' => $this->getQuestion($request, $quote->account),
                'until' => \time() + (($quote->problem !== null) ? self::VALID_PROBLEM : self::VALID),
                'answer' => \json_encode($answer, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE),
            ]
        );
    }

    protected function getQuestion(RateRequest $request, CarrierAccount $account): string
    {
        $parcels = \array_map(static fn (array $group): array => [
            \round($group['parcel']->weight, 3),
            \array_map(static fn (float $side): float => \round($side, 1), $group['parcel']->size->sorted()),
            $group['count'],
        ], $request->getParcelGroups());

        return \hash('sha256', \json_encode(
            [$account->getFingerprint(), \get_object_vars($request->from), \get_object_vars($request->to), $parcels, $request->shipDate],
            \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE
        ));
    }
}
