<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Properties\ListState;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * What the list of carriers says about each account: whether prices come and whether shipments have a status.
 * "Working" stands there only when the carrier has answered with the settings as they are.
 */
class CarrierStates
{
    public function __construct(protected Database $database, protected CarrierAccounts $accounts, protected CarrierModules $modules)
    {
    }

    public function getOfPrices(int $accountId): ListState
    {
        $account = $this->accounts->find($accountId);
        $before = $this->getBeforeAnswer($account);
        if ($before !== null || $account === null) {
            return $before ?? new ListState(ListState::NEUTRAL, '');
        }
        $last = Row::of($this->database->getRow('SELECT `answered_at`, `problem_kind`, `problem` FROM `#__cbx_carrier_accounts` WHERE `id` = :id', ['id' => $accountId]));
        $kind = ($last !== null) ? $last->string('problem_kind') : '';
        if ($last !== null && $kind !== '') {
            return new ListState(ListState::ATTENTION, $this->getProblemText($kind), $last->string('problem'));
        }
        if ($account->test) {
            return new ListState(ListState::ATTENTION, KText::_('CBX_CARRIER_TEST', 'Test mode'), KText::_('CBX_CARRIER_STATE_TEST_DETAIL', 'Buyers see prices that are not real.'));
        }
        if ($last === null || $last->string('answered_at') === '') {
            return new ListState(ListState::NEUTRAL, KText::_('CBX_CARRIER_STATE_NOT_ASKED', 'Not asked yet'));
        }

        return new ListState(ListState::OK, KText::_('CBX_CARRIER_STATE_WORKING', 'Working'));
    }

    public function getOfTracking(int $accountId): ListState
    {
        $account = $this->accounts->find($accountId);
        if ($account !== null && $this->modules->find($account->moduleKey) !== null && !$this->modules->find($account->moduleKey) instanceof TracksShipments) {
            return new ListState(ListState::NEUTRAL, KText::_('CBX_CARRIER_STATE_NO_TRACKING', 'Not with this carrier'));
        }

        return $this->getBeforeAnswer($account) ?? new ListState(ListState::OK, KText::_('CBX_CARRIER_STATE_AVAILABLE', 'Available'));
    }

    /**
     * What keeps the carrier from being asked at all.
     */
    protected function getBeforeAnswer(?CarrierAccount $account): ?ListState
    {
        if ($account === null) {
            return new ListState(ListState::NEUTRAL, '');
        }
        if ($this->modules->find($account->moduleKey) === null) {
            return new ListState(ListState::ATTENTION, KText::_('CBX_CARRIER_STATE_NOT_INSTALLED', 'Not installed'));
        }
        if (!$account->active) {
            return new ListState(ListState::NEUTRAL, KText::_('CBX_CARRIER_STATE_OFF', 'Off'));
        }
        $missing = $this->modules->getMissing($account->moduleKey, static fn (string $name): string => $account->get($name));
        if ($missing !== []) {
            return new ListState(ListState::ATTENTION, \sprintf(KText::_('CBX_CARRIER_STATE_MISSING', '%s missing'), $missing[0]), (\count($missing) > 1) ? \implode(', ', $missing) : '');
        }

        return null;
    }

    protected function getProblemText(string $kind): string
    {
        return match ($kind) {
            CarrierProblem::SETTINGS => KText::_('CBX_CARRIER_STATE_REFUSED', 'Settings refused'),
            CarrierProblem::UNREACHABLE => KText::_('CBX_CARRIER_STATE_UNREACHABLE', 'No answer'),
            default => KText::_('CBX_CARRIER_STATE_ERROR', 'Answered with an error'),
        };
    }
}
