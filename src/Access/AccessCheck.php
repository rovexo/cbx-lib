<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use KLog;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Throwable;

/**
 * May they? The one check of the back office, the API, the assistants and the command line.
 *
 *     Cbx::get(AccessCheck::class)->may('quotes:view')
 *     Cbx::get(AccessCheck::class)->mayAccount(42, 'customers:approve')
 *
 * A person has what their roles in the host give them (StaffRights), asked of the host in this request: what is
 * taken away there counts from the next click. A personal key has what both the key and its owner have. A store key
 * and the server's key have what is written in the key. The store itself may do everything.
 *
 * A host that cannot answer is logged and taken as "no".
 *
 * AROUND A DECISION: the event `onCbxPermissionDecided(Actor $actor, string $permission, bool &$allowed)` runs for
 * every permission that was decided, once in a request. A store can refuse there, or allow what it has its own
 * reason to allow. It is not asked about full administrators, who may do everything.
 */
class AccessCheck
{
    public const EVENT_DECIDED = 'onCbxPermissionDecided';

    /** @var array<string, bool> */
    protected array $decided = [];

    /** @var array<int, bool> */
    protected array $fullAdministrators = [];

    public function __construct(
        protected Permissions $permissions,
        protected CurrentActor $currentActor,
        protected StaffRights $staffRights,
        protected AccessEvents $events,
        protected RegionalLimit $regionalLimit,
    ) {
    }

    /**
     * Whether whoever acts in this request has a permission.
     */
    public function may(string $permission): bool
    {
        return $this->actorMay($this->currentActor->get(), $permission);
    }

    /**
     * @param list<string> $permissions Any one of which is enough. ScreenPermissions::OPEN is whoever may open CBX
     */
    public function mayAnyOf(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($permission === ScreenPermissions::OPEN ? $this->mayOpen() : $this->may($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether whoever acts may open CBX at all.
     */
    public function mayOpen(): bool
    {
        $actor = $this->currentActor->get();

        if (!$actor->hasOwner()) {
            return $actor->kind !== Actor::NOBODY;
        }

        return $this->mayAccountOpen($actor->accountId);
    }

    public function mayAccountOpen(int $accountId): bool
    {
        return $accountId !== 0 && ($this->isFullAdministrator($accountId) || $this->ask(fn (): bool => $this->staffRights->mayOpenCbx($accountId), 'open CBX'));
    }

    /**
     * Whether an account of the host has a permission through its roles, signed in or not.
     */
    public function mayAccount(int $accountId, string $permission): bool
    {
        return $this->actorMay(new Actor(Actor::PERSON, $accountId), $permission);
    }

    public function actorMay(Actor $actor, string $permission): bool
    {
        // A typing mistake must not open anything
        if (!$this->permissions->exists($permission)) {
            KLog::log('Permissions: "' . $permission . '" is no permission, so nobody has it.', 'warning');

            return false;
        }

        if ($actor->limit !== null && !$actor->limit->covers($permission)) {
            return false;
        }

        if ($actor->hasOwner() && $this->isFullAdministrator($actor->accountId)) {
            return true;
        }

        // A regional sales manager works for their own sales partners: no other role lifts that
        if ($actor->hasOwner() && $this->regionalLimit->appliesTo($actor->accountId) && !$this->regionalLimit->allows($permission)) {
            return false;
        }

        $key = $actor->describe() . '|' . $permission;

        // A key's limit was looked at above, so the answer kept for its owner holds for it
        return $this->decided[$key] ??= $this->decide($actor, $permission);
    }

    /**
     * Everything whoever acts may do: for a page that shows it, and for a key that may not give more.
     */
    public function getSet(?Actor $actor = null): PermissionSet
    {
        $actor ??= $this->currentActor->get();
        $held = [];

        foreach ($this->permissions->getAll() as $permission) {
            if ($this->actorMay($actor, $permission)) {
                $held[] = $permission;
            }
        }

        return new PermissionSet($held);
    }

    /**
     * Whether an account may do everything in the host, and so everything here.
     */
    public function isFullAdministrator(int $accountId): bool
    {
        if ($accountId === 0) {
            return false;
        }

        return $this->fullAdministrators[$accountId] ??= $this->ask(fn (): bool => $this->staffRights->isFullAdministrator($accountId), 'be a full administrator');
    }

    /**
     * Whether whoever acts is a full administrator, or the store itself: for a screen nobody declared.
     */
    public function isUnlimited(): bool
    {
        $actor = $this->currentActor->get();

        if ($actor->limit !== null && !$actor->limit->isEverything()) {
            return false;
        }

        return $actor->kind === Actor::STORE || $actor->kind === Actor::SERVER_KEY || ($actor->hasOwner() && $this->isFullAdministrator($actor->accountId));
    }

    /**
     * Forgets the answers: roles were changed in this request.
     */
    public function forget(): void
    {
        $this->decided = [];
        $this->fullAdministrators = [];
        $this->regionalLimit->forget();
    }

    protected function decide(Actor $actor, string $permission): bool
    {
        // Nobody is signed in: there is nobody to ask an observer about
        if ($actor->kind === Actor::NOBODY || ($actor->hasOwner() && $actor->accountId === 0)) {
            return false;
        }

        $allowed = match ($actor->kind) {
            Actor::STORE => true,
            // What the key allows was asked before; a key without anything written in it allows nothing
            Actor::STORE_KEY, Actor::SERVER_KEY => $actor->limit !== null,
            Actor::PERSON, Actor::PERSONAL_KEY => $this->ask(fn (): bool => $this->staffRights->holds($permission, $actor->accountId), 'have "' . $permission . '"'),
            default => false,
        };

        return $this->events->afterDecision($actor, $permission, $allowed);
    }

    /**
     * @param callable(): bool $question
     */
    protected function ask(callable $question, string $what): bool
    {
        try {
            return $question();
        } catch (Throwable $e) {
            KLog::log('Permissions: the host could not say whether an account may ' . $what . ', which is taken as no. ' . $e->getMessage(), 'error');

            return false;
        }
    }
}
