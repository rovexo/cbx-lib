<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Controllers\Admin;

use Closure;
use ConfigboxApiResponse;
use KRequest;
use Rovexo\CbxCore\Access\Staff\Invitations\InvitationForm;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitations;
use Rovexo\CbxCore\Access\Staff\PermissionsScreen;
use Rovexo\CbxCore\Access\Staff\Readiness\NeedFixes;
use Rovexo\CbxCore\Access\Staff\RequestHandlers;
use Rovexo\CbxCore\Access\Staff\RoleBook;
use Rovexo\CbxCore\Access\Staff\RoleChanges;
use Rovexo\CbxCore\Access\Staff\RoleForm;
use Rovexo\CbxCore\Access\Staff\UpdateNotice;
use Rovexo\CbxCore\Access\Views\Admin\PermissionsView;
use Rovexo\CbxCore\Access\Website\StaffPage;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\ResetRights;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInResets;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerSwitches;
use Rovexo\CbxCore\Store\SetupAssistant\StepFieldStore;

/**
 * Permissions: the roles, the people who have them, and who handles what waits for the store.
 *
 * The screen is chosen with `screen` (PermissionsView::SCREENS). Whoever may open CBX gets here (ScreenPermissions);
 * who may see and change what is asked here, of PermissionsScreen, for every task.
 */
