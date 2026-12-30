<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Says what the licence includes.
 */
class LicenceStatusCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:licence:status', 'Show the CBX licence: state, add-ons, domain role and the last check')
            ->needs('settings:view')
            ->help(<<<'HELP'
The <info>%command.name%</info> command prints what the stored entitlement says: the licence state, each add-on (portal, ai, bom) with its source and end date, the domain role, and when the licence was last checked. It does not call the licence server - use <info>configbox:licence:refresh</info>. When the site has nothing to check with yet (no address recorded, no licence key), a <info>Next check</info> line says NOT_READY and what is missing.

The site it names is the address its web requests recorded - the licence identifies the installation by it. An address given on the command line (live site, HTTP_HOST) does not change it, so the command needs none:

  <info>%command.full_name%</info>

Exit codes:
  <info>0</info>  always (the state is information, not an error)
  <info>1</info>  a mistyped option
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Licence');

        foreach (ConfigboxCliHelper::getLicenceStatus() as $line) {
            $output->text($line);
        }

        return self::DONE;
    }
}
