<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * What the setup assistant remembers (system variable setup_assistant, JSON): the features chosen, the steps
 * saved or confirmed (`done`), the steps skipped, and the moments the owner chose, was welcomed, was ready to
 * sell and reached the end, and whether the store was new when the assistant first ran. It is read from the
 * database every time it is asked.
 *
 * Marking a step done or skipped is StepCompletion's (it fires the events); choosing features is FeatureChoice's.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\SetupMemory`.
 */
class SetupMemory
{
    public const VARIABLE = 'setup_assistant';

    public function __construct(
        protected SystemVariables $systemVariables,
        protected StepKeys $stepKeys,
        protected Database $database,
        protected SchemaReader $schema
    ) {
    }

    /**
     * @return array{features: list<string>, done: list<string>, skipped: list<string>, chosenAt: int, finishedAt: int, welcomedAt: int, remindAfter: int, readyAt: int, seenVersion: string, newStore: bool|null}
     *               features, done, skipped (step keys), the unix times (0 = never), seenVersion (the step set the
     *               store last went through; '' = it never did, so nothing is "new" to it), newStore (what the
     *               assistant found when it first ran, see isNewStore(); null = it has not run, or ran before it
     *               remembered this)
     */
    #[LegacyName('ConfigboxSetupAssistant::getState')]
    public function get(): array
    {
        $stored = \json_decode((string) $this->systemVariables->get(self::VARIABLE), true);
        $stored = \is_array($stored) ? $stored : [];

        $lists = ['features' => [], 'done' => [], 'skipped' => []];

        foreach (\array_keys($lists) as $list) {
            if (isset($stored[$list]) && \is_array($stored[$list])) {
                $keys = \array_map([$this, 'toText'], $stored[$list]);
                // Old step keys are stored as the step that asks it now.
                if ($list !== 'features') {
                    $keys = \array_map([$this->stepKeys, 'resolve'], $keys);
                }
                $lists[$list] = \array_values(\array_unique($keys));
            }
        }

        return [
            'features' => $lists['features'],
            'done' => $lists['done'],
            'skipped' => $lists['skipped'],
            'chosenAt' => $this->toTime($stored['chosenAt'] ?? null),
            'finishedAt' => $this->toTime($stored['finishedAt'] ?? null),
            'welcomedAt' => $this->toTime($stored['welcomedAt'] ?? null),
            'remindAfter' => $this->toTime($stored['remindAfter'] ?? null),
            'readyAt' => $this->toTime($stored['readyAt'] ?? null),
            'seenVersion' => isset($stored['seenVersion']) ? $this->toText($stored['seenVersion']) : '',
            'newStore' => isset($stored['newStore']) ? (bool) $stored['newStore'] : null,
        ];
    }

    /**
     * Stores the record as it is handed in. The first time anything is remembered, whether the store is new is
     * remembered with it (isNewStore()).
     *
     * @param array<string, mixed> $state As get() gives it
     */
    public function set(array $state): void
    {
        if (!isset($state['newStore'])) {
            $state['newStore'] = $this->isNewStore();
        }

        $this->systemVariables->set(self::VARIABLE, (string) \json_encode($state));
    }

    /**
     * Whether the store was new when the setup assistant first ran. Decided once and remembered: what happens
     * during the setup (a saved cart, a test order) changes nothing. Before the assistant ran, it is worked out
     * live.
     */
    #[LegacyName('ConfigboxSetupAssistant::isNewStore')]
    public function isNewStore(): bool
    {
        $state = $this->get();

        if ($state['newStore'] !== null) {
            return $state['newStore'];
        }

        // An upgrade gave the store a seenVersion (3.8.520). A store that never finished the old wizard got none:
        // its orders show it.
        return $state['seenVersion'] === '' && !$this->hasPlacedOrders();
    }

    /**
     * @return bool Whether an order or a request was ever placed. Records of a cart in the classic checkout
     *              (status 0 and 1: checkout not finished, 8: saved cart) do not count.
     */
    protected function hasPlacedOrders(): bool
    {
        $queries = [
            '#__cbx_order' => 'SELECT 1 FROM `#__cbx_order` LIMIT 1',
            '#__cbx_classic_order_records' => 'SELECT 1 FROM `#__cbx_classic_order_records` WHERE `status` NOT IN (0, 1, 8) LIMIT 1',
        ];

        foreach ($queries as $table => $query) {
            if ($this->schema->hasTable($table) && $this->database->getValue($query)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> What the owner chose in the assistant; none while they have not chosen yet
     */
    #[LegacyName('ConfigboxSetupAssistant::getChosenFeatures')]
    public function getChosenFeatures(): array
    {
        return $this->get()['features'];
    }

    /**
     * @return bool Whether the owner has chosen yet
     */
    #[LegacyName('ConfigboxSetupAssistant::hasChosen')]
    public function hasChosen(): bool
    {
        return $this->get()['chosenAt'] !== 0;
    }

    /**
     * @return list<string> The steps the owner skipped (and has not done since)
     */
    #[LegacyName('ConfigboxSetupAssistant::getSkippedSteps')]
    public function getSkippedSteps(): array
    {
        return $this->get()['skipped'];
    }

    /**
     * @return bool Whether the owner saved or confirmed the step
     */
    #[LegacyName('ConfigboxSetupAssistant::isDone')]
    public function isDone(string $key): bool
    {
        return \in_array($this->stepKeys->resolve($key), $this->get()['done'], true);
    }

    /**
     * The owner reached the end: what was new to the store is not new any more.
     */
    #[LegacyName('ConfigboxSetupAssistant::markFinished')]
    public function markFinished(): void
    {
        $state = $this->get();
        $state['finishedAt'] = $this->now();
        $state['seenVersion'] = ShippedSteps::VERSION;
        $this->set($state);
    }

    /**
     * The welcome was shown (the dashboard sends a store there once, before anything was set up).
     */
    #[LegacyName('ConfigboxSetupAssistant::markWelcomed')]
    public function markWelcomed(): void
    {
        $state = $this->get();
        $state['welcomedAt'] = $this->now();
        $state['remindAfter'] = 0;
        $this->set($state);
    }

    /**
     * "Remind me later" on an upgrader's welcome: the dashboard asks again after some days (one at least).
     */
    #[LegacyName('ConfigboxSetupAssistant::remindLater')]
    public function remindLater(int $days = 3): void
    {
        $state = $this->get();
        $state['remindAfter'] = $this->now() + 86400 * \max(1, $days);
        $state['welcomedAt'] = $this->now();
        $this->set($state);
    }

    /**
     * Forgets everything (the test automation's reset; a store that wants to start over).
     */
    #[LegacyName('ConfigboxSetupAssistant::reset')]
    public function clear(): void
    {
        $this->systemVariables->set(self::VARIABLE, '');
    }

    /**
     * A stored key as a text, the way PHP's (string) reads it: a list is "Array", as it always was.
     */
    protected function toText(mixed $value): string
    {
        if (\is_array($value)) {
            return 'Array';
        }

        return (\is_scalar($value) || $value === null) ? (string) $value : '';
    }

    /**
     * A stored moment as a whole number, the way PHP's (int) reads it: a list with something in it is 1.
     */
    protected function toTime(mixed $value): int
    {
        if (\is_array($value)) {
            return ($value === []) ? 0 : 1;
        }

        return \is_scalar($value) ? (int) $value : 0;
    }

    /**
     * @return int The time, as a unix timestamp
     */
    protected function now(): int
    {
        return \time();
    }
}
