<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * Runs what carrier modules want done side by side: collects the calls all of them wait for, sends them together,
 * gives each its answers, until every one is finished. A carrier's failure stays its own.
 */
class CarrierRunner
{
    /** A module that keeps asking is stopped */
    protected const MAX_ROUNDS = 10;

    public function __construct(protected CarrierTransport $transport)
    {
    }

    /**
     * @template T
     * @param array<int, \Generator<int, list<HttpCall>, list<HttpAnswer>, T>> $jobs
     * @return array<int, T|CarrierProblem> Under the jobs' keys, in their order
     */
    public function run(array $jobs): array
    {
        $results = [];
        $wanted = [];

        foreach ($jobs as $key => $job) {
            $this->step($key, $job, static fn (): mixed => $job->valid(), $wanted, $results);
        }

        for ($round = 0; $wanted !== [] && $round < self::MAX_ROUNDS; $round++) {
            $calls = [];
            $owners = [];
            foreach ($wanted as $key => $list) {
                foreach ($list as $call) {
                    $calls[] = $call;
                    $owners[] = $key;
                }
            }

            $answers = \array_fill_keys(\array_keys($wanted), []);
            foreach (($calls !== []) ? $this->transport->send($calls) : [] as $index => $answer) {
                $answers[$owners[$index]][] = $answer;
            }

            $wanted = [];
            foreach ($answers as $key => $list) {
                $job = $jobs[$key];
                $this->step($key, $job, static fn (): mixed => $job->send($list), $wanted, $results);
            }
        }

        foreach (\array_keys($wanted) as $key) {
            $results[$key] = new CarrierProblem(CarrierProblem::ANSWER, 'The module made too many calls.');
        }

        $sorted = [];
        foreach (\array_keys($jobs) as $key) {
            $sorted[$key] = $results[$key];
        }

        return $sorted;
    }

    /**
     * Takes one job to its next calls or its end.
     *
     * @template T
     * @param \Generator<int, list<HttpCall>, list<HttpAnswer>, T> $job
     * @param callable(): mixed                                    $advance
     * @param array<int, list<HttpCall>>                           $wanted
     * @param array<int, T|CarrierProblem>                         $results
     */
    protected function step(int $key, \Generator $job, callable $advance, array &$wanted, array &$results): void
    {
        try {
            $advance();
            if ($job->valid()) {
                $wanted[$key] = $job->current();
            } else {
                $results[$key] = $job->getReturn();
            }
        } catch (CarrierProblem $problem) {
            $results[$key] = $problem;
        } catch (\Throwable $error) {
            // A module's bug must not take the checkout down
            $results[$key] = new CarrierProblem(CarrierProblem::ANSWER, \get_class($error) . ': ' . $error->getMessage());
        }
    }
}
