<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Approvals\Recipients\CustomersToStaff;

/**
 * What the update to the new permissions changed in this store, for the dashboard: until an administrator says they
 * have read it. The updates 3.8.950 and 3.8.951 leave it (the variables `permissions_notice` and `keys_notice`).
 *
 * @phpstan-type Point array{what: string, todo: string, controller: string, screen: string}
 */
class UpdateNotice
{
    public const PERMISSIONS = 'permissions_notice';

    public const KEYS = 'keys_notice';

    public function __construct(
        protected SystemVariables $variables,
        protected StaffRights $staffRights,
        protected PermissionsScreen $screen,
    ) {
    }

    /**
     * Whether the update gave the groups of the store their permissions and nobody has said yet that they have read it.
     */
    public function hasNewPermissions(): bool
    {
        return (string) $this->variables->get(self::PERMISSIONS) !== '';
    }

    /**
     * @return list<Point> Nothing for somebody who cannot act on it, or when it was read
     */
    public function getPoints(): array
    {
        $hasPermissions = $this->hasNewPermissions();
        $keys = $this->readKeys();

        $leftOut = $this->readLeftOut();

        if ((!$hasPermissions && $keys === null && $leftOut === []) || !$this->screen->maySeeRoles()) {
            return [];
        }

        $points = [];

        if ($hasPermissions) {
            $colleagues = \count(\array_filter($this->staffRights->listPeople(), static fn (StaffPerson $person): bool => !$person->isFull && !$person->isBlocked));

            if ($colleagues > 0) {
                $points[] = $this->point(
                    ($colleagues === 1)
                        ? KText::_('PERMISSIONS_NOTICE_ONE_COLLEAGUE', '1 colleague keeps their work, but not keys, webhooks, PHP calculations and erasing personal data')
                        : \sprintf(KText::_('PERMISSIONS_NOTICE_COLLEAGUES', '%s colleagues keep their work, but not keys, webhooks, PHP calculations and erasing personal data'), $colleagues),
                    KText::_('PERMISSIONS_NOTICE_CHECK_ROLES', 'Check their roles'),
                    'adminpermissions',
                    'people'
                );
            }

            $points[] = $this->point(
                KText::_('PERMISSIONS_NOTICE_DECIDERS', 'Who decides requests has moved out of the settings'),
                KText::_('PERMISSIONS_NOTICE_LOOK', 'Look at it'),
                'adminpermissions',
                'handles'
            );
        }

        if ($leftOut !== []) {
            $points[] = $this->point(
                \sprintf(KText::_('PERMISSIONS_NOTICE_LEFT_OUT', 'Requests are now handled by administration users, not customers. These people no longer handle any: %s'), \implode(', ', $leftOut)),
                KText::_('PERMISSIONS_NOTICE_LOOK', 'Look at it'),
                'adminpermissions',
                'handles'
            );
        }

        if ($keys !== null && $keys->int('keys') > 0) {
            $points[] = $this->point(
                ($keys->int('keys') === 1)
                    ? KText::_('PERMISSIONS_NOTICE_ONE_KEY', '1 API key stopped working. The program that uses it needs a new one')
                    : \sprintf(KText::_('PERMISSIONS_NOTICE_KEYS', '%s API keys stopped working. The programs that use them need new ones'), $keys->int('keys')),
                KText::_('PERMISSIONS_NOTICE_NEW_KEYS', 'Make new keys'),
                'adminapitokens',
                ''
            );
        }

        if ($keys !== null && $keys->int('assistants') > 0) {
            $points[] = $this->point(
                ($keys->int('assistants') === 1)
                    ? KText::_('PERMISSIONS_NOTICE_ONE_APP', '1 connected AI app was disconnected. Its owner connects it again')
                    : \sprintf(KText::_('PERMISSIONS_NOTICE_APPS', '%s connected AI apps were disconnected. Their owners connect them again'), $keys->int('assistants')),
                KText::_('PERMISSIONS_NOTICE_LOOK', 'Look at it'),
                'adminkeyapps',
                ''
            );
        }

        return $points;
    }

    public function markRead(): void
    {
        $this->variables->set(self::PERMISSIONS, '');
        $this->variables->set(self::KEYS, '');
        $this->variables->set(CustomersToStaff::NOTICE_VARIABLE, '');
    }

    /**
     * @return list<string> The customers named for requests before who are not any more
     */
    protected function readLeftOut(): array
    {
        $names = \json_decode((string) $this->variables->get(CustomersToStaff::NOTICE_VARIABLE), true);

        return \is_array($names) ? \array_values(\array_filter($names, '\is_string')) : [];
    }

    protected function readKeys(): ?Row
    {
        $value = (string) $this->variables->get(self::KEYS);

        $counts = ($value !== '') ? \json_decode($value, true) : null;

        return \is_array($counts) ? new Row($counts) : null;
    }

    /**
     * @return Point
     */
    protected function point(string $what, string $todo, string $controller, string $screen): array
    {
        return ['what' => $what, 'todo' => $todo, 'controller' => $controller, 'screen' => $screen];
    }
}
