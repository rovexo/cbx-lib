<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Fills a development or demo site with the sample data. A host that has to do something around it (Magento holds
 * back its welcome mails) binds a class of its own that extends this one.
 */
class SampleDataSeedCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:sampledata:seed', 'Fill a dev or demo store with the sample data every platform shares')
            ->option('layer', 'Which layer: demo (what a person finds), suite (the E2E fixtures) or all.', 'demo')
            ->listOption('section', 'Only these sections, comma-separated or the option repeated (store = the demo store, its logo and company details): logo, store, settings, payments, groups, materials, catalog, reviews, managers, companies, people, requests, history, documents, invitations, activity, accounts.', placeholder: 'sections')
            ->flag('dry-run', 'Say what would be made, updated or removed and write nothing.')
            ->flag('reset', 'First remove the Commerce data the seeder owns in the chosen sections (history, documents, people, requests, invitations, activity), then seed.')
            ->flag('report', 'Finish with the inventory: what of the sample data the site holds, counted per kind.')
            ->flag('force', 'Seed although the site is not marked as a dev or demo site.')
            ->needs('system:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command makes this site hold the sample data every CBX dev and demo site shares - the same on every platform. The data is declared in the component (sampledata/definition.php); the reference is docs/testing/sample-data.md.

The sample data is in development checkouts only: release packages (4.0.1 and later) leave the sampledata folder out, and on such an install the command says so and exits with 1.

Two layers:

  demo    a catalogue that shows every feature, customer groups, eight sales partners with territories, regional sales managers, companies with people and roles, two years of quotes and orders, one document for every state, invitations, agent activity
  suite   the marked fixtures the E2E suites rely on (everything named "E2E...")

It can be run as often as you like: every record is found again by its name, number or e-mail address, and a second run changes nothing. Dates are relative to the day it runs.

It makes no host users and sets no passwords. The shared accounts (docs/testing/accounts.md) must exist on the host first; the seeder ties them to their companies and reports any it does not find. The languages come first: en-GB and de-DE must be installed on the host (a site with en-US gets the English texts under that tag), and the seeder switches them on in CBX.

It refuses on a site that is not marked as a dev or demo site. Mark one by setting <info>CB_SAMPLE_DATA=1</info> in the environment of the command, or pass <info>--force</info>.

  <info>CB_SAMPLE_DATA=1 %command.full_name%</info>                        the demo layer
  <info>%command.full_name% --dry-run</info>                               what it would do
  <info>%command.full_name% --layer=all --report</info>                    both layers, then the inventory
  <info>%command.full_name% --section=companies,people</info>              only these sections
  <info>%command.full_name% --section=history --reset</info>               write the two years again, ending today

<info>--reset</info> removes only what the seeder made of the things that pile up or go stale: the generated history, the fixed documents, people, requests, invitations and activity entries. It never removes a product, a customer group, a company or a manager.

Where the website system does not tell a command the store's address, pass it with the global <info>--live-site=https://www.example.com</info> (on Joomla a real <comment>$live_site</comment> in configuration.php does as well), on WordPress with <info>--url</info>. The licence check and the documents the seeder renders need the store's address, and without it no documents are made - silently.

Exit codes:
  <info>0</info>  done, also when nothing had to change
  <info>1</info>  refused (the site is not marked as dev or demo), an unknown layer or section, a section failed, no sample data on this install (a release package), or a mistyped option or a missing argument
  <info>2</info>  done, but something was skipped (an account the host does not know)
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Sample Data');

        try {
            $report = ConfigboxCliHelper::seedSampleData([
                'layer' => $input->getText('layer'),
                'section' => $input->getWords('section'),
                'dryRun' => $input->isOn('dry-run'),
                'reset' => $input->isOn('reset'),
                'report' => $input->isOn('report'),
                'force' => $input->isOn('force'),
                'onLine' => static fn (string $level, string $text) => ($level === 'title') ? $output->section($text) : $output->text($text),
            ]);
        } catch (Throwable $e) {
            $output->error('The sample data could not be seeded: ' . $e->getMessage());

            return self::FAILED;
        }

        if (($report['inventory'] ?? []) !== []) {
            $output->section('On this site now');

            foreach (ConfigboxCliHelper::describeSampleDataInventory($report['inventory']) as $line) {
                $output->text($line);
            }
        }

        $output->newLine();

        $code = ConfigboxCliHelper::sampleDataExitCode($report);
        $summary = ConfigboxCliHelper::describeSampleDataResult($report);

        match ($code) {
            self::DONE => $output->success($summary),
            self::FAILED => $output->error($summary),
            default => $output->warning($summary),
        };

        return $code;
    }
}
