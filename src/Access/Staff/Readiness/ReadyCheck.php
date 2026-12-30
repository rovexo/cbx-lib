<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Readiness;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\Staff\PersonRights;
use Rovexo\CbxCore\Access\Staff\RequestHandlers;
use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\VisibleIds;
use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * WHETHER SOMEBODY CAN DO WHAT THEIR ROLES LET THEM: the account, an e-mail address, the way in, and what single rights
 * need besides. It is worked out when it is shown, so it is never out of date. Nothing is changed here (NeedFixes).
 *
 * A store adds, changes and takes away needs with `onCbxStaffNeeds(StaffPerson $person, array &$needs)`: a list of Need.
 */
class ReadyCheck
{
    public const EVENT = 'onCbxStaffNeeds';

    protected const DECISIONS = [Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE, Permissions::QUOTES_PRICE];

    /** @var array<int, list<Need>> */
    protected array $needs = [];

    public function __construct(
        protected StaffRights $staffRights,
        protected Permissions $permissions,
        protected PersonRights $rights,
        protected RequestHandlers $handlers,
        protected ApprovalsPage $approvalsPage,
        protected ManagerIdentity $managers,
        protected VisibleIds $partners,
        protected Addons $addons,
    ) {
    }

    /**
     * @return list<Need>
     */
    public function getNeeds(StaffPerson $person): array
    {
        return $this->needs[$person->id] ??= $this->findOut($person);
    }

    /**
     * @return list<Need> What keeps the person from working
     */
    public function getMissing(StaffPerson $person): array
    {
        return \array_values(\array_filter($this->getNeeds($person), static fn (Need $need): bool => $need->isMissing()));
    }

    /**
     * @return list<Need> The same for an account that is named somewhere; nothing for one that is not there
     */
    public function getMissingOf(int $accountId): array
    {
        $person = $this->staffRights->getPerson($accountId);

        return ($person !== null) ? $this->getMissing($person) : [];
    }

    public function forget(): void
    {
        $this->needs = [];
    }

    /**
     * @return list<Need>
     */
    protected function findOut(StaffPerson $person): array
    {
        $needs = [$this->needAccount($person)];
        $decides = $this->decides($person);
        $opensCbx = $person->isFull || $this->staffRights->mayOpenCbx($person->id);

        if ($person->lastVisit === '' && !$person->isBlocked) {
            $needs[] = new Need(
                'visit',
                KText::_('READY_VISIT', 'First sign-in'),
                KText::_('READY_VISIT_NONE', 'No sign-in is known yet. Ask whether the person has their user name and password.'),
                Need::NOTE,
                KText::_('READY_VISIT_SHORT', 'Not signed in yet')
            );
        }

        if ($decides || $person->email === '') {
            $needs[] = $this->needEmail($person);
        }

        // Somebody with the back office decides there, and needs nothing on the website
        if ($this->worksInBackOffice($person)) {
            $needs[] = $this->needBackOffice($opensCbx);
        } elseif ($decides && !$opensCbx) {
            $needs = [...$needs, ...$this->needWebsite($person)];
        }

        if ($this->rights->isRegional($person)) {
            $needs[] = $this->needManagerRecord($person);
        }

        $needs = [...$needs, ...$this->needForRights($person)];
        $changed = $needs;
        Observers::triggerEvent(self::EVENT, [$person, &$changed]);

        return \array_values(\array_filter($changed, static fn (mixed $need): bool => $need instanceof Need));
    }

    protected function needAccount(StaffPerson $person): Need
    {
        $label = KText::_('PERMISSIONS_ACCOUNT', 'Account');

        if (!$person->isBlocked) {
            return new Need('account', $label, KText::_('READY_ACCOUNT_OK', 'It is there and not blocked.'));
        }

        return $this->atAccount($person, 'account', $label, KText::_('READY_ACCOUNT_BLOCKED', 'The account is blocked in the user administration of your website. CBX does not unblock anybody.'), KText::_('PERMISSIONS_BLOCKED', 'Blocked'));
    }

    protected function needEmail(StaffPerson $person): Need
    {
        $label = KText::_('READY_EMAIL', 'E-mail address');

        if ($person->email !== '') {
            return new Need('email', $label, KText::_('READY_EMAIL_OK', 'Needed to be told about requests.'));
        }

        return $this->atAccount($person, 'email', $label, KText::_('READY_EMAIL_NONE', 'The account has none, so nobody can tell this person about requests.'), KText::_('READY_EMAIL_SHORT', 'No e-mail address'));
    }

    protected function needBackOffice(bool $opensCbx): Need
    {
        $label = KText::_('READY_OFFICE', 'May sign in to the back office and open CBX');

        if ($opensCbx) {
            return new Need('back_office', $label, KText::_('READY_OFFICE_OK', 'A role of this person has this right.'));
        }

        return new Need(
            'back_office',
            $label,
            KText::_('READY_OFFICE_NONE', 'The roles give work in CBX, but not the right to open it.'),
            Need::MISSING,
            KText::_('READY_OFFICE_SHORT', 'Cannot open CBX'),
            NeedFixes::BACK_OFFICE,
            '',
            KText::_('READY_GIVE_RIGHT', 'Give this right')
        );
    }

