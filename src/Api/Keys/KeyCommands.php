<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Staff\StaffFinder;
use Rovexo\CbxCore\Api\Tokens\NewTokens;
use Rovexo\CbxCore\Api\Tokens\ScopeLists;
use Rovexo\CbxCore\Api\Tokens\ScopePresets;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Errors\ValidationException;

/**
 * What the commands `cbx:key:*` do, for the consoles of all hosts: they read the arguments, call this and print.
 */
class KeyCommands
{
    public function __construct(
        protected Database $database,
        protected StaffKeys $staffKeys,
        protected NewTokens $newTokens,
        protected ScopeLists $lists,
        protected ScopePresets $presets,
        protected KeyRights $rights,
        protected AccessCheck $access,
        protected StaffFinder $staff,
    ) {
    }

    /**
     * Makes a key. Without an owner, a customer or $server it is a key of the store.
     *
     * @param list<string> $permissions
     * @param string $owner User name of the member of staff a personal key is for
     * @param bool $everything Personal key: everything its owner may do
     * @param int $customerId The customer a customer's key acts as
     * @param string $contact User name of the person to ask about a store key
     * @return array{id: int, token: string, name: string, scopes: list<string>, expires: string|null}
     * @throws ValidationException
     */
    public function create(
        string $name,
        array $permissions = [],
        string $preset = '',
        string $owner = '',
        bool $everything = false,
        int $customerId = 0,
        bool $server = false,
        string $contact = '',
        ?string $expires = null,
        ?float $orderLimit = null,
    ): array {
        if (($owner !== '' ? 1 : 0) + ($customerId > 0 ? 1 : 0) + ($server ? 1 : 0) > 1) {
            throw new ValidationException('A key is for one of these: a member of staff (--owner), a customer (--for-customer), or the command line (--server).');
        }

        if ($preset !== '') {
            $permissions = \array_merge($this->presets->expand($preset), $permissions);
        }

        if ($everything && $owner === '') {
            throw new ValidationException('--everything is for a personal key: name its owner with --owner.');
        }

        if ($owner !== '') {
            return $this->staffKeys->makePersonal($this->staff->getId($owner), $name, $everything, $permissions, $expires, NewTokens::VIA_CLI, 0);
        }

        if ($server) {
            return $this->staffKeys->makeForServer($name, $permissions, $expires, NewTokens::VIA_CLI, 0);
        }

        if ($customerId > 0) {
            // As the tool of the assistants asks: the key acts as this customer
            if (!$this->access->may('customers:manage')) {
                throw new ValidationException('A key that acts as a customer needs customers:manage on the key this command runs with.');
            }

            $made = $this->newTokens->mint($name, $this->lists->normalise($permissions), $expires, $customerId, $orderLimit);
            $this->newTokens->recordMaker($made['id'], NewTokens::VIA_CLI);

            return ['id' => $made['id'], 'token' => $made['token'], 'name' => $made['name'], 'scopes' => $made['scopes'], 'expires' => $made['expires']];
        }

        return $this->staffKeys->makeForStore($name, $permissions, ($contact !== '') ? $this->staff->getId($contact) : 0, $expires, NewTokens::VIA_CLI, 0);
    }

    /**
     * @return list<array{id: int, name: string, kind: string, for: string, permissions: string, state: string, expires: string, lastUsed: string}>
     */
    public function getList(bool $withEnded = false): array
    {
        $list = [];

        foreach (Row::listOf($this->database->getRows('SELECT * FROM `#__cbx_api_tokens` WHERE `client_id` = \'\'' . ($withEnded ? '' : ' AND `revoked` = 0') . ' ORDER BY `id`')) as $key) {
            $state = $this->getState($key);

            if ($state !== 'active' && !$withEnded) {
                continue;
            }

            $list[] = [
                'id' => $key->int('id'),
                'name' => $key->string('name'),
                'kind' => $this->getKind($key),
                'for' => $this->getHolder($key),
                'permissions' => $this->describePermissions($key),
                'state' => $state,
                'expires' => $key->string('expires', 'never'),
                'lastUsed' => $key->string('last_used', 'never'),
            ];
        }

        return $list;
    }

    /**
     * What the key this command runs with may do.
     *
     * @return list<string>
     */
    public function getHeld(): array
    {
        return $this->access->getSet()->toList();
    }

    protected function getKind(Row $key): string
    {
        return ($key->string('kind') !== '') ? $key->string('kind') : (($key->int('cb_user_id') > 0) ? 'customer' : KeyHolder::STORE);
    }

    protected function getHolder(Row $key): string
    {
        $account = $key->int(($key->string('kind') === KeyHolder::PERSONAL) ? 'owner_account_id' : 'contact_account_id');

        if ($account > 0) {
            return $this->staff->getUsername($account);
        }

        return ($key->int('cb_user_id') > 0) ? 'customer ' . $key->int('cb_user_id') : '';
    }

    protected function describePermissions(Row $key): string
    {
        if ($key->int('holds_everything') !== 1) {
            return \str_replace(',', ', ', $key->string('scopes'));
        }

        $everything = ($key->string('kind') === KeyHolder::PERSONAL) ? 'everything its owner may do' : 'everything';

        return $everything . (($key->string('scopes') !== '') ? ', ' . \str_replace(',', ', ', $key->string('scopes')) : '');
    }

    protected function getState(Row $key): string
    {
        if ($key->int('revoked') === 1) {
            return 'revoked';
        }

        if ($key->string('expires') !== '' && $key->string('expires') < \gmdate('Y-m-d H:i:s')) {
            return 'expired';
        }

        return ($key->string('kind') === KeyHolder::PERSONAL && $this->rights->getPermissions($key) === []) ? 'without rights' : 'active';
    }
}
