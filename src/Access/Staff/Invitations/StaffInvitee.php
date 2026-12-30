<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Invitations;

/**
 * Who is invited to work for the store, as the form says it.
 */
class StaffInvitee
{
    public readonly string $email;

    public readonly string $firstName;

    public readonly string $lastName;

    public readonly string $note;

    public function __construct(string $email, string $firstName, string $lastName, public readonly string $languageTag = '', string $note = '')
    {
        $this->email = \trim($email);
        $this->firstName = \mb_substr(\trim($firstName), 0, 120);
        $this->lastName = \mb_substr(\trim($lastName), 0, 120);
        $this->note = \mb_substr(\trim(\str_replace("\r\n", "\n", $note)), 0, 2000);
    }
}
