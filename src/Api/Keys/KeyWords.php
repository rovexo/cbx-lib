<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Says what a key may do in words: "Manage: Orders, Payments. View: Catalogue." and, apart from it, the rights that
 * deserve a second look.
 */
class KeyWords
{
    public function __construct(protected Permissions $permissions)
    {
    }

    /**
     * @param list<string> $held The permissions written in the key
     */
    public function describe(bool $everything, array $held, bool $isPersonal): string
    {
        if ($everything) {
            if (!$isPersonal) {
                return KText::_('KEY_MAY_EVERYTHING', 'Everything');
            }

            return \in_array($this->permissions->of('code', Permissions::LEVEL_MANAGE), $held, true)
                ? KText::_('KEY_MAY_ALL_OF_OWNER', 'Everything this person may do')
                : KText::_('KEY_MAY_ALL_OF_OWNER_NO_CODE', 'Everything this person may do, without PHP code');
        }

        $byLevel = [Permissions::LEVEL_MANAGE => [], Permissions::LEVEL_VIEW => []];
        $other = [];
        $areas = $this->permissions->getAreas();

        foreach ($held as $permission) {
            if (\in_array($permission, $this->getSensitive(), true)) {
                continue;
            }

            $parsed = Permissions::parse($permission);

            if ($parsed !== null && isset($areas[$parsed[0]], $byLevel[$parsed[1]])) {
                $byLevel[$parsed[1]][] = $areas[$parsed[0]]->label;
            } else {
                $other[] = $permission;
            }
        }

        $parts = [];

        foreach ($byLevel as $level => $labels) {
            if ($labels !== []) {
                $parts[] = $this->permissions->getLevelLabel($level) . ': ' . \implode(', ', $labels);
            }
        }

        if ($other !== []) {
            $parts[] = \implode(', ', $other);
        }

        return \implode(' · ', $parts);
    }

    /**
     * The rights of a key that are marked in a list: deciding, pricing, personal data and PHP code.
     *
     * @param list<string> $held
     * @return list<string> Their labels
     */
    public function getMarks(array $held): array
    {
        $marks = [];

        foreach (\array_intersect($this->getSensitive(), $held) as $permission) {
            $right = $this->permissions->getSeparateRights()[$permission] ?? null;
            $marks[] = $right->label ?? KText::_('KEY_MARK_CODE', 'PHP code');
        }

        return $marks;
    }

    /**
     * @return list<string>
     */
    protected function getSensitive(): array
    {
        return [...\array_keys($this->permissions->getSeparateRights()), $this->permissions->of('code', Permissions::LEVEL_MANAGE)];
    }
}
