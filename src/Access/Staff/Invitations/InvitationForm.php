<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Invitations;

use KRequest;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * "Invite somebody" as it is sent by a form: under Permissions and in the setup assistant (step "Your staff").
 */
class InvitationForm
{
    public function __construct(protected StaffInvitations $invitations, protected StaffRights $staffRights)
    {
    }

    /**
     * @return string What happened, for the person who invited
     * @throws ValidationException Naming the fields that are wrong; or that the invitation could not go out
     */
    public function send(): string
    {
        $this->assertPassword();
        $invitee = new StaffInvitee(
            (string) KRequest::getString('email', ''),
            (string) KRequest::getString('first_name', ''),
            (string) KRequest::getString('last_name', ''),
            (string) KRequest::getString('language_tag', ''),
            (string) KRequest::getString('note', '')
        );
        $roleIds = \array_values(\array_filter((array) KRequest::getArray('roles', []), \is_string(...)));
        $result = $this->invitations->invite($invitee, $roleIds);
        $text = ($result instanceof StaffPerson)
            ? KText::_('PERMISSIONS_INVITE_ADDED', '%s has an account already and has the roles now. An e-mail says so.')
            : KText::_('PERMISSIONS_INVITE_SENT', 'The invitation went to %s.');

        return \sprintf($text, $invitee->email);
    }

    /**
     * Where the host asks for the password of whoever changes roles (Magento).
     */
    public function assertPassword(): void
    {
        if ($this->staffRights->asksForPassword() && !$this->staffRights->confirmPassword((string) KRequest::getString('password', ''))) {
            throw new ValidationException(KText::_('PERMISSIONS_PASSWORD_WRONG', 'This is not your password.'));
        }
    }
}
