<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * What the roles of a person add up to, and which role each right comes from.
 *
 * @phpstan-type Line array{label: string, level: string, text: string, from: string}
 */
class PersonRights
{
    public function __construct(
        protected Permissions $permissions,
        protected RoleBook $book,
        protected RequestHandlers $handlers,
    ) {
    }

    /**
     * @return list<StaffRole> The person's roles that concern CBX
     */
    public function getRoles(StaffPerson $person): array
    {
        $ids = \array_map('strval', $person->roleIds);

        return \array_values(\array_filter($this->book->getShown(), static fn (StaffRole $role): bool => \in_array((string) $role->id, $ids, true)));
    }

    /**
     * @return array{lines: list<Line>, missing: list<string>} The rights the person has, and the areas they do not see
     */
    public function addUp(StaffPerson $person): array
    {
        $roles = $this->getEffective($person);
        $lines = [];
        $missing = [];

        foreach ($this->permissions->getAreas() as $area) {
            $byLevel = [Permissions::LEVEL_MANAGE => [], Permissions::LEVEL_VIEW => []];
            $closedBy = '';

            foreach ($roles as $role) {
                $has = $this->book->getOfArea($role, $area->name);
                $closedBy = ($has['state'] === StaffRights::DENIED && $has['level'] === '') ? $has['from'] : $closedBy;

                if ($has['level'] !== '') {
                    $byLevel[$has['level']][] = $role->title;
                }
            }

            $level = ($byLevel[Permissions::LEVEL_MANAGE] !== []) ? Permissions::LEVEL_MANAGE : (($byLevel[Permissions::LEVEL_VIEW] !== []) ? Permissions::LEVEL_VIEW : '');

            // Where the host denies a role something, no other role gives it back
            if ($level === '' || $closedBy !== '') {
                $missing[] = $area->label;
                continue;
            }

            $from = \implode(', ', $byLevel[$level]);

            if ($level === Permissions::LEVEL_MANAGE && $byLevel[Permissions::LEVEL_VIEW] !== []) {
                $from .= ' ' . \sprintf(KText::_('PERMISSIONS_FROM_ONLY_VIEWS', '(%s only views)'), \implode(', ', $byLevel[Permissions::LEVEL_VIEW]));
            }

            $lines[] = ['label' => $area->label, 'level' => $level, 'text' => $this->permissions->getLevelLabel($level), 'from' => $from];
        }

        return ['lines' => [...$lines, ...$this->addUpRights($person, $roles)], 'missing' => $missing];
    }

    /**
     * In one sentence, for the list of people.
     */
    public function describe(StaffPerson $person): string
    {
        if ($person->isBlocked) {
            return KText::_('PERMISSIONS_MAY_NOTHING_BLOCKED', 'Nothing while blocked');
        }

        if ($person->isFull) {
            return KText::_('KEY_MAY_EVERYTHING', 'Everything');
        }

        $byLevel = [];

        foreach ($this->addUp($person)['lines'] as $line) {
            $byLevel[$line['level']][] = $line['label'];
        }

        $parts = [];

        foreach ([Permissions::LEVEL_MANAGE, Permissions::LEVEL_VIEW] as $level) {
            if (isset($byLevel[$level])) {
                $parts[] = $this->permissions->getLevelLabel($level) . ': ' . \implode(', ', $byLevel[$level]);
            }
        }

        if (isset($byLevel['right'])) {
            $parts[] = \implode(', ', $byLevel['right']);
        }

        return ($parts !== []) ? \implode('. ', $parts) . '.' : KText::_('PERMISSIONS_MAY_NOTHING', 'Nothing in CBX');
    }

    public function holds(StaffPerson $person, string $permission): bool
    {
        if ($person->isBlocked) {
            return false;
        }

        $parsed = Permissions::parse($permission);

        if ($person->isFull || $parsed === null) {
            return $person->isFull;
        }

        $isArea = isset($this->permissions->getAreas()[$parsed[0]]) && !isset($this->permissions->getSeparateRights()[$permission]);
        $holds = false;

        foreach ($this->getEffective($person) as $role) {
            $area = $isArea ? $this->book->getOfArea($role, $parsed[0]) : ['level' => '', 'state' => ''];
            $right = $isArea ? ['has' => false, 'state' => ''] : $this->book->getOfRight($role, $permission);

            // Where the host denies a role something, no other role gives it back
            if ($right['state'] === StaffRights::DENIED || ($area['state'] === StaffRights::DENIED && $area['level'] === '')) {
                return false;
            }

            $holds = $holds || $right['has'] || $area['level'] === $parsed[1]
                || ($area['level'] === Permissions::LEVEL_MANAGE && $parsed[1] === Permissions::LEVEL_VIEW);
        }

        return $holds;
    }

    public function isRegional(StaffPerson $person): bool
    {
        foreach ($this->getRoles($person) as $role) {
            if ($role->onlyOwnPartners) {
                return !$person->isFull;
            }
        }

        return false;
    }

    /**
     * The roles that count: somebody limited to their own sales partners has what the limit leaves of every role.
     *
     * @return list<StaffRole>
     */
    protected function getEffective(StaffPerson $person): array
    {
        $roles = $this->getRoles($person);

        if (!$this->isRegional($person)) {
            return $roles;
        }

        return \array_map(static fn (StaffRole $role): StaffRole => new StaffRole(
            $role->id,
            $role->title,
            $role->depth,
            $role->rights,
            false,
            $role->opensCbx,
            $role->signsInOnWebsite,
            true,
            $role->people,
            $role->fingerprint
        ), $roles);
    }

    /**
     * @param list<StaffRole> $roles
     * @return list<Line>
     */
    protected function addUpRights(StaffPerson $person, array $roles): array
    {
        $lines = [];
        $named = $this->handlers->getNamedFor($person->id);

        foreach ($this->permissions->getSeparateRights() as $right) {
            $from = [];
            $isClosed = false;

            foreach ($roles as $role) {
                $has = $this->book->getOfRight($role, $right->permission);
                $isClosed = $isClosed || $has['state'] === StaffRights::DENIED;

                if ($has['has']) {
                    $from[] = $role->title;
                }
            }

            if ($from !== [] && !$isClosed) {
                $lines[] = ['label' => $right->label, 'level' => 'right', 'text' => KText::_('CBYES', 'Yes'), 'from' => \implode(', ', $from)];
            } elseif (isset($named[$right->permission])) {
                $lines[] = [
                    'label' => $right->label,
                    'level' => 'named',
                    'text' => \sprintf(KText::_('PERMISSIONS_ONLY_KINDS', 'Only: %s'), \implode(', ', $named[$right->permission])),
                    'from' => KText::_('PERMISSIONS_FROM_NAMED', 'Named under Who handles what'),
                ];
            }
        }

        return $lines;
    }
}
