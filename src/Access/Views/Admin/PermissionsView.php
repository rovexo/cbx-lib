<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Views\Admin;

use ConfigboxInvitationHelper;
use ConfigboxLicense;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\ReadyRole;
use Rovexo\CbxCore\Access\ReadyRoles;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitation;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitations;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitationStore;
use Rovexo\CbxCore\Access\Staff\PermissionsScreen;
use Rovexo\CbxCore\Access\Staff\PersonKeys;
use Rovexo\CbxCore\Access\Staff\PersonRights;
use Rovexo\CbxCore\Access\Staff\Readiness\Need;
use Rovexo\CbxCore\Access\Staff\Readiness\NeedFixes;
use Rovexo\CbxCore\Access\Staff\Readiness\ReadyCheck;
use Rovexo\CbxCore\Access\Staff\Readiness\StuckRequests;
use Rovexo\CbxCore\Access\Staff\RequestHandlers;
use Rovexo\CbxCore\Access\Staff\RoleBook;
use Rovexo\CbxCore\Access\Staff\RoleForm;
use Rovexo\CbxCore\Access\Website\StaffPage;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\AccountKinds;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorNames;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\HelpRequest;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\PasswordChanges;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\ResetRights;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInHelp;
use Rovexo\CbxCore\Customer\AccountSecurity\HostFactors;
use Rovexo\CbxCore\Customer\AccountSecurity\SecuritySupport;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInPolicies;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerSwitches;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\SwitchTexts;

/**
 * The screens of "Permissions". Each is a part of its own: roles, role (roleright, managerswitches), newrole, people,
 * person, reset (with helprequest), invite, invitation, handles, handler; and tabs, password, changed (a role somebody changed in the host meanwhile).
 *
 * Event: onCbxPermissionsTabs(&$tabs)   screen or address => title; a store adds a screen of its own
 * JS: configbox/permissions.
 *
 * @phpstan-import-type Row from RoleForm as RoleRow
 * @phpstan-import-type Handler from RequestHandlers
 * @phpstan-import-type Line from PersonRights
 */
