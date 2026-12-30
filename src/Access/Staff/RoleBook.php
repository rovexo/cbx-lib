<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use KText;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\ReadyRole;
use Rovexo\CbxCore\Access\ReadyRoles;
use Rovexo\CbxCore\Access\RegionalLimit;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;

/**
 * The host's roles as the Permissions screen shows them: which ones, in which order, and what each gives.
 */
class RoleBook
{
    /** @var list<StaffRole>|null */
    protected ?array $roles = null;

    public function __construct(
        protected StaffRights $staffRights,
        protected ReadyRoles $readyRoles,
        protected Permissions $permissions,
        protected RegionalLimit $regionalLimit,
    ) {
    }

    /**
     * The roles that concern CBX, and those made from a ready-made one even when nothing is left in them: full
     * administrators first, then the ready-made ones in their order, then the store's own.
     *
     * @return list<StaffRole>
     */
    public function getShown(): array
    {
        if ($this->roles !== null) {
            return $this->roles;
        }

        $order = \array_flip(\array_map('strval', $this->getReadyIds()));
        $roles = \array_filter($this->staffRights->listRoles(), static fn (StaffRole $role): bool => $role->concernsCbx() || isset($order[(string) $role->id]));

        \usort($roles, static fn (StaffRole $a, StaffRole $b): int => [!$a->isFull, $order[(string) $a->id] ?? 1000, $a->title]
            <=> [!$b->isFull, $order[(string) $b->id] ?? 1000, $b->title]);

        return $this->roles = $roles;
    }

    public function get(int|string $roleId): ?StaffRole
    {
        foreach ($this->getShown() as $role) {
            if ((string) $role->id === (string) $roleId) {
                return $role;
            }
        }

        return null;
    }

    /**
     * The roles a person can be given or taken: not those of full administrators, which only the host gives.
     *
     * @return list<StaffRole>
     */
    public function getGivable(): array
    {
        return \array_values(\array_filter($this->getShown(), static fn (StaffRole $role): bool => !$role->isFull));
    }

    /**
     * The roles that can go into one: not the one for regional sales managers, which would narrow the others.
     *
     * @return list<StaffRole>
     */
    public function getCombinable(): array
    {
        return \array_values(\array_filter($this->getGivable(), static fn (StaffRole $role): bool => $role->opensCbx && !$role->onlyOwnPartners));
    }

    /**
     * What a role gives of an area: the level, where it comes from and whether the host closes it.
     *
     * @return array{level: string, state: string, from: string} level '' for nothing
     */
    public function getOfArea(StaffRole $role, string $area): array
    {
        if ($role->isFull) {
            return ['level' => Permissions::LEVEL_MANAGE, 'state' => StaffRights::GIVEN, 'from' => $role->title];
        }

        $denied = $role->rights[$this->permissions->of($area, Permissions::LEVEL_VIEW)] ?? null;

        if ($denied !== null && $denied['state'] === StaffRights::DENIED) {
            return ['level' => '', 'state' => StaffRights::DENIED, 'from' => $denied['from']];
        }

        $closed = '';

        foreach ([Permissions::LEVEL_MANAGE, Permissions::LEVEL_VIEW] as $level) {
            $right = $role->rights[$this->permissions->of($area, $level)] ?? null;

            if ($right !== null && $right['state'] === StaffRights::DENIED) {
                $closed = $right['from'];
                continue;
            }

            if ($right !== null && $this->isPossible($role, $this->permissions->of($area, $level))) {
                return ['level' => $level, 'state' => $right['state'], 'from' => $right['from']];
            }
        }

        return ['level' => '', 'state' => ($closed !== '') ? StaffRights::DENIED : '', 'from' => $closed];
    }

