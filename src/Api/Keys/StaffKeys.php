<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Actor;
use Rovexo\CbxCore\Access\CurrentActor;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\PermissionSet;
use Rovexo\CbxCore\Api\Tokens\NewTokens;
use Rovexo\CbxCore\Api\Tokens\ScopeLists;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Makes and changes the keys of the store and of its staff. Nobody gives a key more than they hold themselves: not
 * when it is made, and not when it is changed.
 *
 * AROUND A NEW KEY: the event `onCbxBeforeKeyMade(KeyHolder $holder, string $name, array $permissions)` may refuse it
 * with a ValidationException.
 */
class StaffKeys
{
    public const EVENT_BEFORE_MADE = 'onCbxBeforeKeyMade';

    /** A personal key lives a year at most */
    public const MOST_DAYS_PERSONAL = 365;

    public function __construct(
        protected Database $database,
        protected NewTokens $newTokens,
        protected ScopeLists $lists,
        protected AccessCheck $access,
        protected Permissions $permissions,
        protected KeyRights $rights,
        protected CurrentActor $currentActor,
    ) {
    }

    /**
     * A key for one's own scripts and AI tools.
     *
     * @param int $ownerId The host's account it works for
     * @param bool $everything Everything the owner may do, now and later; PHP code only if it is in the list
     * @param list<string> $permissions With $everything only `code:manage` counts
     * @param string|null $expires As NewTokens::mint() reads it; null for the longest time there is
     * @return array{id: int, token: string, name: string, scopes: list<string>, expires: string|null}
     * @throws ValidationException
     */
    public function makePersonal(int $ownerId, string $name, bool $everything, array $permissions, ?string $expires, string $via, int $makerId): array
    {
        if (!$this->rights->mayHavePersonalKeys($ownerId)) {
            throw new ValidationException(KText::_('KEY_NO_PERSONAL_KEYS', 'This account cannot have personal keys. They are for people who may open CBX and are not limited to their own sales partners.'));
        }

        $code = $this->permissions->of('code', Permissions::LEVEL_MANAGE);
        $wanted = $everything ? \array_values(\array_intersect($permissions, [$code])) : $this->lists->normalise($permissions);

        $this->assertHeld($wanted, $this->access->getSet(new Actor(Actor::PERSON, $ownerId)));
        $this->assertHeld($wanted, $this->access->getSet());

        if ($everything) {
            $this->assertMayGiveEverything($ownerId);
        }

        return $this->make($name, $wanted, $this->limitExpiry($expires), new KeyHolder(KeyHolder::PERSONAL, $ownerId, $everything), $via, $makerId);
    }

    /**
     * A key for another system.
     *
     * @param list<string> $permissions
     * @param int $contactId The host's account of the person to ask about it
     * @param string|null $expires null for a key that never runs out
     * @return array{id: int, token: string, name: string, scopes: list<string>, expires: string|null}
     * @throws ValidationException
     */
    public function makeForStore(string $name, array $permissions, int $contactId, ?string $expires, string $via, int $makerId): array
    {
        $wanted = $this->lists->normalise($permissions);
        $this->assertHeld($wanted, $this->access->getSet());

        return $this->make($name, $wanted, $expires, new KeyHolder(KeyHolder::STORE, 0, false, $contactId), $via, $makerId);
    }

    /**
     * A second key for the command line of this server, for a job that should not hold every right.
     *
     * @param list<string> $permissions
     * @return array{id: int, token: string, name: string, scopes: list<string>, expires: string|null}
     * @throws ValidationException
     */
    public function makeForServer(string $name, array $permissions, ?string $expires, string $via, int $makerId): array
    {
        $wanted = $this->lists->normalise($permissions);
        $this->assertHeld($wanted, $this->access->getSet());

        return $this->make($name, $wanted, $expires, new KeyHolder(KeyHolder::SERVER), $via, $makerId);
    }

    /**
     * Changes what a key may do. Whoever changes it holds every right the key gets with it; what it had, it may keep.
     *
     * @param list<string> $permissions
     * @throws ValidationException
     */
    public function changePermissions(int $keyId, bool $everything, array $permissions): void
    {
        [$everything, $wanted] = $this->checkChange($keyId, $everything, $permissions);

        $this->database->run(
            'UPDATE `#__cbx_api_tokens` SET `scopes` = :scopes, `holds_everything` = :everything WHERE `id` = :id',
            ['scopes' => \implode(',', $wanted), 'everything' => $everything ? 1 : 0, 'id' => $keyId]
        );
    }

