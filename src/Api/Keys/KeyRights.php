<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Actor;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\PermissionSet;
use Rovexo\CbxCore\Access\RegionalLimit;
use Rovexo\CbxCore\Api\Tokens\TokenScopes;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * What a key may do at this moment.
 *
 *   personal   what both the key and its owner may do. "Everything I may do" follows the owner; PHP code is in it
 *              only when it was ticked. Without an owner who may open CBX the key does nothing
 *   store      what is written in the key
 *   server     what is written in the key, or everything
 *
 * Asked on every call, so a right that is taken from somebody is gone from their keys at once.
 */
class KeyRights
{
    public function __construct(protected AccessCheck $access, protected Permissions $permissions, protected RegionalLimit $regionalLimit, protected TokenScopes $scopes)
    {
    }

    /**
     * @param Row $key The key's row of `#__cbx_api_tokens`
     * @return Actor|null Who acts with the key; null for a key of a customer, and for one that may do nothing now
     */
    public function getActor(Row $key): ?Actor
    {
        $written = $this->getWritten($key);

        return match ($key->string('kind')) {
            KeyHolder::PERSONAL => $this->mayHavePersonalKeys($key->int('owner_account_id'))
                ? new Actor(Actor::PERSONAL_KEY, $key->int('owner_account_id'), $written, $key->int('id'), $key->string('name'))
                : null,
            KeyHolder::STORE => new Actor(Actor::STORE_KEY, 0, $written, $key->int('id'), $key->string('name')),
            KeyHolder::SERVER => new Actor(Actor::SERVER_KEY, 0, $written, $key->int('id'), $key->string('name')),
            default => null,
        };
    }

    /**
     * The permissions a key holds at this moment, as a list.
     *
     * @return list<string> Empty for a key that may do nothing now
     */
    public function getPermissions(Row $key): array
    {
        $actor = $this->getActor($key);

        if ($actor === null) {
            return [];
        }

        // What works as a customer is no permission of the store: a key without a customer reads the public shop with it
        $asCustomer = ($actor->kind === Actor::STORE_KEY)
            ? \array_values(\array_filter($this->getWritten($key)->toList(), $this->scopes->actsAsOnePerson(...)))
            : [];

        return ($asCustomer !== []) ? $asCustomer : $this->compact($this->access->getSet($actor));
    }

    /**
     * Whether an account may have personal keys: it can open CBX, and is not limited to its own sales partners - the
     * API cannot limit its records to those. The store can switch personal keys off; they stop until it is on again.
     */
    public function mayHavePersonalKeys(int $accountId): bool
    {
        return $accountId !== 0 && $this->arePersonalKeysAllowed() && $this->access->mayAccountOpen($accountId) && !$this->regionalLimit->appliesTo($accountId);
    }

    /**
     * The switch of the settings.
     */
    public function arePersonalKeysAllowed(): bool
    {
        return \ConfigboxAdminAssistantHelper::getSettings()['personalKeysAllowed'];
    }

    /**
     * What is written in the key, whatever its owner may do.
     */
    protected function getWritten(Row $key): PermissionSet
    {
        $ticked = \array_values(\array_filter(\array_map('trim', \explode(',', $key->string('scopes')))));

        if ($key->int('holds_everything') !== 1) {
            return new PermissionSet($ticked);
        }

        if ($key->string('kind') === KeyHolder::SERVER) {
            return PermissionSet::everything();
        }

        $code = $this->permissions->of('code', Permissions::LEVEL_MANAGE);

        return \in_array($code, $ticked, true)
            ? PermissionSet::everything()
            : PermissionSet::everything()->without([$code], $this->permissions);
    }

    /**
     * Without a view that manage of the same area includes.
     *
     * @return list<string>
     */
    protected function compact(PermissionSet $set): array
    {
        $list = $set->toList();

        return \array_values(\array_filter($list, function (string $permission) use ($list): bool {
            $parsed = Permissions::parse($permission);

            return $parsed === null || $parsed[1] !== Permissions::LEVEL_VIEW || !\in_array($this->permissions->of($parsed[0], Permissions::LEVEL_MANAGE), $list, true);
        }));
    }
}
