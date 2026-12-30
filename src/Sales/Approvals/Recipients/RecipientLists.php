<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Who decides the store's approvals and is told about them: the lists, as the store keeps them.
 *
 * Per kind of approval the store lists user ACCOUNTS; a row "default" stands for every kind that names nobody
 * of its own. Being listed is what lets an account decide (StoreDeciders asks isListed() before the host's
 * permission), so the lists may name any account of the site.
 *
 * Kept in the Commerce settings, key `approval_recipients`, as JSON:
 *   {"default": {"users": [12, 40]}, "ai_agent": {"users": [44]}, ...}
 *
 * The quote waiting for prices has no fall-back to "default": nobody was told about those before, so nobody
 * is unless the store names somebody for them (Settings > Quotes).
 *
 * This class reads. RecipientListChanges writes (and keeps the approvers' website group in step).
 *
 * The lists are read once per request; forget() drops them.
 *
 * @see docs/technical/com_configbox_approvals.md
 */
class RecipientLists
{
    public const SETTING_KEY = 'approval_recipients';

    public const DEFAULT_ROW = 'default';

    /** The kinds that do NOT fall back to the default row when they name nobody */
    public const NO_FALLBACK = [ApprovalTypes::PRICE_RELEASE];

    /** @var array<array-key, array{users: list<int|string>}>|null Row (default or a kind) => its accounts */
    protected ?array $lists = null;

    public function __construct(protected CommerceSettings $settings)
    {
    }

    /**
     * @return array<array-key, array{users: list<int|string>}> Row (default or a kind) => users
     */
    #[LegacyName('ConfigboxApprovalRecipients::getConfig')]
    public function getAll(): array
    {
        if ($this->lists !== null) {
            return $this->lists;
        }

        $lists = [];

        foreach ($this->getStored() as $row => $entry) {
            $lists[$row] = $this->clean($entry);
        }

        return $this->lists = $lists;
    }

    /**
     * The setting as stored, rows of before included (groups, emails) - for the conversion to accounts only.
     *
     * @return array<array-key, mixed>
     */
    public function getStored(): array
    {
        $decoded = \json_decode((string) $this->settings->get(self::SETTING_KEY, ''), true);

        return \is_array($decoded) ? $decoded : [];
    }

    /**
     * @param mixed $entry A row as a form or the stored setting gives it
     * @return array{users: list<int|string>} The account ids, once each: a number as a whole number, any
     *                                         other text trimmed
     */
    #[LegacyName('ConfigboxApprovalRecipients::cleanEntry')]
    public function clean(mixed $entry): array
    {
        $users = [];
        $given = (\is_array($entry) && isset($entry['users'])) ? $entry['users'] : [];

        foreach ((array) $given as $id) {
            if (\is_numeric($id)) {
                $id = (int) $id;
            } elseif (\is_array($id)) {
                // A list inside the list was written as the text "Array" before the types, and still is
                $id = 'Array';
            } else {
                $id = (\is_scalar($id) || $id instanceof \Stringable) ? \trim((string) $id) : '';
            }

            if ($id !== 0 && $id !== '' && !\in_array($id, $users, true)) {
                $users[] = $id;
            }
        }

        return ['users' => $users];
    }

    /**
     * What a kind uses: its own row, else the default row (except the kinds without a fall-back).
     *
     * @return array{users: list<int|string>, inherited: bool} inherited: taken from the default row
     */
    #[LegacyName('ConfigboxApprovalRecipients::getEffectiveEntry')]
    public function getEffective(string $type): array
    {
        $lists = $this->getAll();
        $own = $lists[$type] ?? ['users' => []];

        if ($own['users'] !== [] || \in_array($type, self::NO_FALLBACK, true)) {
            return ['users' => $own['users'], 'inherited' => false];
        }

        $default = $lists[self::DEFAULT_ROW] ?? ['users' => []];

        return ['users' => $default['users'], 'inherited' => true];
    }

    /**
     * @return list<string> Every account any list names (ids as texts)
     */
    #[LegacyName('ConfigboxApprovalRecipients::getListedUserIds')]
    public function getListedAccountIds(): array
    {
        $ids = [];

        foreach ($this->getAll() as $entry) {
            foreach ($entry['users'] as $accountId) {
                $ids[(string) $accountId] = (string) $accountId;
            }
        }

        return \array_values($ids);
    }

    /**
     * Whether a list names the account - which lets it decide the store's approvals.
     *
     * @param int|string $accountId The host's account id; 0, '' and '0' are nobody
     */
    #[LegacyName('ConfigboxApprovalRecipients::isListed')]
    public function isListed(int|string $accountId): bool
    {
        return $accountId && \in_array((string) $accountId, $this->getListedAccountIds(), true);
    }

    /**
     * Whether the account is named for a kind: in its own list, or in the default one while the kind has none.
     *
     * @param int|string $accountId The host's account id; 0, '' and '0' are nobody
     */
    public function isListedFor(int|string $accountId, string $kind): bool
    {
        return $accountId && \in_array((string) $accountId, \array_map('\strval', $this->getEffective($kind)['users']), true);
    }

    /**
     * Makes the next question read the setting again.
     */
    public function forget(): void
    {
        $this->lists = null;
    }
}
