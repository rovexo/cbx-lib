<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commands;

use ConfigboxPunchoutHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Throwable;

/**
 * Lists, makes, renews and ends the accounts of purchasing systems (PunchOut).
 */
class PunchoutAccountCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:punchout:account', 'Set up, list or turn off PunchOut accounts (OCI / cXML) for purchasing systems')
            ->optionalArgument('identity', 'What the purchasing system signs in as: the USERNAME (OCI) or the sender identity (cXML). Omit to list the accounts.')
            ->option('protocol', 'Which PunchOut protocol the purchasing system speaks: oci (SAP and others) or cxml (Ariba, Coupa and others).', 'oci')
            ->option('for-customer', 'The CBX customer id whoever arrives shops as.', placeholder: 'cb-user-id')
            ->option('title', 'What the account is, for your own listing, e.g. "ACME Ariba". Default: the identity.')
            ->option('secret', 'The password (OCI) or shared secret (cXML). Default: one is made and shown once.')
            ->option('revoke', 'Turn an account off instead of creating one: pass its id from the listing.', placeholder: 'id')
            ->option('new-secret', 'Give an account a new secret instead of creating one: pass its id from the listing. Shown once.', placeholder: 'id')
            ->option('overlap', 'With --new-secret: how many hours the old secret keeps working (0, or 1 to 168), so the purchasing system can be switched over without a gap.', '0', placeholder: 'hours')
            ->needs('connections:manage')
            ->withAddon('ai')
            ->help(<<<'HELP'
The <info>%command.name%</info> command manages the accounts purchasing systems sign in with.

  <info>%command.full_name%</info>                                      lists the accounts
  <info>%command.full_name% acme --for-customer=42</info>               an OCI account
  <info>%command.full_name% acme-ariba --protocol=cxml --for-customer=42</info>
  <info>%command.full_name% --revoke=3</info>                           turns account 3 off
  <info>%command.full_name% --new-secret=3 --overlap=24</info>          a new secret; the old one works 24 hours more

<comment>THE SECRET IS SHOWN ONCE.</comment> Only its hash is kept.

The same is in the back office (Commerce > PunchOut and purchase orders: New PunchOut account, Revoke, New secret) and in the MCP tools cbx_create_punchout_account, cbx_list_punchout_accounts, cbx_revoke_punchout_account and cbx_new_punchout_secret. An account a customer set up with a system access is ended or given a new secret under System accesses instead, so the customer is told.

What to enter in the purchasing system:

  OCI    catalogue URL  https://example.com/cbx-api/punchout/oci
         parameters     USERNAME, PASSWORD (the system adds HOOK_URL itself)
  cXML   setup URL      https://example.com/cbx-api/punchout/cxml
         sender         the identity, with the secret as SharedSecret

Whoever arrives shops as the customer given with <info>--for-customer</info> - that customer's group decides the prices. The cart page then offers "Transfer cart to purchasing system" instead of a checkout.

Exit codes:
  <info>0</info>  the account is set up (id and secret printed last), the list is printed, the account is turned off, or it has a new secret (id and secret printed last)
  <info>1</info>  there is no such account that is still on, it belongs to a system access, the account could not be set up, or a mistyped option or a missing argument
  <info>2</info>  AI agents, procurement and API is not part of the CBX licence (one stderr line addon_required: ai)
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $revoke = $input->getWholeNumber('revoke', 'the id of an account');
        $renew = $input->getWholeNumber('new-secret', 'the id of an account');

        if ($revoke !== null) {
            return $this->revoke($revoke, $output);
        }

        if ($renew !== null) {
            return $this->renew($renew, $input->getCount('overlap'), $output);
        }

        if ($input->getArgument('identity') === '') {
            $this->list($output);

            return self::DONE;
        }

        return $this->create($input, $output);
    }

    protected function revoke(int $id, Output $output): int
    {
        try {
            ConfigboxPunchoutHelper::endAccount($id);
        } catch (ValidationException $e) {
            $output->error($e->getMessage());

            return self::FAILED;
        }

        $output->success('PunchOut account ' . $id . ' is turned off.');

        return self::DONE;
    }

    protected function renew(int $id, int $overlapHours, Output $output): int
    {
        try {
            $account = ConfigboxPunchoutHelper::renewSecret($id, 3600 * $overlapHours);
        } catch (ValidationException $e) {
            $output->error($e->getMessage());

            return self::FAILED;
        }

        $output->success('PunchOut account "' . $account['identity'] . '" has a new secret.'
            . ($account['previousUntil'] ? ' The old one works until ' . $account['previousUntil'] . '.' : ' The old one no longer works.'));
        $this->showSecret($account['id'], $account['secret'], $output);

        return self::DONE;
    }

    protected function list(Output $output): void
    {
        $rows = [];

        foreach (ConfigboxPunchoutHelper::listAccounts() as $account) {
            $rows[] = [
                (string) $account['id'],
                $account['protocol'],
                $account['identity'],
                $account['title'],
                \trim('#' . $account['customerId'] . ' ' . $account['customer']),
                $account['state'],
                $account['lastUsed'] ?? 'never',
                $account['systemAccessId'] ? '#' . $account['systemAccessId'] . ' ' . $account['systemAccessName'] : '',
            ];
        }

        if ($rows === []) {
            $output->text('No PunchOut accounts yet. Create one with an identity and --for-customer.');

            return;
        }

        $output->table([
            'id' => 'ID',
            'protocol' => 'Protocol',
            'identity' => 'Identity',
            'title' => 'Title',
            'shops as' => 'Shops as',
            'state' => 'State',
            'last used' => 'Last used',
            'system access' => 'System access',
        ], $rows);
    }

    protected function create(Input $input, Output $output): int
    {
        try {
            $account = ConfigboxPunchoutHelper::createAccount(
                $input->getText('title'),
                $input->getText('protocol'),
                $input->getArgument('identity'),
                (int) $input->getText('for-customer'),
                $input->getText('secret')
            );
        } catch (Throwable $e) {
            $output->error('Could not create the account: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->success('PunchOut account "' . $account['identity'] . '" (' . $account['protocol'] . ') created.');
        $output->facts([
            'Entry URL' => 'https://<your shop>/cbx-api/punchout/' . $account['protocol'],
            'Signs in as' => $account['identity'],
        ]);
        $output->newLine();
        $this->showSecret($account['id'], $account['secret'], $output);

        return self::DONE;
    }

    /**
     * Two lines last, so that a script can take them: the account's id, then the secret.
     */
    protected function showSecret(int $id, string $secret, Output $output): void
    {
        $output->text('Copy the secret now — it cannot be shown again:');
        $output->newLine();
        $output->data((string) $id);
        $output->data($secret);
    }
}
