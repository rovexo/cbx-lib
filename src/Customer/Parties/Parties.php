<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Parties;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Whose party is whose: the party of a website account and of a customer record, the account of a party, and
 * how to reach the person.
 *
 * A person who signs in has three records: the host's account, the customer record (`#__cbx_users`) and
 * the party (`#__cbx_party`). The customer record and the party both name the account (`platform_user_id`):
 * that is where they meet. A party an agent keeps for a customer has no account.
 *
 * Nothing is remembered: a party made during the request is found by the next question.
 */
class Parties
{
    /** What a customer record has for the first name when the host knows one word only */
    public const NO_FIRST_NAME = 'No first name';

    public function __construct(protected Database $database, protected PartyRecords $records)
    {
    }

    /**
     * @param int|string|null $accountId The host's id of a website account
     * @return int|null The party of that account; null for no account (null, '', 0, what is no number) and for
     *                  an account without a party
     */
    #[LegacyName('ConfigboxCommerce2Party::getPartyIdByPlatformUserId')]
    public function getIdOfAccount(int|string|null $accountId): ?int
    {
        if ($accountId === null || $accountId === '' || (int) $accountId === 0) {
            return null;
        }

        $id = $this->database->getValue(
            'SELECT `id` FROM `#__cbx_party` WHERE `platform_user_id` = :account LIMIT 1',
            ['account' => (string) $accountId]
        );

        return $id ? (int) $id : null;
    }

    /**
     * The person of an account got another name at the host: quotes, orders and lists show the party's name, so it follows.
     *
     * Only a name that is still the account's former one. What the store or the person wrote on the party stays, and so
     * does an organization's name.
     *
     * @param array{0: string, 1: string} $before First and last name as the customer record had them
     * @param array{0: string, 1: string} $after
     */
    public function followAccountName(int $accountId, array $before, array $after): void
    {
        [$firstBefore, $lastBefore] = $this->withoutPlaceholder($before);
        [$first, $last] = $this->withoutPlaceholder($after);
        $fullBefore = trim($firstBefore . ' ' . $lastBefore);
        $full = trim($first . ' ' . $last);

        if ($accountId === 0 || $fullBefore === '' || $full === '' || $fullBefore === $full) {
            return;
        }

        $this->database->run(
            "UPDATE `#__cbx_party` SET `display_name` = :name, `updated_at` = UTC_TIMESTAMP()
            WHERE `platform_user_id` = :account AND `kind` = 'person' AND `display_name` = :before",
            ['name' => $full, 'account' => $accountId, 'before' => $fullBefore]
        );
        $this->database->run(
            "UPDATE `#__cbx_party` SET `first_name` = :first, `last_name` = :last, `updated_at` = UTC_TIMESTAMP()
            WHERE `platform_user_id` = :account AND `kind` = 'person' AND COALESCE(`first_name`, '') = :firstBefore AND `last_name` = :lastBefore",
            ['first' => $first, 'last' => $last, 'account' => $accountId, 'firstBefore' => $firstBefore, 'lastBefore' => $lastBefore]
        );
    }

    /**
     * @param array{0: string, 1: string} $name
     * @return array{0: string, 1: string}
     */
    protected function withoutPlaceholder(array $name): array
    {
        return [($name[0] === self::NO_FIRST_NAME) ? '' : trim($name[0]), trim($name[1])];
    }

    /**
     * @return int The host's id of the account a party signs in with; 0 for a party without an account and for
     *             a party that is not there
     */
    #[LegacyName('ConfigboxCommerce2Party::getPlatformUserIdOfParty')]
    public function getAccountId(int $partyId): int
    {
        return (int) $this->database->getValue('SELECT `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id', ['id' => $partyId]);
    }

    /**
     * The e-mail address to reach a person at: what the checkout puts into its contact field.
     *
     * The party's own address first. Somebody with an account often has none on the party (a party made at the
     * first use starts without one); then the customer record of the same account has it. It is the same for a
     * person on their own and for a member of a company: both sign in as a person's party.
     *
     * @return string '' when neither has one
     */
    #[LegacyName('ConfigboxCommerce2Party::getContactEmail')]
    public function getContactEmail(int $partyId): string
    {
        $found = $this->database->getRow('SELECT `email`, `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id', ['id' => $partyId]);

        if ($found === null) {
            return '';
        }

        $party = new Row($found);
        $email = trim($party->string('email'));

        if ($email !== '' || $party->int('platform_user_id') === 0) {
            return $email;
        }

        return trim((string) $this->database->getValue(
            'SELECT `billing_email` FROM `#__cbx_users` WHERE `platform_user_id` = :userId AND `is_temporary` = 0 ORDER BY `id` LIMIT 1',
            ['userId' => $party->string('platform_user_id')]
        ));
    }

    /**
     * The party of a customer record. For a caller that knows the customer and has no session of the host to
     * ask (the storefront's MCP server works with a token).
     *
     * A customer without a website account has no party and cannot get one: quotes and orders belong to
     * somebody who can sign in and see them again. A visitor's temporary record has none either.
     *
     * @param int $customerId The id of the customer record (#__cbx_users)
     * @param bool $create Whether to make the party when the customer has an account but no party yet
     */
    #[LegacyName('ConfigboxCommerce2Party::getPartyIdForCbUser')]
    public function getIdOfCustomer(int $customerId, bool $create = true): ?int
    {
        if ($customerId === 0) {
            return null;
        }

        $found = $this->database->getRow(
            'SELECT `platform_user_id`, `billing_first_name` AS `firstname`, `billing_last_name` AS `lastname`, `billing_email` AS `email`, `is_temporary`
            FROM `#__cbx_users` WHERE `id` = :id',
            ['id' => $customerId]
        );

        if ($found === null) {
            return null;
        }

        $customer = new Row($found);

        if ($customer->int('platform_user_id') === 0 || $customer->int('is_temporary') === 1) {
            return null;
        }

        $partyId = $this->getIdOfAccount($customer->string('platform_user_id'));

        if ($partyId || !$create) {
            return $partyId;
        }

        return $this->records->createPerson($customer->string('platform_user_id'), [
            'first_name' => self::textOrNull($customer->string('firstname')),
            'last_name' => self::textOrNull($customer->string('lastname')),
            // The model makes it of the name parts
            'display_name' => null,
            'email' => self::textOrNull($customer->string('email')),
        ]);
    }

    /**
     * The customer records behind a party: those of the same website account. Used to move a sales partner's
     * people into the partner's customer group when the store approves the company.
     *
     * @return list<int> Ids of customer records (#__cbx_users); none for a party without an account
     */
    #[LegacyName('ConfigboxCommerce2Party::getCbUserIdsForParty')]
    public function getCustomerIds(int $partyId): array
    {
        return array_map('intval', $this->database->getColumn(
            'SELECT u.`id` FROM `#__cbx_party` AS p
            JOIN `#__cbx_users` AS u ON u.`platform_user_id` = p.`platform_user_id`
            WHERE p.`id` = :id AND p.`platform_user_id` IS NOT NULL AND p.`platform_user_id` != 0',
            ['id' => $partyId]
        ));
    }

    /**
     * @return string|null The text without spaces around it; null for an empty one
     */
    protected static function textOrNull(string $text): ?string
    {
        $text = trim($text);

        return ($text !== '') ? $text : null;
    }
}
