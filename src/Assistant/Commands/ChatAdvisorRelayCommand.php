<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Commands;

use ConfigboxChatVendorRelayHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRunner;

/**
 * Sends the recommendations meant for the software's vendor.
 */
class ChatAdvisorRelayCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:chatadvisor:relay', 'Send the vendor recommendations that are new or changed to the software vendor')
            ->flag('dry-run', 'Collect and print the envelope as JSON without sending anything or stamping relayed_at.')
            ->needs('conversations:manage')
            ->withAddon('ai')
            ->help(<<<'HELP'
The <info>%command.name%</info> command sends every vendor recommendation that is new or changed since its last transmission to the endpoint configured in the AI settings (<comment>ai_vendor_relay_url</comment>). The scheduled analysis sweep does this automatically when <comment>ai_vendor_relay</comment> is on; run it by hand after flipping the setting, or to see what WOULD be sent:

  <info>%command.full_name% --dry-run</info>

Dry-run prints the exact versioned envelope (schemaVersion, install identity - a licence-key HASH, never the key - and the recommendations with their evidence quotes) without sending or stamping. It works even while the relay setting is off, so an operator can inspect the payload before opting in.

The visitors' own words are a separate switch (<comment>ai_vendor_relay_verbatim</comment>, on by default). With it off every evidence <comment>quote</comment> goes out null and the rest of the recommendation is unchanged; dry-run says which way it is set, because a nulled quote and an evidence entry that never had one look identical in the JSON.

Each attempt is recorded per recommendation in <comment>#__cbx_chat_recommendation_relays</comment> - status, attempt count, last error, whether the quotes went. A failed batch stays due and is retried; this command warns when anything is sitting on a failed last attempt.

Where the website system does not tell a command the store's address, pass it with the global <info>--live-site=https://www.example.com</info> (on Joomla a real <comment>$live_site</comment> in configuration.php does as well), on WordPress with <info>--url</info>. The store's identity at the hub is made from its address, and the console's placeholder address would make it another store there.

Exit codes:
  <info>0</info>  sent, nothing was due, the relay is off, a --dry-run, or the endpoint asked to wait
  <info>1</info>  the endpoint refused the batch or could not be reached (it is retried on the next run), or a mistyped option or a missing argument
  <info>2</info>  AI agents, procurement and API is not part of the CBX licence (one stderr line addon_required: ai)
HELP);
    }

    public function __construct(protected JobRunner $jobs)
    {
    }

    public function run(Input $input, Output $output): int
    {
        if ($input->isOn('dry-run')) {
            return $this->show($output);
        }

        if (!ConfigboxChatVendorRelayHelper::isEnabled()) {
            $output->warning('The vendor relay is off (AI settings: "Send vendor recommendations to the software vendor"). Use --dry-run to preview the payload anyway.');

            return self::DONE;
        }

        // Through the jobs, which record the run
        /** @var array{due: int, sent: int, rejected: int, error: string|null, deferredUntil: string|null} $result */
        $result = $this->jobs->runVendorRelay();

        if ($result['due'] === 0) {
            $this->sayNothingDue($output);

            return self::DONE;
        }

        if ($result['deferredUntil'] !== null) {
            $output->note('Waiting: the vendor\'s endpoint was busy or unreachable on the last attempt. The next attempt is after '
                . $result['deferredUntil'] . ' (UTC); ' . $result['due'] . ' recommendation(s) are due.');

            return self::DONE;
        }

        if ($result['error'] !== null) {
            if ($result['sent'] > 0) {
                $output->note($result['sent'] . ' recommendation(s) were delivered before the failure.');
            }

            $output->error('Relay failed: ' . $result['error']);

            return self::FAILED;
        }

        $output->success('Relayed ' . $result['sent'] . ' recommendation(s)'
            . (ConfigboxChatVendorRelayHelper::sendsVerbatim() ? ' with' : ' without') . ' the visitor quotes.');
        $this->sayWhatIsLeft($result['rejected'], $output);

        return self::DONE;
    }

    protected function show(Output $output): int
    {
        $result = ConfigboxChatVendorRelayHelper::relayPending(true);

        if ($result['due'] === 0 || $result['payload'] === null) {
            $this->sayNothingDue($output);

            return self::DONE;
        }

        $output->data(\json_encode($result['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $inFirst = \count($result['payload']['recommendations']);
        $output->note($result['due'] . ' recommendation(s) due'
            . (($inFirst < $result['due']) ? '; above is the first request (' . $inFirst . ' of them) - the rest go in further requests of the same run' : '')
            . '. Nothing was sent, nothing was stamped.');
        // The JSON does not tell a quote that was taken out from one that never was
        $output->note(ConfigboxChatVendorRelayHelper::sendsVerbatim()
            ? 'Visitor quotes ARE included ("Include the visitor quotes" is on).'
            : 'Visitor quotes are stripped - every evidence quote above is null.');

        return self::DONE;
    }

    protected function sayNothingDue(Output $output): void
    {
        $output->success('Nothing due - every vendor recommendation is already relayed and unchanged.');
    }

    /**
     * That the run worked does not say that nothing is stuck: also from runs before this one.
     */
    protected function sayWhatIsLeft(int $rejected, Output $output): void
    {
        if ($rejected > 0) {
            $output->warning($rejected . ' recommendation(s) were refused by the vendor\'s endpoint. They are logged with the reason and not sent again until they change.');
        }

        $left = (int) ConfigboxChatVendorRelayHelper::countDue();

        if ($left > 0) {
            $output->note($left . ' recommendation(s) still due - a run sends at most a few requests; the next run continues.');
        }

        $failed = (int) ConfigboxChatVendorRelayHelper::countFailed();

        if ($failed > 0) {
            $output->warning($failed . ' recommendation(s) are on a failed last attempt. They stay due and are retried on the next run.');
        }
    }
}
