<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Throwable;

/**
 * The back-office users a regional sales manager's record can be linked to, as the host names them: the
 * choices of the field "Back-office user" on a manager's form.
 *
 * Asked of the host once per request and kept (forget()).
 */
class BackOfficeUserChoices
{
    /** @var array<int, string>|null user id => "Name (username)" */
    protected ?array $choices = null;

    public function __construct(protected BackOfficeUsers $backOffice)
    {
    }

    /**
     * @return array<int, string> user id => "Name (username)"; the login alone where the name says nothing
     *                            more. Empty when the host could not list its users (logged)
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getBackOfficeUserChoices')]
    public function get(): array
    {
        if ($this->choices !== null) {
            return $this->choices;
        }

        $choices = [];

        try {
            $users = $this->backOffice->getBackOfficeUsers();
        } catch (Throwable $e) {
            KLog::log('Regional sales manager scope: the platform could not list its back-office users. ' . $e->getMessage(), 'error');
            $users = [];
        }

        foreach (Row::listOf($users) as $user) {
            $name = \trim($user->string('name'));
            $login = \trim(!empty($user->raw('username')) ? $user->string('username') : $user->string('email'));
            $choices[$user->int('id')] = ($name !== '' && $name !== $login) ? $name . ' (' . $login . ')' : $login;
        }

        return $this->choices = $choices;
    }

    /**
     * Makes the next question ask the host again.
     */
    public function forget(): void
    {
        $this->choices = null;
    }
}