    /**
     * Whether a role gives a separate right, and where it comes from.
     *
     * @return array{has: bool, state: string, from: string}
     */
    public function getOfRight(StaffRole $role, string $permission): array
    {
        if ($role->isFull) {
            return ['has' => true, 'state' => StaffRights::GIVEN, 'from' => $role->title];
        }

        $right = $role->rights[$permission] ?? null;

        if ($right === null || !$this->isPossible($role, $permission)) {
            return ['has' => false, 'state' => '', 'from' => ''];
        }

        return ['has' => $right['state'] !== StaffRights::DENIED, 'state' => $right['state'], 'from' => $right['from']];
    }

    /**
     * Whether a role can give a permission at all: one for regional sales managers gives only what they may ever have.
     */
    public function isPossible(StaffRole $role, string $permission): bool
    {
        return !$role->onlyOwnPartners || $role->isFull || $this->regionalLimit->allows($permission);
    }

    /**
     * What the role is for, in one sentence: only a ready-made one says it.
     */
    public function getPurpose(StaffRole $role): string
    {
        return $this->getReadyRole($role)->purpose ?? '';
    }

    /**
     * What somebody gets with the role, for choosing it: what it is for, and where nobody wrote that, what it gives.
     */
    public function explain(StaffRole $role): string
    {
        $purpose = $this->getPurpose($role);

        if ($purpose !== '') {
            return $purpose;
        }

        $summary = $this->summarize($role);
        $sentences = [];

        if ($summary['manage'] !== []) {
            $sentences[] = \sprintf(KText::_('PERMISSIONS_SHORT_MANAGE', 'Opens and changes: %s.'), \implode(', ', $summary['manage']));
        }

        if ($summary['view'] !== []) {
            $sentences[] = \sprintf(KText::_('PERMISSIONS_SHORT_VIEW', 'Only reads: %s.'), \implode(', ', $summary['view']));
        }

        if ($summary['rights'] !== []) {
            $sentences[] = \sprintf(KText::_('PERMISSIONS_SHORT_RIGHTS', 'Separate rights: %s.'), \implode(', ', $summary['rights']));
        }

        return ($sentences !== []) ? \implode(' ', $sentences) : KText::_('PERMISSIONS_MAY_NOTHING', 'Nothing in CBX');
    }

    public function getReadyRole(StaffRole $role): ?ReadyRole
    {
        foreach ($this->getReadyIds() as $key => $roleId) {
            if ((string) $roleId === (string) $role->id) {
                return $this->readyRoles->getAll()[$key] ?? null;
            }
        }

        return null;
    }

    /**
     * The role in words: "Manage: Quotes. View: Catalogue, Customers. Price quotes."
     *
     * @return array{manage: list<string>, view: list<string>, rights: list<string>, none: list<string>} Labels
     */
    public function summarize(StaffRole ...$roles): array
    {
        $summary = ['manage' => [], 'view' => [], 'rights' => [], 'none' => []];

        foreach ($this->permissions->getAreas() as $area) {
            $levels = \array_map(fn (StaffRole $role): string => $this->getOfArea($role, $area->name)['level'], $roles);
            $list = \in_array(Permissions::LEVEL_MANAGE, $levels, true) ? 'manage' : (\in_array(Permissions::LEVEL_VIEW, $levels, true) ? 'view' : 'none');
            $summary[$list][] = $area->label;
        }

        foreach ($this->permissions->getSeparateRights() as $right) {
            foreach ($roles as $role) {
                if ($this->getOfRight($role, $right->permission)['has']) {
                    $summary['rights'][] = $right->label;
                    break;
                }
            }
        }

        return $summary;
    }

    public function forget(): void
    {
        $this->roles = null;
    }

    /**
     * @return array<string, int|string> Key of the ready-made role => the host's role
     */
    protected function getReadyIds(): array
    {
        $ids = [];

        foreach (\array_keys($this->readyRoles->getAll()) as $key) {
            $roleId = $this->readyRoles->getRoleId($key);

            if ($roleId !== 0) {
                $ids[$key] = $roleId;
            }
        }

        return $ids;
    }
}