    /**
     * @return list<Need>
     */
    protected function needWebsite(StaffPerson $person): array
    {
        $label = KText::_('READY_WEBSITE', 'May sign in on the website');
        $pageLabel = KText::_('READY_PAGE', 'Approvals page');

        return [
            $this->signsInOnWebsite($person)
                ? new Need('website', $label, KText::_('READY_OFFICE_OK', 'A role of this person has this right.'))
                : new Need(
                    'website',
                    $label,
                    KText::_('READY_WEBSITE_NONE', 'Requests are decided on the website, and no role lets this person sign in there.'),
                    Need::MISSING,
                    KText::_('READY_WEBSITE_SHORT', 'Cannot sign in on the website'),
                    ($this->rights->getRoles($person) !== []) ? NeedFixes::WEBSITE : '',
                    '',
                    KText::_('READY_GIVE_RIGHT', 'Give this right')
                ),
            $this->approvalsPage->isInMenu()
                ? new Need('approvals_page', $pageLabel, KText::_('READY_PAGE_OK', 'The menu of your website leads there.'))
                : new Need(
                    'approvals_page',
                    $pageLabel,
                    KText::_('READY_PAGE_NONE', 'Your website has no menu item for it, so this person could not find it.'),
                    Need::MISSING,
                    KText::_('READY_PAGE_SHORT', 'Approvals page not in the menu'),
                    NeedFixes::MENU,
                    '',
                    KText::_('READY_PAGE_ADD', 'Add menu item')
                ),
        ];
    }

    protected function needManagerRecord(StaffPerson $person): Need
    {
        $label = KText::_('READY_MANAGER', 'Record of the regional sales manager');
        $managerId = $this->managers->getManagerIdOfUser($person->id);
        $count = ($managerId !== 0) ? \count($this->partners->getPartnerIdsOf($managerId)) : 0;

        if ($count > 0) {
            return new Need('manager_record', $label, ($count === 1)
                ? KText::_('READY_MANAGER_ONE', 'Linked, with 1 sales partner.')
                : \sprintf(KText::_('READY_MANAGER_OK', 'Linked, with %s sales partners.'), $count));
        }

        return new Need(
            'manager_record',
            $label,
            ($managerId === 0)
                ? KText::_('READY_MANAGER_NONE', 'No record is linked to this account, so the person sees no sales partners. Choose the account in the record.')
                : KText::_('READY_MANAGER_EMPTY', 'The record has no sales partners yet, so the person sees none.'),
            Need::MISSING,
            ($managerId === 0) ? KText::_('READY_MANAGER_SHORT', 'No manager record') : KText::_('READY_MANAGER_EMPTY_SHORT', 'No sales partners'),
            '',
            'index.php?option=com_configbox&controller=regionalsalesmanagers',
            KText::_('READY_MANAGER_OPEN', 'Open the records')
        );
    }

    /**
     * What single rights need besides.
     *
     * @return list<Need>
     */
    protected function needForRights(StaffPerson $person): array
    {
        if ($person->isFull) {
            return [];
        }

        $needs = [];

        if ($this->rights->holds($person, 'code:manage') && !$this->rights->holds($person, 'catalog:manage')) {
            $needs[] = new Need(
                'code_catalog',
                KText::_('READY_CODE', 'Catalogue, for PHP code'),
                KText::_('READY_CODE_NONE', 'PHP code is written in calculations, and they belong to the catalogue. It has to be on Manage.'),
                Need::MISSING,
                KText::_('READY_CODE_SHORT', 'PHP code without Catalogue'),
                NeedFixes::CATALOG,
                '',
                KText::_('READY_CODE_SET', 'Set Catalogue to Manage')
            );
        }

        if (!$this->addons->has(Addons::AI)) {
            foreach (['conversations', 'connections'] as $area) {
                if ($this->rights->holds($person, $this->permissions->of($area, Permissions::LEVEL_VIEW))) {
                    $needs[] = new Need(
                        'feature_' . $area,
                        $this->permissions->getAreas()[$area]->label,
                        KText::_('READY_FEATURE_OFF', 'This right has no effect yet: your licence does not include it.'),
                        Need::NOTE,
                        KText::_('READY_FEATURE_SHORT', 'A right without effect')
                    );
                }
            }
        }

        return $needs;
    }

    protected function decides(StaffPerson $person): bool
    {
        foreach (self::DECISIONS as $right) {
            if ($this->rights->holds($person, $right)) {
                return true;
            }
        }

        return $this->handlers->getNamedFor($person->id) !== [];
    }

    /**
     * Whether a role gives an area: areas are worked on in the back office only.
     */
    protected function worksInBackOffice(StaffPerson $person): bool
    {
        if ($person->isFull) {
            return true;
        }

        foreach ($this->rights->addUp($person)['lines'] as $line) {
            if ($line['level'] === Permissions::LEVEL_MANAGE || $line['level'] === Permissions::LEVEL_VIEW) {
                return true;
            }
        }

        return false;
    }

    /**
     * Any role counts, also one that has nothing to do with CBX.
     */
    protected function signsInOnWebsite(StaffPerson $person): bool
    {
        $ids = \array_map('strval', $person->roleIds);

        foreach ($this->staffRights->listRoles() as $role) {
            if ($role->signsInOnWebsite && \in_array((string) $role->id, $ids, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What is put in place in the account itself, in the host.
     */
    protected function atAccount(StaffPerson $person, string $key, string $label, string $text, string $short): Need
    {
        $url = $this->staffRights->getPersonUrl($person->id);

        return new Need($key, $label, $text, Need::MISSING, $short, '', $url, ($url !== '') ? KText::_('PERMISSIONS_OPEN_ACCOUNT', 'Open the account') : '');
    }
}
