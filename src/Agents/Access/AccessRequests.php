<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use ConfigboxAgentAccessMail;
use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * A person asks for the permission to use AI agents, and somebody decides.
 *
 * A request can be sent while the account's cascade says "on request" and no agent may act for it. An account
 * has one waiting request at most: asking again changes it. Approving sets the account's own level to Always
 * allowed; declining leaves it, and the person can ask again.
 *
 * Both tell the store's observers and webhooks (agent_request.created, agent_request.decided), write the
 * agent activity and send the mails of ConfigboxAgentAccessMail.
 */
class AccessRequests
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public function __construct(
        protected Database $database,
        protected AgentGate $gate,
        protected AccessRequestRecords $requests,
        protected AccountUseChanges $useChanges,
        protected AgentActivity $activity,
        protected WebhookEmitter $emitter
    ) {
    }

    /**
     * @return array<string, string> What a person can say they want the agent for => label
     */
    #[LegacyName('ConfigboxAgentAccess::getIntents')]
    public function getIntents(): array
    {
        return [
            'read' => KText::_('AGENT_REQUEST_INTENT_READ', 'Look up products and prices'),
            'quotes' => KText::_('AGENT_REQUEST_INTENT_QUOTES', 'Configure products and prepare quotes'),
            'orders' => KText::_('AGENT_REQUEST_INTENT_ORDERS', 'Also place orders'),
        ];
    }

    /**
     * Sends the account's request, or changes the one that waits.
     *
     * @param array<array-key, mixed> $fields purpose (needed), intent (one of getIntents(), else read),
     *                                        company_name, software - as the form posted them
     * @return KenedoObject|null The request as AccessRequestRecords gives it
     * @throws KenedoValidationException When the account needs no request (agents may act for it), cannot
     *                                   send one (the store is off, or a level says no), or said no purpose
     */
    #[LegacyName('ConfigboxAgentAccess::fileRequest')]
    public function file(int $customerId, array $fields): ?KenedoObject
    {
        $state = $this->gate->getState($customerId);

        if ($state === 'enabled') {
            throw new KenedoValidationException(KText::_('AGENT_REQUEST_NOT_NEEDED', 'Your account can use AI agents already - there is nothing to request.'));
        }

        if ($state === 'off' || $state === 'blocked' || $state === 'not_allowed' || $state === 'company_denied') {
            throw new KenedoValidationException(KText::_('AGENT_REQUEST_NOT_POSSIBLE', 'A request cannot be sent for this account. Please contact us.'));
        }

        $posted = new Row($fields);
        $purpose = \trim($posted->string('purpose'));

        if ($purpose === '') {
            $message = KText::_('AGENT_REQUEST_PURPOSE_MISSING', 'Please tell us what you want to use the AI agent for.');

            throw new KenedoValidationException($message, [['field' => 'purpose', 'label' => 'purpose', 'message' => $message]]);
        }

        $intent = $posted->string('intent', 'read');
        $intent = \array_key_exists($intent, $this->getIntents()) ? $intent : 'read';

        $company = \trim($posted->string('company_name'));
        $software = \trim($posted->string('software'));
        $waiting = Row::of($this->requests->getLatestOf($customerId));

        $values = [
            'company' => ($company !== '') ? \mb_substr($company, 0, 255) : null,
            'software' => ($software !== '') ? \mb_substr($software, 0, 255) : null,
            'purpose' => \mb_substr($purpose, 0, 4000),
            'intent' => $intent,
            'lang' => (string) KText::getLanguageTag(),
            'now' => $this->getNow(),
        ];

        if ($waiting !== null && $waiting->raw('status') === self::PENDING) {
            $requestId = $waiting->int('id');
            $this->database->run(
                'UPDATE `#__cbx_agent_request` SET `company_name` = :company, `software` = :software, `purpose` = :purpose, `intent` = :intent, `language_tag` = :lang, `requested_at` = :now WHERE `id` = :id',
                $values + ['id' => $requestId]
            );
        } else {
            $requestId = $this->database->insert(
                "INSERT INTO `#__cbx_agent_request` (`cb_user_id`, `company_name`, `software`, `purpose`, `intent`, `status`, `language_tag`, `requested_at`)
                VALUES (:user, :company, :software, :purpose, :intent, 'pending', :lang, :now)",
                $values + ['user' => $customerId]
            );
        }

        $request = $this->requests->get($requestId);

        $this->activity->logEvent('agent_use_requested', 0, $customerId);

        $this->tellAboutRequest($request);
        $this->emit(WebhookEvents::AGENT_REQUEST_CREATED, $requestId, [], [], 'created');

        return $request;
    }

    /**
     * Decides a request that waits. Only one decision gets through: a second one, and a decision of a request
     * that does not wait any more, is refused.
     *
     * @param bool $approve True sets the account's own level to Always allowed
     * @param string $note What the person is told with the decision
     * @param int $byUserId The back-office user who decides
     * @return KenedoObject|null The request after the decision
     * @throws KenedoValidationException When the request is not there or does not wait any more
     */
    #[LegacyName('ConfigboxAgentAccess::decideRequest')]
    public function decide(int $requestId, bool $approve, string $note = '', int $byUserId = 0): ?KenedoObject
    {
        $request = Row::of($this->requests->get($requestId));

        if ($request === null || $request->raw('status') !== self::PENDING) {
            throw new KenedoValidationException(KText::_('AGENT_REQUEST_NOT_PENDING', 'This request is not waiting for a decision any more.'));
        }

        $now = $this->getNow();
        $note = \trim($note);
        $customerId = $request->int('cb_user_id');

        $decided = $this->database->run(
            "UPDATE `#__cbx_agent_request` SET `status` = :status, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user WHERE `id` = :id AND `status` = 'pending'",
            [
                'status' => $approve ? self::APPROVED : self::REJECTED,
                'note' => ($note !== '') ? \mb_substr($note, 0, 2000) : null,
                'now' => $now,
                'user' => $byUserId,
                'id' => $requestId,
            ]
        );

        if ($decided !== 1) {
            throw new KenedoValidationException(KText::_('AGENT_REQUEST_NOT_PENDING', 'This request is not waiting for a decision any more.'));
        }

        if ($approve) {
            // The person's own level says yes from now on - which notes the approval in the agent activity
            $this->useChanges->set($customerId, AccountUses::USE_ENABLED);
        } else {
            $this->activity->logEvent('agent_use_rejected', 0, $customerId);
        }

        $decidedRequest = $this->requests->get($requestId);

        $this->tellAboutDecision($decidedRequest);
        $this->emit(WebhookEvents::AGENT_REQUEST_DECIDED, $requestId, ['status' => [self::PENDING, (string) Row::of($decidedRequest)?->string('status')]], ['approved' => $approve], $now);

        KLog::log('Request ' . $requestId . ' for AI agent use of customer ' . $customerId . ' was ' . ($approve ? 'approved' : 'declined') . ' by back-office user ' . $byUserId . '.', 'debug');

        return $decidedRequest;
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }

    /**
     * Tells whoever decides that a request came in, and the person that it was received.
     */
    protected function tellAboutRequest(?KenedoObject $request): void
    {
        ConfigboxAgentAccessMail::notifyStoreOfRequest($request);
        ConfigboxAgentAccessMail::confirmRequest($request);
    }

    /**
     * Tells the person what was decided.
     */
    protected function tellAboutDecision(?KenedoObject $request): void
    {
        ConfigboxAgentAccessMail::sendDecision($request);
    }

    /**
     * Tells the store's observers (onConfigboxCommerceEvent) and its webhooks.
     *
     * @param array<string, array{0: mixed, 1: mixed}> $changes Field => [before, after]
     * @param array<string, mixed> $context
     * @param string $keyPart Makes the delivery's key: one per event of the record
     */
    protected function emit(string $event, int $requestId, array $changes, array $context, string $keyPart): void
    {
        $this->emitter->emit($event, $requestId, $changes, $context, $keyPart);
    }
}
