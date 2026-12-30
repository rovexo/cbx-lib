<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Commands;

use Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInResets;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\HostUsers;

/**
 * Resets the second factor of an administrator nobody else can help.
 */
class SigninResetCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('cbx:signin:reset', 'Reset the sign-in of an account that no colleague can reset')
            ->argument('username', 'The username of the account.')
            ->option('reason', 'Why; kept with the reset.', '')
            ->flag('stolen', 'The device was stolen: also sign the account out everywhere and pause its keys.')
            ->needs('system:manage')
            ->help(<<<'HELP'
For the only full administrator of a store who lost their passkey, authenticator app and backup codes. The old ones stop working. The command shows a link to set up the sign-in again. It works once, for 24 hours, and only with the password.

  <info>%command.full_name% ada --reason="New phone"</info>

The link needs the address of your website. Joomla's console does not know it: pass the global <info>--live-site=https://www.example.com</info> (or set a real <comment>$live_site</comment> in configuration.php). Without it nothing is reset.

Where a colleague can reset the account in the back office, the command refuses. It runs with the server key only, not with a key in <info>CBX_KEY</info>. Every reset is kept with its reason.

Exit codes:
  <info>0</info>  the sign-in was reset
  <info>1</info>  there is no such account, a colleague can reset it, the reason or the address of the website is missing, or the key is not the server key
  <info>3</info>  the key in CBX_KEY does not work or may not do this
HELP);
    }

    public function __construct(protected HostUsers $users, protected SignInResets $resets)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $username = $input->getArgument('username');
        $accountId = $this->users->getUserIdByUsername($username);

        if ($accountId === 0) {
            $output->error('There is no account with the username ' . $username . '.');

            return self::FAILED;
        }

        try {
            $url = $this->resets->resetOnServer($accountId, $input->getText('reason'), $input->isOn('stolen'));
        } catch (ValidationException $e) {
            $output->error(\implode(' ', $e->getMessagesByField()) ?: $e->getMessage());

            return self::FAILED;
        }

        $output->success('The sign-in of ' . $username . ' was reset. Open this link and enter the password. It works once, for 24 hours:');
        $output->data($url);

        return self::DONE;
    }
}
