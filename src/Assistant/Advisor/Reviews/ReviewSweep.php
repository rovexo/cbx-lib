<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Reviews;

use Exception;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Journal\JournalRetention;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationReminders;
use Rovexo\CbxCore\Assistant\Recommendations\VendorReview;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Store\Licence\Addons;
use Throwable;

/**
 * The analysis sweep: deletes what the retention says, reviews what is due, folds the reviews into the backlog,
 * relays, and reminds the people working on the recommendations.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Reviews\ReviewSweep`.
 */
class ReviewSweep
{
    public function __construct(
        protected Database $database,
        protected AdvisorSettings $settings,
        protected Addons $addons,
        protected JournalRetention $retention,
        protected DueConversations $due,
        protected ConversationReviews $reviews,
        protected VendorReview $vendorReview,
        protected RecommendationReminders $reminders,
        protected ReviewNeighbours $neighbours
    ) {
    }

    /**
     * @param int         $max         The lid on reviews per run - conversations and agent sessions together
     * @param string|null $trigger     What started the run; null for what this request is
     * @param string      $source      Whose to review: both, human (visitor conversations only) or agent
     *                                 (sessions of customers' AI agents only)
     * @param bool        $withGivenUp Also reviews that failed and wait or were given up, after all others - only
     *                                 when a person asked for this run, never for a job or an AI agent: each is
     *                                 a paid request
     * @return array<string, mixed> analyzed, failed, pruned, skipped
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::analyzeIdleConversations')]
    public function run(int $idleMinutes = 30, int $max = 20, ?string $trigger = null, string $source = 'both', bool $withGivenUp = false): array
    {
        if ($trigger === null) {
            $trigger = $this->neighbours->getDefaultTrigger();
        }

        // ONE RUN AT A TIME. The scheduled job and somebody's click on "Read them now" would otherwise pick the
        // same due conversations and pay for each review twice.
        if (!$this->neighbours->acquireLock()) {
            return ['analyzed' => [], 'failed' => [], 'pruned' => 0, 'skipped' => 'running'];
        }

        // When it ran and how it ended - what the journal's status line reads
        $startedAt = \time();
        $this->neighbours->recordStart($trigger);

        $result = ['analyzed' => [], 'failed' => [], 'pruned' => 0];

        try {
            $result = $this->sweep($idleMinutes, $max, $source, $withGivenUp);
        } finally {
            $this->neighbours->recordFinish($trigger, $startedAt, $result);
            $this->neighbours->releaseLock();
        }

        // The people working on the recommendations - also when the analysis itself is switched off: vendor items
        // wait for review while the relay is off, and once a day the deadlines and the new ones are told.
        // A failure here does not fail the run, like everything after the lessons.
        try {
            $this->vendorReview->markDue();
            $this->reminders->send();
        } catch (Throwable $e) {
            KLog::log('Recommendation reminders failed after the analysis sweep: ' . $e->getMessage(), 'error');
        }

        return $result;
    }

    /**
     * The sweep itself - run() without the lock and the run record.
     *
     * @return array<string, mixed> analyzed (list of references), failed (the same), pruned, skipped (when it was)
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::sweepIdleConversations')]
    public function sweep(int $idleMinutes, int $max, string $source = 'both', bool $withGivenUp = false): array
    {
        $settings = $this->settings->get();
        $retentionDays = $settings['retentionDays'] ?? null;

        // Pruning runs BEFORE the analysis and whether or not the analysis is on: retention is a promise about
        // visitor data, and an unrelated setting must not quietly suspend it.
        $pruned = $this->retention->prune(TraceValues::int($retentionDays));

        if ($pruned !== 0) {
            KLog::log('Chat journal retention: deleted ' . $pruned . ' conversation(s) older than ' . TraceValues::text($retentionDays) . ' days.', 'info');
        }

        // Without the `ai` add-on the sweep only keeps the retention promise above: no analysis, no requests
        if (!$this->addons->has(Addons::AI)) {
            return ['analyzed' => [], 'failed' => [], 'pruned' => $pruned, 'skipped' => 'not-in-licence'];
        }

        // The scheduled sweep can be switched off; the journal's own Analyze button stays either way
        if (empty($settings['autoAnalyze'])) {
            return ['analyzed' => [], 'failed' => [], 'pruned' => $pruned, 'skipped' => 'auto-analyze-off'];
        }

        $due = $this->database->getRows('
		SELECT `id`, `reference` FROM `#__cbx_chat_conversations`
		WHERE ' . $this->due->getCondition($idleMinutes, $source, $withGivenUp) . '
		ORDER BY ' . $this->neighbours->getOpenFailureCondition() . ' ASC, (`finding_count` > 0) DESC, `updated_at` ASC
		LIMIT ' . $max);

        $analyzed = [];
        $failed = [];
        $outages = 0;

        foreach ($due as $row) {
            $reference = TraceValues::text($row['reference'] ?? null);

            try {
                $this->reviews->analyze(TraceValues::int($row['id'] ?? null));
                $analyzed[] = $reference;
                $outages = 0;
            } catch (Exception $e) {
                KLog::log('Lessons-learned analysis failed for ' . $reference . ': ' . $e->getMessage(), 'error');
                $failed[] = $reference;

                // The provider is down or takes nothing from this store: the rest waits for the next run
                $outages = $this->neighbours->isOutage($e) ? $outages + 1 : 0;

                if ($outages >= 2) {
                    break;
                }
            }
        }

        // After the lessons: fold everything newly reviewed into the recommendation backlog. Its own failure must
        // not fail the sweep - what was not folded in is picked up by the next run.
        try {
            $this->neighbours->reconcile();
        } catch (Exception $e) {
            KLog::log('Backlog reconciliation failed after the analysis sweep: ' . $e->getMessage(), 'error');
        }

        // The day's usage snapshot - the store's own record of how much it is used, kept whatever the relay's
        // setting. A failure does not fail the sweep.
        try {
            $this->neighbours->snapshotUsage();
        } catch (Exception $e) {
            KLog::log('Usage snapshot failed after the analysis sweep: ' . $e->getMessage(), 'error');
        }

        // After the fold-in: relay the vendor items home, if the store agreed to. A down endpoint costs a log
        // line, and the next sweep offers again what is still unsent.
        if ($this->neighbours->relayIsEnabled()) {
            try {
                $this->neighbours->relayPending();
            } catch (Exception $e) {
                KLog::log('Vendor relay failed after the analysis sweep: ' . $e->getMessage(), 'error');
            }
        }

        return ['analyzed' => $analyzed, 'failed' => $failed, 'pruned' => $pruned];
    }
}
