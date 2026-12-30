<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Commands;

use ConfigboxAgentJournalHelper;
use ConfigboxChatAdvisorHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Has conversations that have ended reviewed for recommendations.
 */
class ChatAdvisorAnalyzeCommand extends Command
{
    /** The exit code for a --source it does not know */
    protected const WRONG_SOURCE = 2;

    public static function describe(): Description
    {
        return Description::of('configbox:chatadvisor:analyze', 'Review finished assistant conversations and agent sessions and write what they teach')
            ->option('idle-minutes', 'Only conversations without a turn for this long are analyzed (an active one would get a premature review).', '30', placeholder: 'minutes')
            ->option('max', 'Conversations per run — the lid on API spend. Visitor conversations and agent sessions count together.', '20', placeholder: 'count')
            ->option('source', 'Whose to analyze: human (conversations visitors had with the store\'s assistant), agent (sessions of customers\' own AI agents) or both.', 'both')
            ->needs('conversations:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command reviews finished chat advisor conversations: one AI model call per conversation over the full transcript and tool trace, producing a compact lessons-learned text with the capability wishes judged in context. The review lands on the conversation row (visible in the admin journal and readable through the MCP <comment>chat-conversation</comment> entity) and in the cumulative <comment>custom_chatadvisor_lessons.log</comment> stream.

  <info>%command.full_name%</info>
  <info>%command.full_name% --idle-minutes=60 --max=50</info>
  <info>%command.full_name% --source=agent --max=5</info>

<comment>--source</comment> picks whose are reviewed: <comment>human</comment> - the conversations visitors had with the store's assistant; <comment>agent</comment> - the sessions of customers' own AI agents (what was refused, where the agent went in circles, the feedback it gave and the problems it reported); <comment>both</comment> (default). An agent session is reviewed only when it has something to say - a refusal, a failure, a dead end, a report or feedback. Agent sessions need the API key only, not the store's own assistant to be switched on.

Run it from cron. A review that fails is tried again after a growing pause, three times at most; then it is given up (the admin journal shows which and why). A conversation is analyzed once; re-analysis happens only from the admin journal's detail page (the Re-analyze button).

Exit codes:
  <info>0</info>  ran, also when nothing was due, the assistant is not set up or another run is still going
  <info>1</info>  at least one review failed (the CBX error log has the details), or a mistyped option or a missing argument
  <info>2</info>  --source is not human, agent or both
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $asked = \strtolower(\trim($input->getText('source')));

        if (!\in_array($asked, ['both', 'human', 'agent'], true)) {
            $output->error('--source must be human, agent or both.');

            return self::WRONG_SOURCE;
        }

        // The conversations of visitors need the store's assistant to be on, those of agents the key only
        $source = ConfigboxAgentJournalHelper::resolveAnalysisSource($asked);

        if ($source === null) {
            $output->warning('The chat advisor is not configured on this site (its settings are in the back office, under AI) - nothing to do.');

            return self::DONE;
        }

        if ($source !== $asked) {
            $output->note('The store\'s own assistant is switched off, so only agent sessions are reviewed.');
        }

        $result = ConfigboxChatAdvisorHelper::analyzeIdleConversations($input->getCount('idle-minutes'), $input->getCount('max', 1), null, $source);

        // One run at a time: a run that finds another one at work does nothing
        if (($result['skipped'] ?? null) === 'running') {
            $output->note('Another analysis run is still going - this one did nothing.');

            return self::DONE;
        }

        if ($result['analyzed'] !== []) {
            $output->success('Analyzed: ' . \implode(', ', $result['analyzed']));
        } elseif ($result['failed'] === []) {
            $output->success('No idle, unanalyzed conversations due.');
        }

        if ($result['failed'] !== []) {
            $output->error('Failed: ' . \implode(', ', $result['failed']) . ' (details in the CBX error log)');

            return self::FAILED;
        }

        return self::DONE;
    }
}
