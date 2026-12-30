<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Reports or repairs tables with another character set or collation.
 */
class CharsetCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:charset', 'Convert the CBX tables to utf8mb4 / utf8mb4_unicode_ci (--status to only report)')
            ->flag('status', 'Report which tables are not on the target character set and exit without changing anything.')
            ->needs('system:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command converts every CBX table that is not already on the recommended character set and collation (utf8mb4 / utf8mb4_unicode_ci) using <comment>ALTER TABLE ... CONVERT TO CHARACTER SET</comment>. It is safe to re-run — already-converted tables are skipped.

  <info>%command.full_name%</info>

Use <info>--status</info> to list the non-conforming tables without changing anything (non-zero exit when any are found, so deploy scripts can gate on it):

  <info>%command.full_name% --status</info>

Why: utf8mb4 stores the full range of Unicode (utf8mb3 cannot hold 4-byte characters), and a single collation across all CBX tables avoids "illegal mix of collations" errors in queries that join them. This is the CLI equivalent of the CBX dashboard's "Database Character Set" fixer page.

Exit codes:
  <info>0</info>  converted, or every table was already right (with --status: every table is right)
  <info>1</info>  a conversion failed, with --status at least one table is not on the recommended set, or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $status = ConfigboxCliHelper::getCharsetStatus();
        $wrong = \count($status['nonConforming']);

        if ($input->isOn('status')) {
            $output->title('CBX — Character Set Status');
            $output->lines(ConfigboxCliHelper::describeCharsetStatus($status));

            // So that a deploy script can stop on it
            return ($wrong > 0) ? self::FAILED : self::DONE;
        }

        $output->title('CBX — Convert Character Set');

        if ($wrong === 0) {
            $output->success('All ' . $status['totalTables'] . ' CBX tables are already on ' . $status['target'] . ' - nothing to convert.');

            return self::DONE;
        }

        $output->text('Converting ' . $wrong . ' table(s) to ' . $status['target'] . ' …');
        $output->startProgress($wrong);

        try {
            $result = ConfigboxCliHelper::convertCharset(static fn () => $output->advanceProgress());
        } catch (Throwable $e) {
            $output->endProgress();
            $output->error('Character set conversion failed: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->endProgress();
        $output->lines(ConfigboxCliHelper::describeCharsetResult($result));

        return self::DONE;
    }
}
