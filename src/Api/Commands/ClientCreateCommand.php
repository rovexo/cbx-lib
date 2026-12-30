<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use ConfigboxApiTokenHelper;
use ConfigboxOauthHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Makes a machine client: a program that buys for one customer and signs in with OAuth.
 */
class ClientCreateCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:client:create', 'Set up a machine client that buys for one customer (OAuth client_credentials)')
            ->optionalArgument('name', 'What this client is, e.g. "ACME purchasing system". The customer sees it on their account page.')
            ->option('for-customer', 'The CBX customer id the client buys for.', placeholder: 'cb-user-id')
            ->listOption('scope', 'What it may do: shop:view, shop:manage (carts and quotes), shop:order (binding purchases). Repeat for several. Default: shop:manage.', 's', placeholder: 'scopes')
            ->option('order-limit', 'What it may order by itself, net per order, in the base currency. A larger order is parked until a person approves it. Default: no limit of its own.', placeholder: 'net')
            ->option('revoke', 'Turn a machine client off instead of creating one: pass its client id.', placeholder: 'client-id')
            ->needs('connections:manage')
            ->withAddon('ai')
            ->help(<<<'HELP'
The <info>%command.name%</info> command sets up a machine client for one customer.

  <info>%command.full_name% "ACME purchasing" --for-customer=42 --scope=shop:order --order-limit=5000</info>

<comment>THE SECRET IS SHOWN ONCE.</comment> Only its hash is kept. The client then asks for access tokens itself:

  <info>curl -d grant_type=client_credentials -d client_id=cbxm_… -d client_secret=… https://example.com/cbx-api/oauth/token</info>

Each access token lasts an hour and shops as that customer, with that customer's prices. An order above <info>--order-limit</info> is not refused: it is parked as a quote and the customer (or their company's approvers) decide.

  <info>%command.full_name% --revoke=cbxm_…</info>   turns the client and its tokens off.

Exit codes:
  <info>0</info>  the client is set up (client id and secret printed last), or turned off with --revoke
  <info>1</info>  there is no such client to turn off, the client could not be set up (an unknown customer or scope, a missing name or --for-customer), or a mistyped option or a missing argument
  <info>2</info>  AI agents, procurement and API is not part of the CBX licence (one stderr line addon_required: ai)
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $revoke = $input->getText('revoke');

        if ($revoke !== '') {
            if (ConfigboxOauthHelper::revokeMachineClient($revoke) === false) {
                $output->error('There is no machine client "' . $revoke . '".');

                return self::FAILED;
            }

            $output->success('Machine client ' . $revoke . ' is turned off, and so are its access tokens.');

            return self::DONE;
        }

        $scopes = $input->getWords('scope')
            ?: [(string) ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_WRITE)];
        $limit = $input->getText('order-limit');

        try {
            $client = ConfigboxOauthHelper::createMachineClient(
                $input->getArgument('name'),
                (int) $input->getText('for-customer'),
                $scopes,
                // Checked there, as it was typed
                ($limit !== '') ? \str_replace(',', '.', $limit) : null
            );
        } catch (Throwable $e) {
            $output->error('Could not create the client: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->success('Machine client "' . $client['client_name'] . '" created.');
        $output->facts([
            'Buys for customer' => '#' . $client['cb_user_id'],
            'Scopes' => \implode(', ', $client['scopes']),
            'Orders alone up to' => ($client['order_limit_net'] === null) ? 'no limit of its own' : \number_format((float) $client['order_limit_net'], 2, '.', '') . ' net per order',
            'Token endpoint' => (string) ConfigboxOauthHelper::getEndpoint('token'),
        ]);
        $output->newLine();
        // Two lines last, so a script can take them: the id, then the secret
        $output->text('Copy the secret now — it cannot be shown again:');
        $output->newLine();
        $output->data($client['client_id']);
        $output->data($client['client_secret']);

        return self::DONE;
    }
}
