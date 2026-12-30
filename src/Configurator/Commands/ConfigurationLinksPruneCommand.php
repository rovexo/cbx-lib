<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Commands;

use Rovexo\CbxCore\Configurator\Links\ShortLinks;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Empties short links to configurations that have expired.
 */
class ConfigurationLinksPruneCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:configurationlinks:prune', 'Tidy up the short links to a configuration whose time is up')
            ->needs('system:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command empties the short links to a configuration that have expired - they no longer hold the selections, and the uploaded files only they named are left to the upload sweep - and removes the links that expired more than a year ago. Until then an expired link still leads to its product. The routine cleanup does the same while people visit the site. Run it from cron, hourly:

  <info>%command.full_name%</info>

Exit codes:
  <info>0</info>  done, also when nothing had expired
  <info>1</info>  the run failed
HELP);
    }

    public function __construct(protected ShortLinks $links)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Expired short links');

        try {
            $report = $this->links->prune();
        } catch (Throwable $e) {
            $output->error('Tidying up the short links failed: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->success(\sprintf(
            '%d short link(s) expired and emptied, %d expired more than a year ago removed.',
            $report['expired'],
            $report['removed']
        ));

        return self::DONE;
    }
}
