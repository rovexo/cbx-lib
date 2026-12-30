<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Commands;

use ConfigboxScheduledJobsHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Store\ScheduledJobs\JobTriggers;
use Throwable;

/**
 * Reminds the people who work on recommendations.
 */
class RecommendationsRemindCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:recommendations:remind', 'Send the daily reminders about recommendations (past their deadline, and the new ones)')
            ->needs('conversations:manage')
            ->withAddon('ai')
            ->help(<<<'HELP'
The <info>%command.name%</info> command sends the reminders about recommendations: each person their recommendations past the deadline, the supervisor everybody's, and the daily list of new ones. Run it from cron every hour - each recommendation is reminded of at most once a day, and the list goes out once a day, so running it more often sends nothing twice:

  <info>%command.full_name%</info>

It does not need the AI assistant to be switched on.

Exit codes:
  <info>0</info>  done, also when there was nothing to send
  <info>1</info>  the run failed
  <info>2</info>  AI agents, procurement and API is not part of the CBX licence (one stderr line addon_required: ai)
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Reminders about recommendations');

        try {
            $result = ConfigboxScheduledJobsHelper::runRecommendationReminders(JobTriggers::CONSOLE);
        } catch (Throwable $e) {
            $output->error('The reminders failed: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->success(\sprintf(
            'Sent: %d reminder(s) to the people working on recommendations, %d to the supervisor, %d daily list(s) of new ones.',
            $result['assignees'],
            $result['supervisor'],
            $result['digest']
        ));

        return self::DONE;
    }
}