#[LegacyName('ConfigboxViewAdminpermissions')]
class PermissionsView extends KenedoView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminpermissions';

    public const SCREENS = ['roles', 'role', 'newrole', 'people', 'person', 'reset', 'invite', 'invitation', 'handles', 'handler'];

    /** What is chosen for the chat are fields of the settings, stored as such */
    public const HANDLER_FIELDS = [
        RequestHandlers::RECOMMENDATIONS => ['recommendation_supervised', 'recommendation_supervisor', 'recommendation_recipients'],
        RequestHandlers::VENDOR => ['recommendation_vendor_reviewer'],
    ];

    public $component = 'com_configbox';

    public $controllerName = 'adminpermissions';

    /** @var string One of SCREENS */
    public string $screen = 'roles';

    public bool $mayEditRoles = false;

    public bool $mayEditPeople = false;

    public bool $asksForPassword = false;

    public bool $hasOneRolePerPerson = false;

    /** @var list<StaffRole> - parts 'roles', 'role', 'person', 'invite', 'invitation' */
    public array $roles = [];

    /** @var list<array{label: string, text: string, isRight: bool, cells: list<array{level: string, text: string, isDenied: bool}>}> - part 'roles' */
    public array $grid = [];

    /** @var array<string, ReadyRole> The ready-made roles that are not there - parts 'roles', 'newrole' */
    public array $missingRoles = [];

    /** @var list<StaffRole> Roles one role can be made of, where people have one each - part 'newrole' */
    public array $combinable = [];

    public ?StaffRole $role = null;

    /** @var list<RoleRow> - part 'role' */
    public array $rows = [];

    /** @var RoleRow|null - part 'roleright' */
    public ?array $row = null;

    /** @var array<string, array{label: string, hint: string, isOn: bool}> - part 'managerswitches' */
    public array $managerSwitches = [];

    /** @var array{manage: list<string>, view: list<string>, rights: list<string>, none: list<string>} - part 'role' */
    public array $summary = ['manage' => [], 'view' => [], 'rights' => [], 'none' => []];

    public string $hostUrl = '';

    /** @var list<StaffPerson> - parts 'people', 'role' */
    public array $people = [];

    /** @var array<int, array{roles: list<string>, may: string, keys: int, lastVisit: string, isRegional: bool, missing: list<string>}> - part 'people' */
    public array $peopleFacts = [];

    /** @var array{search: string, role: string, may: string} - part 'people' */
    public array $peopleFilters = ['search' => '', 'role' => '', 'may' => ''];

    public ?StaffPerson $person = null;

    /** @var list<string> The ids of the person's roles, or those chosen from the start - parts 'person', 'invite' */
    public array $personRoleIds = [];

    /** @var array{lines: list<Line>, missing: list<string>} - part 'person' */
    public array $adds = ['lines' => [], 'missing' => []];

    /** @var list<Need> What the person needs to work - part 'needs' */
    public array $needs = [];

    /** @var array<string, int> Kind => requests that wait for this person, who cannot act, and for nobody else - part 'needs' */
    public array $waiting = [];

    /** @var list<Row> The person's keys - part 'person' */
    public array $keys = [];

    public bool $isRegional = false;

    /** @var bool Whether the sign-in of the person may be reset - parts 'person', 'reset' */
    public bool $mayReset = false;

    /** @var HelpRequest|null What the person asked for at sign-in, or a reset not used yet - part 'helprequest' */
    public ?HelpRequest $helpRequest = null;

    /** @var bool Whether their password was changed in the last 24 hours - part 'helprequest' */
    public bool $passwordChanged = false;

    /** @var list<string> What protects the sign-in: passkey, app, backup codes left - part 'person' */
    public array $signInWays = [];

    /** @var bool Whether the person of the request may invite somebody - parts 'invite', 'invitation' */
    public bool $mayInvite = false;

    /** @var list<StaffInvitation> Those not accepted yet - part 'people' */
    public array $invitations = [];

    public ?StaffInvitation $invitation = null;

    /** @var array<string, string> Tag => name - part 'invite' */
    public array $languages = [];

    /** @var int For how many days a link works - part 'invite' */
    public int $validDays = 0;

    /** @var string What the person sets up, by the setting for staff - part 'invite' */
    public string $securityText = '';

    /** @var string The label of the main button; '' for Save - part 'buttons' */
    public string $buttonLabel = '';

    /** @var list<Handler> - part 'handles' */
    public array $requests = [];

    /** @var array{isOn: bool, url: string}|null - part 'websitesignin'; null where the staff use the website's accounts */
    public ?array $websiteSignIn = null;

    /** @var list<Handler> - part 'handles' */
    public array $conversations = [];

    /** @var Handler|null - part 'handler' */
    public ?array $handler = null;

    /** @var bool|null Null where it is no choice - part 'handler' */
    public ?bool $managerFirst = null;

    /** @var list<KenedoProperty> - part 'handler' */
    public array $handlerFields = [];

    public ?object $settings = null;

    /** @var list<array{label: string, there: string, chosen: string}> - part 'changed' */
    public array $differences = [];

    /**
     * @return string
     */
    public function getPageTitle()
    {
        return KText::_('PERMISSIONS_TITLE', 'Permissions');
    }

    /**
     * @return array<mixed>
     */
    public function getStyleSheetUrls()
    {
        $urls = parent::getStyleSheetUrls();
        $urls[] = KenedoPlatform::p()->getUrlAssets() . '/css/keys.css';
        $urls[] = KenedoPlatform::p()->getUrlAssets() . '/css/permissions.css';

        foreach ($this->handlerFields as $field) {
            $urls = [...$urls, ...$field->getStyleSheetUrls()];
        }

        $urls[] = KenedoPlatform::p()->getUrlAssets() . '/css/properties/accountlist.css';

        return \array_values(\array_unique($urls));
    }

    /**
     * @return array<mixed>
     */
    public function getJsInitCallsOnce()
    {
        $calls = parent::getJsInitCallsOnce();
        $calls[] = 'configbox/permissions::initOnce';
        $calls[] = 'configbox/properties/accountList::initOnce';

        foreach ($this->handlerFields as $field) {
            $calls = [...$calls, ...$field->getJsInitCallsOnce()];
        }

        return \array_values(\array_unique($calls));
    }

    /**
     * @return array<mixed>
     */
    public function getJsInitCallsEach()
    {
        $calls = parent::getJsInitCallsEach();
        $calls[] = 'configbox/permissions::initEach';

        foreach ($this->handlerFields as $field) {
            $calls = [...$calls, ...$field->getJsInitCallsEach()];
        }

        return \array_values(\array_unique($calls));
    }

    /**
     * @return string The list of people with its picker, the one of the settings
     */
    public function getAccountListTemplate(): string
    {
        return \dirname(__DIR__, 4) . '/external/kenedo/properties/tmpl/accountlist.php';
    }

    public function prepareTemplateVars(): void
    {
        $access = Cbx::get(PermissionsScreen::class);
        $this->mayEditRoles = $access->mayEditRoles();
        $this->mayEditPeople = $access->mayEditPeople();
        $this->asksForPassword = Cbx::get(StaffRights::class)->asksForPassword();
        $this->hasOneRolePerPerson = Cbx::get(StaffRights::class)->hasOneRolePerPerson();
        $this->screen = $this->findScreen($access);

        match ($this->screen) {
            'role' => $this->prepareRole(),
            'newrole' => $this->prepareNewRole(),
            'people' => $this->preparePeople(),
            'person', 'reset' => $this->preparePerson(),
            'invite' => $this->prepareInvite(),
            'invitation' => $this->prepareInvitation(),
            'handles' => $this->prepareHandles(),
            'handler' => $this->prepareHandler(),
            default => $this->prepareRoles(),
        };
    }

    /**
     * What was chosen next to what the host has now, for a role changed in both places.
     *
     * @param list<string> $chosen
     */
    public function prepareChanged(StaffRole $role, array $chosen): void
    {
        $this->role = $role;
        $this->differences = Cbx::get(RoleForm::class)->compare($role, $chosen);
    }

    public function getUrl(string $screen = 'roles', string $more = ''): string
    {
        return (string) KLink::getRoute('index.php?option=com_configbox&controller=adminpermissions' . (($screen === 'roles') ? '' : '&screen=' . $screen) . $more, false);
    }

    /**
     * What a form with method="get" sends along to get to a screen: a browser leaves the query of a form's action
     * out. They come from the address itself, as every host names its page in its own way.
     *
     * @return array<string, string> Value by name; empty where the address is a path
     */
    public function getUrlFields(string $screen): array
    {
        \parse_str((string) \parse_url($this->getUrl($screen), PHP_URL_QUERY), $query);

        $fields = [];

        foreach ($query as $name => $value) {
            if (\is_string($name) && \is_string($value)) {
                $fields[$name] = $value;
            }
        }

        return $fields;
    }

    public function getRoleUrl(StaffRole $role): string
    {
        return $this->getUrl('role', '&role=' . \rawurlencode((string) $role->id));
    }

    public function getPersonUrl(StaffPerson $person): string
    {
        return $this->getUrl('person', '&person=' . $person->id);
    }

    /**
     * @return array<string, string> By screen
     */
    protected function getTabTitles(): array
    {
        $titles = ['handles' => KText::_('PERMISSIONS_TAB_HANDLES', 'Who handles what')];

        if (Cbx::get(PermissionsScreen::class)->maySeeRoles()) {
            $titles = ['roles' => KText::_('PERMISSIONS_TAB_ROLES', 'Roles'), 'people' => KText::_('PERMISSIONS_TAB_PEOPLE', 'People')] + $titles;
        }

        return $titles;
    }

    /**
     * @return array<string, array{title: string, isCurrent: bool}> Address => tab
     */
    public function getTabs(): array
    {
        $titles = $this->getTabTitles();
        Observers::triggerEvent('onCbxPermissionsTabs', [&$titles]);
        $tabs = [];

        foreach ($titles as $screen => $title) {
            $tabs[\in_array($screen, self::SCREENS, true) ? $this->getUrl($screen) : $screen] = ['title' => $title, 'isCurrent' => $screen === $this->screen];
        }

        return $tabs;
    }

    /**
     * @return array<string, string> What follows (`close`: the list, `stay`: the same page) => label
     */
    public function getSaveButtons(): array
    {
        if (\in_array($this->screen, ['role', 'person'], true)) {
            return ['close' => KText::_('PERMISSIONS_SAVE_CLOSE', 'Save and close'), 'stay' => KText::_('PERMISSIONS_SAVE', 'Save')];
        }

        return ['close' => ($this->buttonLabel !== '') ? $this->buttonLabel : KText::_('PERMISSIONS_SAVE', 'Save')];
    }

    public function getPurpose(StaffRole $role): string
    {
        return Cbx::get(RoleBook::class)->getPurpose($role);
    }

    /**
     * For a list to choose roles from.
     */
    public function explain(StaffRole $role): string
    {
        return Cbx::get(RoleBook::class)->explain($role);
    }

    /**
     * @return array<string, string> Permission => what somebody with it does, for the filter of people
     */
    public function getMayChoices(): array
    {
        $permissions = Cbx::get(Permissions::class);
        $choices = [];

        foreach ($permissions->getSeparateRights() as $right) {
            $choices[$right->permission] = $right->label;
        }

        foreach ($permissions->getAreas() as $area) {
            $choices[$permissions->of($area->name, Permissions::LEVEL_MANAGE)] = $permissions->getLabel($permissions->of($area->name, Permissions::LEVEL_MANAGE));
        }

        return $choices;
    }

    protected function findScreen(PermissionsScreen $access): string
    {
        $screen = (string) KRequest::getKeyword('screen', 'roles');
        $screen = \in_array($screen, self::SCREENS, true) ? $screen : 'roles';

        // Somebody who only decides something sees who else does, and not the roles and people of the store
        if (!$access->maySeeRoles() && !\in_array($screen, ['handles', 'handler'], true)) {
            return 'handles';
        }

        if ($screen === 'role') {
            $this->role = Cbx::get(RoleBook::class)->get((string) KRequest::getString('role', ''));

            return ($this->role === null || $this->role->isFull) ? 'roles' : 'role';
        }

        if ($screen === 'person' || $screen === 'reset') {
            $person = Cbx::get(StaffRights::class)->getPerson((int) KRequest::getInt('person', 0));
            $this->person = $person;

            if ($person === null) {
                return 'people';
            }

            return ($screen === 'reset' && Cbx::get(ResetRights::class)->mayResetStaff($person->id)) ? 'reset' : 'person';
        }

        if ($screen === 'invitation') {
            $this->invitation = Cbx::get(StaffInvitationStore::class)->get((int) KRequest::getInt('invitation', 0));

            return ($this->invitation === null || !$this->invitation->isUnfinished()) ? 'people' : 'invitation';
        }

        if ($screen === 'invite' && !$this->mayEditPeople) {
            return 'people';
        }

        if ($screen === 'handler') {
            $this->handler = Cbx::get(RequestHandlers::class)->get((string) KRequest::getKeyword('handler', ''));

            return ($this->handler === null || !$this->handler['mayChange']) ? 'handles' : 'handler';
        }

        return ($screen === 'newrole' && !$this->mayEditRoles) ? 'roles' : $screen;
    }

    protected function prepareRoles(): void
    {
        $book = Cbx::get(RoleBook::class);
        $permissions = Cbx::get(Permissions::class);
        $this->roles = $book->getShown();
        $this->missingRoles = Cbx::get(ReadyRoles::class)->getMissing();

        foreach ($permissions->getAreas() as $area) {
            $cells = [];

            foreach ($this->roles as $role) {
                $has = $book->getOfArea($role, $area->name);
                $cells[] = ['level' => $has['level'], 'text' => $permissions->getLevelLabel($has['level']), 'isDenied' => $has['state'] === StaffRights::DENIED];
            }

            $this->grid[] = ['label' => $area->label, 'text' => $area->covers, 'isRight' => false, 'cells' => $cells];
        }

        foreach ($permissions->getSeparateRights() as $right) {
            $cells = [];

            foreach ($this->roles as $role) {
                $has = $book->getOfRight($role, $right->permission);
                $cells[] = ['level' => $has['has'] ? 'right' : '', 'text' => KText::_('CBYES', 'Yes'), 'isDenied' => $has['state'] === StaffRights::DENIED];
            }

            $this->grid[] = ['label' => $right->label, 'text' => $right->allows, 'isRight' => true, 'cells' => $cells];
        }
    }

    protected function prepareRole(): void
    {
        if ($this->role === null) {
            return;
        }

        $book = Cbx::get(RoleBook::class);
        $this->rows = Cbx::get(RoleForm::class)->getRows($this->role);
        $this->summary = $book->summarize($this->role);
        $this->hostUrl = Cbx::get(StaffRights::class)->getRoleUrl($this->role->id);
        $roleId = (string) $this->role->id;
        $this->roles = \array_values(\array_filter($book->getGivable(), static fn (StaffRole $role): bool => (string) $role->id !== $roleId));
        $this->people = \array_values(\array_filter(
            Cbx::get(StaffRights::class)->listPeople(),
            static fn (StaffPerson $person): bool => \in_array($roleId, \array_map('strval', $person->roleIds), true)
        ));

        if ($this->role->onlyOwnPartners) {
            foreach (ManagerSwitches::SWITCHES as $switch) {
                $this->managerSwitches[$switch] = [
                    'label' => Cbx::get(SwitchTexts::class)->getLabel($switch),
                    'hint' => Cbx::get(SwitchTexts::class)->getHint($switch),
                    'isOn' => Cbx::get(ManagerSwitches::class)->isSwitchedOn($switch),
                ];
            }
        }
    }

    /**
     * The permissions another role has, for "Copy the rights of".
     */
    public function getCopyValue(StaffRole $role): string
    {
        return \implode(',', Cbx::get(RoleForm::class)->getPermissionsOf($role));
    }

    protected function preparePeople(): void
    {
        $rights = Cbx::get(PersonRights::class);
        $this->roles = Cbx::get(RoleBook::class)->getShown();
        $this->peopleFilters = [
            'search' => \trim((string) KRequest::getString('search', '')),
            'role' => (string) KRequest::getString('role', ''),
            'may' => (string) KRequest::getString('may', ''),
        ];
        $counts = Cbx::get(PersonKeys::class)->count();
        $check = Cbx::get(ReadyCheck::class);
        $this->invitations = \array_values(\array_filter(Cbx::get(StaffInvitationStore::class)->getUnfinished(), $this->isInvitationWanted(...)));

        foreach (Cbx::get(StaffRights::class)->listPeople() as $person) {
            if (!$this->isWanted($person, $rights)) {
                continue;
            }

            $this->people[] = $person;
            $this->peopleFacts[$person->id] = [
                'roles' => \array_map(static fn (StaffRole $role): string => $role->title, $rights->getRoles($person)),
                'may' => $rights->describe($person),
                'keys' => $counts[$person->id] ?? 0,
                'lastVisit' => ($person->lastVisit !== '') ? (string) Times::getFormatted($person->lastVisit) : '',
                'isRegional' => $rights->isRegional($person),
                // Blocked has its own mark
                'missing' => $person->isBlocked ? [] : \array_map(static fn (Need $need): string => $need->short, $check->getMissing($person)),
            ];
        }
    }

    protected function prepareInvite(): void
    {
        $this->mayInvite = Cbx::get(StaffInvitations::class)->mayInvite();
        $this->roles = Cbx::get(RoleBook::class)->getGivable();
        // From a role's page: Add people
        $this->personRoleIds = [(string) KRequest::getString('role', '')];
        $this->validDays = (int) ConfigboxInvitationHelper::getValidityDays();
        $policy = $this->isSignInOurs() ? Cbx::get(SignInPolicies::class)->get(AccountKinds::STAFF) : '';
        $this->securityText = match ($policy) {
            SignInPolicies::REQUIRED => KText::_('PERMISSIONS_INVITE_STEP_REQUIRED', 'They set a password, and a passkey or an authenticator app. Your store requires one of them for staff.'),
            '' => KText::_('PERMISSIONS_INVITE_STEP_PASSWORD', 'They set a password.'),
            default => KText::_('PERMISSIONS_INVITE_STEP_OFFERED', 'They set a password, and a passkey or an authenticator app if they want.'),
        };

        foreach (ConfigboxInvitationHelper::getLanguages() as $tag => $label) {
            $this->languages[(string) $tag] = (string) $label;
        }
    }

    protected function prepareInvitation(): void
    {
        $this->mayInvite = Cbx::get(StaffInvitations::class)->mayInvite();
        $this->roles = ($this->invitation !== null) ? Cbx::get(StaffInvitations::class)->getRoles($this->invitation->roleIds) : [];
    }

    public function getInvitationState(StaffInvitation $invitation): string
    {
        return $invitation->isOpen()
            ? \sprintf(KText::_('PERMISSIONS_INVITED_ON', 'Invited %s'), (string) Times::getFormatted($invitation->sentAt, 'date'))
            : KText::_('PERMISSIONS_INVITATION_RUN_OUT', 'Invitation has run out');
    }

    public function getInvitedRoles(StaffInvitation $invitation): string
    {
        return \implode(', ', \array_map(static fn (StaffRole $role): string => $role->title, Cbx::get(StaffInvitations::class)->getRoles($invitation->roleIds)));
    }

    /**
     * The filter "Who may" is about what people can do now: nobody invited can do anything yet.
     */
    protected function isInvitationWanted(StaffInvitation $invitation): bool
    {
        $search = $this->peopleFilters['search'];

        return $this->peopleFilters['may'] === ''
            && ($this->peopleFilters['role'] === '' || \in_array($this->peopleFilters['role'], $invitation->roleIds, true))
            && ($search === '' || \mb_stripos($invitation->getName() . ' ' . $invitation->email, $search) !== false);
    }

    protected function isWanted(StaffPerson $person, PersonRights $rights): bool
    {
        $search = $this->peopleFilters['search'];

        if ($search !== '' && \mb_stripos($person->name . ' ' . $person->username . ' ' . $person->email, $search) === false) {
            return false;
        }

        if ($this->peopleFilters['role'] !== '' && !\in_array($this->peopleFilters['role'], \array_map('strval', $person->roleIds), true)) {
            return false;
        }

        return $this->peopleFilters['may'] === '' || $rights->holds($person, $this->peopleFilters['may']);
    }

    protected function prepareNewRole(): void
    {
        $this->missingRoles = Cbx::get(ReadyRoles::class)->getMissing();
        $this->combinable = $this->hasOneRolePerPerson ? Cbx::get(RoleBook::class)->getCombinable() : [];
    }

    protected function preparePerson(): void
    {
        $person = $this->person;

        if ($person === null) {
            return;
        }

        $rights = Cbx::get(PersonRights::class);
        $this->roles = Cbx::get(RoleBook::class)->getGivable();
        $this->personRoleIds = \array_map('strval', $person->roleIds);
        $this->adds = $rights->addUp($person);
        $this->isRegional = $rights->isRegional($person);
        $this->hostUrl = Cbx::get(StaffRights::class)->getPersonUrl($person->id);
        $this->prepareSignIn($person);
        $this->needs = Cbx::get(ReadyCheck::class)->getNeeds($person);
        $this->waiting = $this->countMissing() ? Cbx::get(StuckRequests::class)->getStuck($person->id) : [];
        $this->keys = ConfigboxLicense::has(ConfigboxLicense::ADDON_AI) ? Cbx::get(PersonKeys::class)->getOf($person->id) : [];
    }

    protected function prepareSignIn(StaffPerson $person): void
    {
        if (!$this->isSignInOurs()) {
            return;
        }

        $names = Cbx::get(FactorNames::class);
        $this->helpRequest = Cbx::get(SignInHelp::class)->getOpenOf($person->id);
        $this->passwordChanged = $this->helpRequest !== null && Cbx::get(PasswordChanges::class)->isRecent($person->id);

        foreach (Cbx::get(HostFactors::class)->getOf($person->id) as $found) {
            $factor = new Row($found);
            $label = $names->getKindLabel($factor->string('kind'));
            $this->signInWays[] = ($factor->string('kind') === 'backup_codes')
                ? $label . ' (' . \sprintf(KText::_('ACCOUNT_SECURITY_BACKUP_LEFT', '%d of 10 codes left'), $factor->int('remaining')) . ')'
                : $label;
        }

        $this->signInWays = \array_values(\array_unique($this->signInWays));
        $this->mayReset = ($this->signInWays !== [] || $this->helpRequest !== null) && Cbx::get(ResetRights::class)->mayResetStaff($person->id);
    }

    /**
     * Whether staff set up their passkey or app in the store. Where the back office has users of its own (Magento), their
     * sign-in is the host's.
     */
    protected function isSignInOurs(): bool
    {
        return Cbx::get(SecuritySupport::class)->isAvailable() && Cbx::get(BackOfficeUsers::class)->backOfficeUsersAreStorefrontAccounts();
    }

    /**
     * @return array{title: string, text: string}
     */
    public function getHelpFacts(): array
    {
        $request = $this->helpRequest;

        if ($request === null || $this->person === null) {
            return ['title' => '', 'text' => ''];
        }

        if ($request->isReset()) {
            return [
                'title' => \sprintf(KText::_('SIGNIN_HELP_RESET_BY', 'Reset by %1$s, %2$s.'), $request->resetByName, (string) Times::getFormatted($request->resetAt)),
                'text' => KText::_('SIGNIN_HELP_WAITS', 'The sign-in was reset and is not set up again yet. If the link has run out, reset it again.'),
            ];
        }

        return [
            'title' => \sprintf(KText::_('SIGNIN_HELP_ASKED_ON', '%1$s asked for help: %2$s.'), $this->person->name, (string) Times::getFormatted($request->askedAt)),
            'text' => ($request->isStolen ? KText::_('SIGNIN_HELP_STOLEN', 'Device stolen.') : KText::_('SIGNIN_HELP_LOST', 'Device lost, broken or replaced.')) . ' ' . KText::_('SIGNIN_HELP_PASSWORD_RIGHT', 'The right password was entered first.'),
        ];
    }

    public function countMissing(): int
    {
        return \count(\array_filter($this->needs, static fn (Need $need): bool => $need->isMissing()));
    }

    /**
     * Whether everything is in place, and nothing is worth knowing.
     */
    public function isReady(): bool
    {
        return \array_filter($this->needs, static fn (Need $need): bool => $need->state !== Need::IN_PLACE) === [];
    }

    public function getNeedState(Need $need): string
    {
        return match ($need->state) {
            Need::MISSING => KText::_('READY_STATE_MISSING', 'Missing'),
            Need::NOTE => KText::_('READY_STATE_NOTE', 'Please note'),
            default => KText::_('READY_STATE_OK', 'In place'),
        };
    }

    public function mayFix(Need $need): bool
    {
        // Where the host wants a password for its roles, the role is saved on its own page
        return $need->fix !== '' && Cbx::get(NeedFixes::class)->mayFix($need->fix) && ($need->fix === NeedFixes::MENU || !$this->asksForPassword);
    }

    /**
     * What a click on the button of a need does to others: the right is given to a role, not to one person.
     */
    public function getFixNote(Need $need): string
    {
        $role = ($need->fix !== '' && $need->fix !== NeedFixes::MENU && $this->person !== null) ? Cbx::get(NeedFixes::class)->getRole($this->person, $need->fix) : null;

        return ($role !== null) ? \sprintf(KText::_('READY_GOES_TO_ROLE', 'The role %s gets it, with everybody who has this role.'), $role->title) : '';
    }

    /**
     * What keeps somebody named under Who handles what from acting; '' for nothing.
     *
     * @param array{id: int|string, name: string, isGone: bool, isBlocked: bool} $person
     */
    public function getObstacle(array $person): string
    {
        return Cbx::get(StuckRequests::class)->getObstacle($person);
    }

    public function maySeeKeys(): bool
    {
        return Cbx::get(AccessCheck::class)->may('connections:view');
    }

    public function mayEndKeys(): bool
    {
        return Cbx::get(AccessCheck::class)->may('connections:manage');
    }

    protected function prepareHandles(): void
    {
        $handlers = Cbx::get(RequestHandlers::class);
        $this->requests = $handlers->getRequests();
        $this->conversations = $handlers->getConversations();
        $page = Cbx::get(StaffPage::class);
        $this->websiteSignIn = ($page->isOffered() && Cbx::get(PermissionsScreen::class)->maySwitchWebsiteSignIn()) ? ['isOn' => $page->isOn(), 'url' => $page->getUrl()] : null;
    }

    protected function prepareHandler(): void
    {
        if ($this->handler === null) {
            return;
        }

        $handlers = Cbx::get(RequestHandlers::class);
        $key = $this->handler['key'];
        $this->managerFirst = $handlers->hasManagerChoice($key) ? $handlers->asksManagerFirst($key) : null;
        $names = self::HANDLER_FIELDS[$key] ?? [];

        if ($names === []) {
            return;
        }

        $model = KenedoModel::getModel('ConfigboxModelConfig');
        $record = $model->getRecord(1);
        $this->settings = \is_object($record) ? $record : null;
        $properties = $model->getProperties();

        foreach ($names as $name) {
            if (isset($properties[$name]) && $this->settings !== null) {
                $this->handlerFields[] = $properties[$name];
            }
        }
    }
}
