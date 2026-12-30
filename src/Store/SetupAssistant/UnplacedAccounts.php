<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use ConfigboxGroupAssignment;
use ConfigboxGroupBackfill;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The groups step's shortcut: puts accounts the step lists as in no group into a website group, and optionally a
 * customer group. Shared by the step's screen and the back-office assistant's tool, so the guard cannot be left
 * out of either.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\UnplacedAccounts`.
 */
class UnplacedAccounts
{
    public function __construct(protected SetupWebsiteGroups $websiteGroups)
    {
    }

    /**
     * Only accounts the step lists change - nobody else's groups move through this shortcut, whatever ids are asked
     * for.
     *
     * @param array<array-key, mixed> $ids             Platform user ids
     * @param int|string              $websiteGroupId  The website group to put them in
     * @param int                     $customerGroupId 0 to leave customer groups as they are
     * @return array<string, mixed>|null success, message, skipped, notes, placed, remaining - or null when none of
     *                                   the ids is listed (they are in a group already)
     */
    #[LegacyName('ConfigboxSetupAssistant::assignUnplacedAccounts')]
    public function assign(array $ids, int|string $websiteGroupId, int $customerGroupId = 0): ?array
    {
        $listed = [];
        foreach ($this->getListedIds() as $id) {
            $listed[$id] = true;
        }

        $chosen = [];
        foreach ($ids as $id) {
            if ((\is_int($id) || \is_string($id)) && isset($listed[(string) $id])) {
                $chosen[] = $id;
            }
        }

        if (!$chosen) {
            return null;
        }

        $result = $this->addToWebsiteGroup($chosen, $websiteGroupId);

        if (empty($result['success'])) {
            return ['success' => false, 'message' => $result['message'] ?? null];
        }

        $messages = [$result['message'] ?? null];
        $skipped = StepValues::map($result['skipped'] ?? []);
        $notes = StepValues::map($result['notes'] ?? []);

        if ($customerGroupId) {
            $customer = $this->setCustomerGroup($chosen, $customerGroupId);
            $messages[] = $customer['message'] ?? null;
            // "Already in that group" is no news for a customer group nobody chose before.
            foreach (StepValues::map($customer['skipped'] ?? []) as $skip) {
                $skipped[] = $skip;
            }
            $notes = \array_merge($notes, StepValues::map($customer['notes'] ?? []));
        }

        // Who is in the chosen group now is placed: off the stored list, whether added just now or before.
        $placed = [];
        foreach ($chosen as $id) {
            if ($this->websiteGroups->hasMember($websiteGroupId, $id)) {
                $placed[] = $id;
            }
        }

        $this->forgetListed($placed);

        return [
            'success'   => true,
            'message'   => \implode(' ', \array_filter(StepValues::texts($messages))),
            'skipped'   => $skipped,
            'notes'     => $notes,
            'placed'    => $placed,
            'remaining' => \count($this->getListedIds()),
        ];
    }

    /**
     * @return list<string> The accounts the groups step lists as in no group of the store, live
     */
    protected function getListedIds(): array
    {
        $ids = [];

        foreach (StepValues::map(ConfigboxGroupBackfill::getUnplacedAccounts()) as $account) {
            if (\is_array($account)) {
                $ids[] = StepValues::text($account['id'] ?? '');
            }
        }

        return $ids;
    }

    /**
     * @param list<int|string> $ids The accounts that are placed now: off the stored list
     */
    protected function forgetListed(array $ids): void
    {
        ConfigboxGroupBackfill::forgetUncertain($ids);
    }

    /**
     * @param list<int|string> $ids The host's accounts; the group change reads each as a whole number
     * @return array<array-key, mixed> success, message, changed, skipped (each: id, name, reason), notes
     */
    protected function addToWebsiteGroup(array $ids, int|string $websiteGroupId): array
    {
        return StepValues::map(ConfigboxGroupAssignment::changeWebsiteGroup(ConfigboxGroupAssignment::KIND_PLATFORM_USERS, \array_map('intval', $ids), $websiteGroupId, true));
    }

    /**
     * @param list<int|string> $ids
     * @return array<array-key, mixed> success, message, changed, skipped (each: id, name, reason), notes
     */
    protected function setCustomerGroup(array $ids, int $customerGroupId): array
    {
        return StepValues::map(ConfigboxGroupAssignment::setCustomerGroup(ConfigboxGroupAssignment::KIND_PLATFORM_USERS, \array_map('intval', $ids), $customerGroupId));
    }
}