    /**
     * Whether changePermissions() would do it; changes nothing.
     *
     * @param list<string> $permissions
     * @return array{0: bool, 1: list<string>} What would be written: everything or not, and the permissions
     * @throws ValidationException When whoever is signed in may not
     */
    public function checkChange(int $keyId, bool $everything, array $permissions): array
    {
        $key = Row::of($this->database->getRow('SELECT * FROM `#__cbx_api_tokens` WHERE `id` = :id AND `revoked` = 0', ['id' => $keyId]));

        if ($key === null || !\in_array($key->string('kind'), [KeyHolder::PERSONAL, KeyHolder::STORE, KeyHolder::SERVER], true)) {
            throw new ValidationException(KText::_('KEY_CANNOT_CHANGE', 'This key cannot be changed. Make a new one instead.'));
        }

        $everything = $everything && $key->string('kind') !== KeyHolder::STORE;
        $hadEverything = $key->int('holds_everything') === 1;
        $code = $this->permissions->of('code', Permissions::LEVEL_MANAGE);
        $wanted = $everything ? \array_values(\array_intersect($permissions, [$code])) : $this->lists->normalise($permissions);

        if ($everything && !$hadEverything) {
            $this->assertMayGiveEverything(($key->string('kind') === KeyHolder::PERSONAL) ? $key->int('owner_account_id') : 0);
        }

        $had = new PermissionSet(\explode(',', $key->string('scopes')), $hadEverything && $key->string('kind') === KeyHolder::SERVER);
        $this->assertHeld(\array_values(\array_filter($wanted, static fn (string $permission): bool => !$had->covers($permission))), $this->access->getSet());

        return [$everything, $wanted];
    }

    /**
     * @param list<string> $wanted
     * @return array{id: int, token: string, name: string, scopes: list<string>, expires: string|null}
     */
    protected function make(string $name, array $wanted, ?string $expires, KeyHolder $holder, string $via, int $makerId): array
    {
        Observers::triggerEvent(self::EVENT_BEFORE_MADE, [$holder, $name, $wanted]);

        $made = $this->newTokens->mint($name, $wanted, $expires, 0, null, $holder);
        $this->newTokens->recordMaker($made['id'], $via, $makerId);

        return ['id' => $made['id'], 'token' => $made['token'], 'name' => $made['name'], 'scopes' => $made['scopes'], 'expires' => $made['expires']];
    }

    /**
     * "Everything" follows its owner, so it is theirs to give: signed in themselves, not with a key or an assistant.
     *
     * @param int $ownerId 0 for a key without an owner
     * @throws ValidationException
     */
    protected function assertMayGiveEverything(int $ownerId): void
    {
        $actor = $this->currentActor->get();
        $isOwner = $ownerId !== 0 && $actor->kind === Actor::PERSON && $actor->accountId === $ownerId && $actor->limit === null;

        if (!$isOwner && !$this->access->isUnlimited()) {
            throw new ValidationException(KText::_('KEY_EVERYTHING_NEEDS_EVERYTHING', 'Only somebody who may do everything can give a key every right.'));
        }
    }

    /**
     * @param list<string> $wanted
     * @throws ValidationException
     */
    protected function assertHeld(array $wanted, PermissionSet $held): void
    {
        // The store itself and the server's key with every right may give any
        if ($this->access->isUnlimited()) {
            return;
        }

        $missing = \array_values(\array_filter($wanted, static fn (string $permission): bool => !$held->covers($permission)));

        if ($missing !== []) {
            throw new ValidationException(\sprintf(
                KText::_('KEY_MORE_THAN_HELD', 'A key cannot do more than you may do yourself. Not among your rights: %s.'),
                \implode(', ', \array_map($this->permissions->getLabel(...), $missing))
            ));
        }
    }

    /**
     * @throws ValidationException For a time after the longest a personal key lives
     */
    protected function limitExpiry(?string $expires): string
    {
        $latest = $this->getNow() + self::MOST_DAYS_PERSONAL * 86400;

        if ($expires === null || \trim($expires) === '') {
            // With its zone: NewTokens reads a time without one in the server's
            return \gmdate('Y-m-d H:i:s', $latest) . ' UTC';
        }

        $wanted = \strtotime($expires);

        // A day more: a date without a time is read in the server's time zone
        if ($wanted !== false && $wanted > $latest + 86400) {
            throw new ValidationException(KText::_('KEY_PERSONAL_ONE_YEAR', 'A personal key lives for one year at most.'));
        }

        return $expires;
    }

    protected function getNow(): int
    {
        return \time();
    }
}
