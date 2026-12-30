<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use ConfigboxCliHelper;
use ConfigboxLicense;
use Rovexo\CbxCore\Api\Keys\KeyCommands;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Store\Licence\Addons;
use Throwable;

/**
 * Makes a key for the API or the command line.
 */
class KeyCreateCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('cbx:key:create', 'Make a key for the API, an AI or a command (shown once)')
            ->argument('name', 'What the key is for, e.g. "ERP". Shown in the list.')
            ->listOption('permission', 'What it may do: catalog:view, orders:manage. Repeat for several.', 'p', placeholder: 'permissions')
            ->option('preset', 'A ready-made list of permissions; cbx:key:permissions names them. Combines with --permission.')
            ->option('owner', 'A personal key: the user name of the member of staff it works for.', placeholder: 'user-name')
            ->flag('everything', 'With --owner: everything the owner may do, now and later. PHP code only with --permission=code:manage.')
            ->flag('server', 'A key for the command line of this server. The API refuses it.')
            ->option('for-customer', 'A key of a customer: the number of the customer it acts as.', placeholder: 'customer-id')
            ->option('contact', 'For a key of the store: the user name of the person to ask about it.', placeholder: 'user-name')
            ->option('expires', 'When it stops working: 2027-01-31 or "+90 days". A personal key lives a year at most.', placeholder: 'when')
            ->option('order-limit', 'With shop:order: what it may order by itself, net per order. A larger order waits for the customer.', placeholder: 'net')
            ->needs('connections:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command makes a key. There are four kinds:

  <info>%command.full_name% "ERP" --preset=erp --contact=anna</info>              for the store
  <info>%command.full_name% "My scripts" --owner=anna --everything</info>         for a member of staff
  <info>%command.full_name% "Payments job" --server -p payments:manage</info>     for a command on this server
  <info>%command.full_name% "Buyer" --for-customer=42 -p shop:manage</info>       for a customer

<comment>THE KEY IS SHOWN ONCE,</comment> on the last line of the output. CBX keeps only a fingerprint of it. Lost it? Revoke that one and make another.

Send it with a request:  <info>curl -H "Authorization: Bearer cbx_1_xxx" https://example.com/cbx-api/v1/products</info> Give it to a command:    <info>CBX_KEY=cbx_1_xxx %call configbox:payments:poll%</info>

A key never does more than the key this command runs with. Deciding on requests, pricing quotes, personal data and PHP code are in no preset: name them one by one.

Related: <info>cbx:key:permissions</info> lists the permissions and presets, <info>cbx:key:list</info> the keys, <info>cbx:key:revoke</info> ends one.

Exit codes:
  <info>0</info>  made; the key is the last line of the output
  <info>1</info>  an unknown permission, preset, account or customer, a date that cannot be read, or a mistyped option
  <info>2</info>  AI agents, procurement and API is not part of the CBX licence (one stderr line addon_required: ai)
  <info>3</info>  the key this command runs with does not hold connections:manage
HELP);
    }

    public function __construct(protected KeyCommands $keys, protected Addons $addons)
    {
    }

    public function run(Input $input, Output $output): int
    {
        // The key of the command line is part of every licence, the others belong to the API
        if (!$input->isOn('server') && !$this->addons->has(ConfigboxLicense::ADDON_AI)) {
            $output->errorLine(ConfigboxCliHelper::describeAddonRequired(ConfigboxLicense::ADDON_AI));

            return self::ADDON_MISSING;
        }

        $limit = $input->getText('order-limit');

        try {
            $key = $this->keys->create(
                $input->getArgument('name'),
                $input->getWords('permission'),
                $input->getText('preset'),
                $input->getText('owner'),
                $input->isOn('everything'),
                (int) $input->getText('for-customer'),
                $input->isOn('server'),
                $input->getText('contact'),
                $input->getOption('expires'),
                ($limit !== '') ? (float) \str_replace(',', '.', $limit) : null
            );
        } catch (Throwable $e) {
            $output->error('Could not make the key: ' . $e->getMessage());

            return self::FAILED;
        }

        $permissions = $input->isOn('everything') ? ['everything the owner may do', ...$key['scopes']] : $key['scopes'];

        $output->success('Key #' . $key['id'] . ' made for "' . $key['name'] . '".');
        $output->facts([
            'Permissions' => \implode(', ', $permissions),
            'Expires' => ($key['expires'] === null) ? 'never' : $key['expires'] . ' UTC',
        ]);
        $output->newLine();
        $output->text('Copy this now - it cannot be shown again:');
        $output->newLine();
        // On a line of its own and the last one, so that `| tail -1` is the key and nothing else
        $output->data($key['token']);

        return self::DONE;
    }
}