#[LegacyName('ConfigboxControllerAdminpermissions')]
class PermissionsController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminpermissions';

    /**
     * @return array<string, string>
     */
    protected function getTaskGuards(): array
    {
        return \array_fill_keys(['storeRole', 'addRole', 'storePerson', 'invite', 'resendInvitation', 'withdrawInvitation', 'storeHandler', 'storeWebsiteSignIn', 'resetSignIn', 'fixNeed', 'markNoticeRead'], KenedoController::GUARD_FORM);
    }

    protected function getDefaultModel()
    {
        return null;
    }

    /**
     * @return PermissionsView
     */
    protected function getDefaultView()
    {
        /** @var PermissionsView $view */
        $view = KenedoView::getView('ConfigboxViewAdminpermissions');

        return $view;
    }

    protected function getDefaultViewList()
    {
        return $this->getDefaultView();
    }

    protected function getDefaultViewForm()
    {
        return $this->getDefaultView();
    }

    /**
     * @param string $task
     * @return bool
     */
    public function isAuthorized($task = '')
    {
        return parent::isAuthorized($task) && Cbx::get(PermissionsScreen::class)->mayOpen();
    }

    /** Gives a role the rights and the name of the form */
    public function storeRole(): void
    {
        $this->assert(Cbx::get(PermissionsScreen::class)->mayEditRoles());

        $this->answer(function (): array {
            $book = Cbx::get(RoleBook::class);
            $role = $book->get((string) KRequest::getString('role', ''));

            if ($role === null || $role->isFull) {
                throw new ValidationException(KText::_('PERMISSIONS_ROLE_GONE', 'This role is not there any more.'));
            }

            $this->assertPassword();
            $permissions = Cbx::get(RoleForm::class)->readChosen((array) KRequest::getArray('area', []), (array) KRequest::getArray('rights', []));
            $title = \trim((string) KRequest::getString('title', $role->title));

            if (!Cbx::get(RoleChanges::class)->store($role, $title, $permissions, (string) KRequest::getString('fingerprint', ''))) {
                $view = $this->getDefaultView();
                $view->prepareChanged($role, $permissions);

                return ['changedMeanwhile' => $view->getViewOutput('changed'), 'fingerprint' => $role->fingerprint];
            }

            if ($role->onlyOwnPartners) {
                $this->storeManagerSwitches();
            }

            return ['feedback' => KText::_('PERMISSIONS_ROLE_SAVED', 'The role was saved. It counts at once.'), 'redirectUrl' => $this->getDefaultView()->getUrl(), 'stayUrl' => $this->getDefaultView()->getRoleUrl($role)];
        });
    }

    /** Makes a role: one of the ready-made ones, one of the store's own, or one that holds what several have */
    public function addRole(): void
    {
        $this->assert(Cbx::get(PermissionsScreen::class)->mayEditRoles());

        $this->answer(function (): array {
            $this->assertPassword();
            $changes = Cbx::get(RoleChanges::class);
            $key = (string) KRequest::getKeyword('ready', '');
            $place = (KRequest::getKeyword('place', '') === StaffRole::WEBSITE) ? StaffRole::WEBSITE : StaffRole::BACK_OFFICE;
            $title = \trim((string) KRequest::getString('title', ''));
            $together = Cbx::get(StaffRights::class)->hasOneRolePerPerson() ? \array_values(\array_filter(\array_map(static fn (mixed $id): string => \is_scalar($id) ? (string) $id : '', (array) KRequest::getArray('combine', [])))) : [];
            $roleId = match (true) {
                $key !== '' => $changes->createReadyMade($key),
                $together !== [] => $changes->combine($together, $title),
                default => $changes->create($title, $place),
            };

            return ['redirectUrl' => $this->getDefaultView()->getUrl('role', '&role=' . \rawurlencode((string) $roleId))];
        });
    }

    /** Gives a person the roles of the form */
    public function storePerson(): void
    {
        $this->assert(Cbx::get(PermissionsScreen::class)->mayEditPeople());

        $this->answer(function (): array {
            $person = Cbx::get(StaffRights::class)->getPerson((int) KRequest::getInt('person', 0));

            if ($person === null) {
                throw new ValidationException(KText::_('PERMISSIONS_PERSON_GONE', 'This account is not there any more.'));
            }

            $this->assertPassword();
            $roleIds = \array_values(\array_filter((array) KRequest::getArray('roles', []), \is_string(...)));

            if (!Cbx::get(RoleChanges::class)->setPersonRoles($person, $roleIds, (string) KRequest::getString('fingerprint', ''))) {
                throw new ValidationException(KText::_('PERMISSIONS_PERSON_CHANGED', 'The roles of this person were changed elsewhere in the meantime. Nothing was saved. Open the page again to see them.'));
            }

            return ['feedback' => KText::_('PERMISSIONS_PERSON_SAVED', 'The roles were saved. They count at once.'), 'redirectUrl' => $this->getDefaultView()->getUrl('people'), 'stayUrl' => $this->getDefaultView()->getPersonUrl($person)];
        });
    }

    /** Invites somebody new; somebody with an account gets the roles at once */
    public function invite(): void
    {
        $this->assert(Cbx::get(StaffInvitations::class)->mayInvite());

        $this->answer(fn (): array => ['feedback' => Cbx::get(InvitationForm::class)->send(), 'redirectUrl' => $this->getDefaultView()->getUrl('people')]);
    }

    public function resendInvitation(): void
    {
        $this->assert(Cbx::get(StaffInvitations::class)->mayInvite());
        $this->answer(function (): array {
            $invitation = Cbx::get(StaffInvitations::class)->resend((int) KRequest::getInt('invitation', 0));

            return ['feedback' => \sprintf(KText::_('INVITATION_DONE_RESENT', 'The invitation went to %s again, with a new link. The earlier link no longer works.'), $invitation->email), 'redirectUrl' => $this->getDefaultView()->getUrl('people')];
        });
    }

    public function withdrawInvitation(): void
    {
        $this->assert(Cbx::get(StaffInvitations::class)->mayInvite());
        $this->answer(function (): array {
            $invitation = Cbx::get(StaffInvitations::class)->withdraw((int) KRequest::getInt('invitation', 0));

            return ['feedback' => \sprintf(KText::_('INVITATION_DONE_WITHDRAWN', 'The invitation of %s is withdrawn. Its link no longer works.'), $invitation->email), 'redirectUrl' => $this->getDefaultView()->getUrl('people')];
        });
    }

    /** Resets the sign-in of somebody who lost their passkey or app; they get a link to set it up again */
    public function resetSignIn(): void
    {
        $person = Cbx::get(StaffRights::class)->getPerson((int) KRequest::getInt('person', 0));
        $this->assert($person !== null && Cbx::get(ResetRights::class)->mayResetStaff($person->id));

        $this->answer(function () use ($person): array {
            if ($person === null) {
                return [];
            }

            $this->assertPassword();
            $resets = Cbx::get(SignInResets::class);
            $wasSent = $resets->reset($person->id, (string) KRequest::getString('reason', ''), KRequest::getInt('spoken', 0) === 1, KRequest::getInt('stolen', 0) === 1);

            return ['feedback' => $resets->getFeedback($wasSent, $person->name), 'isWarning' => !$wasSent, 'redirectUrl' => $this->getDefaultView()->getPersonUrl($person)];
        });
    }

    /** Puts in place with one click what a person needs to work */
    public function fixNeed(): void
    {
        $fix = (string) KRequest::getKeyword('fix', '');
        $this->assert(Cbx::get(NeedFixes::class)->mayFix($fix));

        $this->answer(function () use ($fix): array {
            $person = Cbx::get(StaffRights::class)->getPerson((int) KRequest::getInt('person', 0));

            if ($person === null) {
                throw new ValidationException(KText::_('PERMISSIONS_PERSON_GONE', 'This account is not there any more.'));
            }

            if ($fix !== NeedFixes::MENU) {
                $this->assertPassword();
            }

            Cbx::get(NeedFixes::class)->fix($person, $fix);

            return ['feedback' => KText::_('READY_FIXED', 'Done. It counts at once.'), 'redirectUrl' => $this->getDefaultView()->getPersonUrl($person)];
        });
    }

    /** Writes who handles one kind of request, or what visitors ask for */
    public function storeHandler(): void
    {
        $this->assert(Cbx::get(PermissionsScreen::class)->mayHandle());

        $this->answer(function (): array {
            $key = (string) KRequest::getKeyword('handler', '');
            $handlers = Cbx::get(RequestHandlers::class);
            $handler = $handlers->get($key);

            if ($handler === null || !$handler['mayChange']) {
                throw new ValidationException(KText::_('PERMISSIONS_HANDLER_REFUSED', 'You cannot change who handles this.'));
            }

            $fields = PermissionsView::HANDLER_FIELDS[$key] ?? [];

            if ($fields !== []) {
                Cbx::get(StepFieldStore::class)->store('ConfigboxModelConfig', 1, $fields, $fields);
            } else {
                $ids = \array_values(\array_unique(\array_filter(\array_map('intval', (array) KRequest::getArray('people', [])))));
                $handlers->change($key, $ids, $handlers->hasManagerChoice($key) ? KRequest::getInt('manager_first', 0) === 1 : null);
            }

            return ['feedback' => KText::_('PERMISSIONS_HANDLER_SAVED', 'Saved. New requests go to these people.'), 'redirectUrl' => $this->getDefaultView()->getUrl('handles')];
        });
    }

    /** Whether the staff may sign in on the page Approvals of the website */
    public function storeWebsiteSignIn(): void
    {
        $page = Cbx::get(StaffPage::class);
        $this->assert($page->isOffered() && Cbx::get(PermissionsScreen::class)->maySwitchWebsiteSignIn());

        $this->answer(function () use ($page): array {
            $page->switch(KRequest::getInt('website_signin', 0) === 1);

            return ['feedback' => KText::_('PERMISSIONS_WEBSITE_SAVED', 'Saved.'), 'redirectUrl' => $this->getDefaultView()->getUrl('handles')];
        });
    }

    /** The dashboard's notice about the update was read: nobody sees it again */
    public function markNoticeRead(): void
    {
        $this->assert(Cbx::get(PermissionsScreen::class)->maySeeRoles());
        $this->answer(static function (): array {
            Cbx::get(UpdateNotice::class)->markRead();

            return [];
        });
    }

    protected function assert(bool $allowed): void
    {
        ($this->isAuthorized() && $allowed) || $this->abortUnauthorized();
    }

    /**
     * Where the host wants the password of whoever changes its roles (Magento).
     */
    protected function assertPassword(): void
    {
        Cbx::get(InvitationForm::class)->assertPassword();
    }

    protected function storeManagerSwitches(): void
    {
        $chosen = (array) KRequest::getArray('manager', []);
        $switches = Cbx::get(ManagerSwitches::class);

        foreach (ManagerSwitches::SWITCHES as $switch) {
            Cbx::get(CommerceSettings::class)->set($switches->getSettingKey($switch), \in_array($switch, $chosen, true) ? '1' : '0');
        }
    }

    /**
     * @param Closure(): array<string, mixed> $work
     */
    protected function answer(Closure $work): void
    {
        try {
            $response = ConfigboxApiResponse::ok($work());
        } catch (ValidationException $e) {
            $response = ConfigboxApiResponse::validationFailed('PERMISSIONS_REFUSED', $e->getMessage());

            foreach ($e->getMessagesByField() as $field => $message) {
                $response->addIssue((string) $field, 'PERMISSIONS_REFUSED', (string) $message);
            }
        }

        $response->send();
    }
}
