<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Says which engine this installation runs and whether it fits.
 */
class EngineStatusCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:engine:status', 'Show which engine this install runs and whether its encoded bundles match it')
            ->needs('system:view')
            ->help(<<<'HELP'
The <info>%command.name%</info> command says where the CBX engine (rules, calculations, configurator, addon) comes from on this install:

  - the vocabulary SET this checkout selects (protected_files, protected_files_cb4 or protected_files_cb4_objects), decided from helpers/cache.php and the classes present
  - the sources VERSION the component is built against (helpers/ENGINE_VERSION)
  - the plaintext directory actually served - or "encoded bundle" on an install without the sources
  - what the committed helpers/encoded/ bundles were encoded from (helpers/encoded/ENCODED_FROM)
  - the verdict: whether the bundles hold that set at that version

  <info>%command.full_name%</info>

A dev site and a shipped install run the same engine only when the served directory and the bundle origin name the same set at the same version. Exit code 1 when the bundles do not: an install without the plaintext sources runs them and misreads what the engine returns, and no dev site can see that (dev sites run the sources) - re-encode with build/encode-engine.sh before shipping. When this command refuses to boot with "has no <version> directory", the protected-files checkout on this machine is behind the component: pull it.

Exit codes:
  <info>0</info>  the bundles hold the engine this component is built for (or there is no record to compare)
  <info>1</info>  the bundles do not match - re-encode before shipping; or the status could not be read
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Engine');

        $status = ConfigboxCliHelper::getEngineStatus();

        foreach (ConfigboxCliHelper::describeEngineStatus($status) as $line) {
            $output->text($line);
        }

        $output->newLine();

        // An install without the sources would run an engine its component misreads: a deploy stops on it. Unknown is
        // no reason to.
        return ($status['bundlesMatch'] === false) ? self::FAILED : self::DONE;
    }
}
