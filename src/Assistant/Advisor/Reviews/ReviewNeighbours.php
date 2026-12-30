<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Reviews;

use ConfigboxAgentJournalHelper;
use ConfigboxAiProviderException;
use ConfigboxChatAnalysisScheduleHelper;
use ConfigboxChatOutreachHelper;
use ConfigboxChatReconcilerHelper;
use ConfigboxChatReviewAttemptsHelper;
use ConfigboxChatVendorRelayHelper;
use ConfigboxUsageStatsHelper;
use KenedoModel;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Throwable;

/**
 * What the reviews ask of classes that have not moved yet: the backlog's stakeholders, the agent sessions' journal,
 * the record of failed reviews, the run record and its lock, the journal's model, and what runs after a sweep.
 * Every one of these calls is here, so that the other review services need no stand-in to be tested.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Reviews\ReviewNeighbours`.
 */
class ReviewNeighbours
{
    /**
     * @return list<string> The stakeholders of the recommendation backlog, in their display order
     */
    public function getStakeholders(): array
    {
        return \array_map('strval', \array_keys(ConfigboxChatOutreachHelper::STAKEHOLDERS));
    }

    /**
     * @return string The persona of an AI agent's session
     */
    public function getAgentPersona(): string
    {
        return ConfigboxAgentJournalHelper::PERSONA;
    }

    /**
     * @param string $source both, human or agent
     * @return string SQL condition over the conversations' persona
     */
    public function getPersonaCondition(string $source): string
    {
        return TraceValues::text(ConfigboxAgentJournalHelper::getPersonaCondition($source));
    }

    public function getAgentPrompt(): string
    {
        return TraceValues::text(ConfigboxAgentJournalHelper::buildAnalysisSystemPrompt());
    }

    public function getAgentTranscript(object $session): string
    {
        return TraceValues::text(ConfigboxAgentJournalHelper::buildTranscript($session));
    }

    /**
     * @return object|null The conversation with its product's title, as the journal shows it
     */
    public function getConversation(int $conversationId): ?object
    {
        $model = KenedoModel::getModel('ConfigboxModelChatConversations');
        $conversation = \is_object($model) && \method_exists($model, 'getJournalConversation') ? $model->getJournalConversation($conversationId) : null;

        return \is_object($conversation) ? $conversation : null;
    }

    /**
     * @return int The output tokens of one review, the model's reasoning included
     */
    public function getMaxTokens(): int
    {
        return TraceValues::int(TraceValues::at(ConfigboxChatReviewAttemptsHelper::getLimits(), 'maxTokens'));
    }

    /**
     * @return string SQL condition: the conversation is not waiting after a failed review, and not given up
     */
    public function getMayTryCondition(): string
    {
        return TraceValues::text(ConfigboxChatReviewAttemptsHelper::getMayTryCondition());
    }

    /**
     * @return string SQL condition: a failure that counts
     */
    public function getOpenFailureCondition(): string
    {
        return TraceValues::text(ConfigboxChatReviewAttemptsHelper::getOpenFailureCondition());
    }

    /**
     * Keeps on the conversation that the paid request failed.
     */
    public function recordRequestFailure(int $conversationId, Throwable $failure): void
    {
        if ($failure instanceof ConfigboxAiProviderException) {
            ConfigboxChatReviewAttemptsHelper::recordFailure(
                $conversationId,
                $failure->isOutage() ? ConfigboxChatReviewAttemptsHelper::ERROR_OUTAGE : ConfigboxChatReviewAttemptsHelper::ERROR_PROVIDER,
                $failure->getReason()
            );

            return;
        }

        // An answer the gateway cannot read was charged all the same
        ConfigboxChatReviewAttemptsHelper::recordFailure($conversationId, ConfigboxChatReviewAttemptsHelper::ERROR_PROVIDER);
    }

    /**
     * Keeps on the conversation that the answer held no review.
     *
     * @param bool $cutOff The answer ran out of output tokens
     * @return string The reason, as a sentence
     */
    public function recordAnswerFailure(int $conversationId, bool $cutOff): string
    {
        $error = $cutOff ? ConfigboxChatReviewAttemptsHelper::ERROR_CUT_OFF : ConfigboxChatReviewAttemptsHelper::ERROR_EMPTY;
        ConfigboxChatReviewAttemptsHelper::recordFailure($conversationId, $error);

        return TraceValues::text(ConfigboxChatReviewAttemptsHelper::getReasonText($error));
    }

    /**
     * @return bool Whether the provider was down, or takes nothing from this store at the moment
     */
    public function isOutage(Throwable $failure): bool
    {
        return $failure instanceof ConfigboxAiProviderException && $failure->isOutage();
    }

    /**
     * @return string What kind of run this request makes
     */
    public function getDefaultTrigger(): string
    {
        return TraceValues::text(ConfigboxChatAnalysisScheduleHelper::getDefaultTrigger());
    }

    /**
     * @return bool false when another run holds the lock
     */
    public function acquireLock(): bool
    {
        return ConfigboxChatAnalysisScheduleHelper::acquireLock() == true;
    }

    public function releaseLock(): void
    {
        ConfigboxChatAnalysisScheduleHelper::releaseLock();
    }

    public function recordStart(string $trigger): void
    {
        ConfigboxChatAnalysisScheduleHelper::recordStart($trigger);
    }

    /**
     * @param array<string, mixed> $result As the sweep returns it
     */
    public function recordFinish(string $trigger, int $startedAt, array $result): void
    {
        ConfigboxChatAnalysisScheduleHelper::recordFinish($trigger, $startedAt, $result);
    }

    /**
     * Folds the new reviews into the recommendation backlog.
     */
    public function reconcile(): void
    {
        ConfigboxChatReconcilerHelper::reconcile();
    }

    /**
     * The day's usage snapshot.
     */
    public function snapshotUsage(): void
    {
        ConfigboxUsageStatsHelper::snapshotToday();
    }

    public function relayIsEnabled(): bool
    {
        return ConfigboxChatVendorRelayHelper::isEnabled() == true;
    }

    public function relayPending(): void
    {
        ConfigboxChatVendorRelayHelper::relayPending();
    }
}
