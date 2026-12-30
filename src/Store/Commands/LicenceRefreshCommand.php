<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Checks the licence with the licence server.
 */
class LicenceRefreshCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:licence:refresh', 'Check the CBX licence with the licence server (once a day; --force for now)')
            ->flag('force', 'Check now, even when today\'s check already succeeded.')
            ->needs('settings:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command runs the day's licence check: it asks the licence server for this site's entitlement and stores it when its signature verifies. Without <info>--force</info> it does nothing when today's check already succeeded (one check per UTC day), or when the last failed attempt is less than an hour ago.

A failed check changes nothing: the stored entitlement keeps applying, and the failure is logged. A site that has nothing to check with yet - no address recorded (a fresh install set up from the console, before its first web request) or no licence key entered - is not checked at all: the command says NOT_READY and what is missing, sends nothing and records no failure. Schedule it hourly so a shop without visitors is checked too. The entitlement is bound to the site's address, which the console takes from what the site's web requests recorded - no host needs passing, and an address given on the command line (live site, HTTP_HOST) never binds the licence to another one:

  <info>%command.full_name%</info>
  <info>%command.full_name% --force</info>

Exit codes:
  <info>0</info>  checked, not due, or not ready yet (NOT_READY - nothing was sent)
  <info>1</info>  the check failed (the stored entitlement keeps applying)
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Licence check');

        $result = ConfigboxCliHelper::refreshLicence($input->isOn('force'));

        // No address or no key yet: nothing was sent, and a scheduled job on a new site has nothing to complain about
        if ($result['code'] === 'NOT_READY') {
            $output->warning($result['code'] . ': ' . $result['message']);

            return self::DONE;
        }

        if (!$result['ok']) {
            $output->error($result['code'] . ': ' . $result['message']);

            return self::FAILED;
        }

        $output->success($result['message']);

        return self::DONE;
    }
}
