<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * One role to be changed: a row per area and per separate right, with what can be chosen there, and the way back
 * from what was chosen to a list of permissions. A store's own areas have a row like the others.
 *
 * @phpstan-type Row array{name: string, permission: string, label: string, text: string, hint: string, value: string, isRight: bool, note: string,
 *                         choices: array<string, array{label: string, isOpen: bool}>}
 */
class RoleForm
{
    public function __construct(protected Permissions $permissions, protected RoleBook $book)
    {
    }

    /**
     * @param StaffRole|null $role Null for a new one
     * @return list<Row>
     */
    public function getRows(?StaffRole $role): array
    {
        $rows = [];

        foreach ($this->permissions->getAreas() as $area) {
            $has = ($role !== null) ? $this->book->getOfArea($role, $area->name) : ['level' => '', 'state' => '', 'from' => ''];
            $choices = ['' => ['label' => KText::_('PERMISSION_LEVEL_NONE', 'None'), 'isOpen' => $has['state'] !== StaffRights::INHERITED]];

            foreach ($area->levels as $level) {
                if ($role === null || $this->book->isPossible($role, $this->permissions->of($area->name, $level))) {
                    $choices[$level] = [
                        'label' => $this->permissions->getLevelLabel($level),
                        'isOpen' => $has['state'] !== StaffRights::DENIED && !($has['state'] === StaffRights::INHERITED && $has['level'] === Permissions::LEVEL_MANAGE && $level === Permissions::LEVEL_VIEW),
                    ];
                }
            }

            // An area regional sales managers never have
            if (\count($choices) === 1) {
                continue;
            }

            $rows[] = [
                'name' => $area->name,
                'permission' => $area->name,
                'label' => $area->label,
                'text' => $area->covers,
                'hint' => $area->hint,
                'value' => $has['level'],
                'isRight' => false,
                'note' => $this->getNote($has['state'], $has['from']),
                'choices' => $choices,
            ];
        }

        foreach ($this->permissions->getSeparateRights() as $right) {
            if ($role !== null && !$this->book->isPossible($role, $right->permission)) {
                continue;
            }

            $has = ($role !== null) ? $this->book->getOfRight($role, $right->permission) : ['has' => false, 'state' => '', 'from' => ''];

            $rows[] = [
                'name' => \str_replace(Permissions::SEPARATOR, '_', $right->permission),
                'permission' => $right->permission,
                'label' => $right->label,
                'text' => $right->allows,
                'hint' => $right->hint,
                'value' => $has['has'] ? $right->permission : '',
                'isRight' => true,
                'note' => $this->getNote($has['state'], $has['from']),
                'choices' => [$right->permission => ['label' => $right->label, 'isOpen' => !\in_array($has['state'], [StaffRights::DENIED, StaffRights::INHERITED], true)]],
            ];
        }

        return $rows;
    }

    /**
     * @param array<array-key, mixed> $chosen Area => level, as the form sends it
     * @param array<array-key, mixed> $rights The separate rights that are ticked
     * @return list<string> The permissions; what is none is left out
     */
    public function readChosen(array $chosen, array $rights): array
    {
        $permissions = [];

        foreach ($chosen as $area => $level) {
            if (\is_string($area) && \is_string($level) && $level !== '') {
                $permissions[] = $this->permissions->of($area, $level);
            }
        }

        foreach ($rights as $right) {
            if (\is_string($right)) {
                $permissions[] = $right;
            }
        }

        return \array_values(\array_filter(\array_unique($permissions), $this->permissions->exists(...)));
    }

    /**
     * What a role gives now, as permissions, to compare or copy it.
     *
     * @return list<string>
     */
    public function getPermissionsOf(StaffRole $role): array
    {
        $permissions = [];

        foreach ($this->permissions->getAreas() as $area) {
            $level = $this->book->getOfArea($role, $area->name)['level'];

            if ($level !== '') {
                $permissions[] = $this->permissions->of($area->name, $level);
            }
        }

        foreach (\array_keys($this->permissions->getSeparateRights()) as $right) {
            if ($this->book->getOfRight($role, $right)['has']) {
                $permissions[] = $right;
            }
        }

        return $permissions;
    }

    /**
     * Where the role as the host has it now differs from what was chosen on the screen.
     *
     * @param list<string> $chosen
     * @return list<array{label: string, there: string, chosen: string}>
     */
    public function compare(StaffRole $role, array $chosen): array
    {
        $now = $this->getPermissionsOf($role);
        $differences = [];

        foreach ($this->getRows($role) as $row) {
            $there = $this->describe($row, $now);
            $here = $this->describe($row, $chosen);

            if ($there !== $here) {
                $differences[] = ['label' => $row['label'], 'there' => $there, 'chosen' => $here];
            }
        }

        return $differences;
    }

    /**
     * @param Row $row
     * @param list<string> $permissions
     */
    protected function describe(array $row, array $permissions): string
    {
        if ($row['isRight']) {
            return \in_array($row['permission'], $permissions, true) ? KText::_('CBYES', 'Yes') : KText::_('CBNO', 'No');
        }

        foreach ([Permissions::LEVEL_MANAGE, Permissions::LEVEL_VIEW] as $level) {
            if (\in_array($this->permissions->of($row['name'], $level), $permissions, true)) {
                return $this->permissions->getLevelLabel($level);
            }
        }

        return KText::_('PERMISSION_LEVEL_NONE', 'None');
    }

    protected function getNote(string $state, string $from): string
    {
        return match ($state) {
            StaffRights::DENIED => \sprintf(KText::_('PERMISSIONS_NOTE_DENIED', 'Closed outside CBX (%s). People with this role do not get it, even through another role.'), $from),
            StaffRights::INHERITED => \sprintf(KText::_('PERMISSIONS_NOTE_INHERITED', 'Comes from %s, the role above. You can give more here, but not less.'), $from),
            default => '',
        };
    }
}
