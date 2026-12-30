<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxDealerTools;
use ConfigboxPartnerLocator;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Journal\PendingQuestions;
use stdClass;

/**
 * The tools of the dealer locator: find_dealers, get_dealer, contact_dealer.
 *
 * A message to a sales partner goes out only after the visitor was asked about exactly that message, to that
 * partner, from that address, in an earlier turn.
 */
class DealerTools
{
    public function __construct(protected PendingQuestions $pendingQuestions)
    {
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function findDealers(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        if (!$this->isAvailable()) {
            return ['error' => 'This store does not run a dealer locator.'];
        }

        return $this->find($input);
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function getDealer(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        if (!$this->isAvailable()) {
            return ['error' => 'This store does not run a dealer locator.'];
        }

        return $this->get(isset($input['dealer_id']) ? Loose::int($input['dealer_id']) : 0);
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function contactDealer(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        if (!$this->isAvailable() || !$this->isContactEnabled()) {
            return ['sent' => false, 'error' => 'This store does not pass messages to its sales partners. Give the visitor the partner\'s phone number or website.'];
        }

        $dealerId = isset($input['dealer_id']) ? Loose::int($input['dealer_id']) : 0;

        // What the visitor agreed to is THIS message to THIS partner from THIS address: the
        // asking is recorded under all three, so a yes to one text does not send another.
        $fingerprint = $dealerId . ':' . \substr(\sha1(\mb_strtolower(\trim(isset($input['email']) ? Loose::text($input['email']) : ''))
            . "\n" . \trim(isset($input['name']) ? Loose::text($input['name']) : '')
            . "\n" . \trim(isset($input['message']) ? Loose::text($input['message']) : '')
            . "\n" . \trim(isset($input['phone']) ? Loose::text($input['phone']) : '')
            . "\n" . \trim(isset($input['postal_code']) ? Loose::text($input['postal_code']) : '')), 0, 20);

        $dealerConfirmed = false;

        if (!empty($input['confirmed'])) {
            if ($this->pendingQuestions->hasPendingActionConfirmation(Loose::int($turn->conversationId ?? null), 'contact_dealer', $fingerprint)) {
                $dealerConfirmed = true;
            } else {
                Collector::add(Collector::need($turn), 'droppedConfirmations', ['tool' => 'contact_dealer', 'selection' => $fingerprint]);
                KLog::log('Chat advisor tried to send a message to sales partner ' . $dealerId . ' the visitor was never asked about (or a changed one). The flag was dropped.', 'warning');
            }
        }

        if (!$dealerConfirmed) {
            $dealer = $this->get($dealerId);

            if (isset($dealer['error'])) {
                return ['sent' => false, 'error' => $dealer['error']];
            }

            $record = Loose::rows($dealer['dealer'] ?? null);
            $name = Loose::text($record['name'] ?? null);

            if (empty($record['canContact'])) {
                return ['sent' => false, 'error' => 'This sales partner cannot be sent a message through the store. Give the visitor its phone number or website instead.', 'dealer' => $dealer['dealer'] ?? null];
            }

            Collector::add(Collector::need($turn), 'actions', [
                'action' => 'contact_dealer',
                'selection' => $fingerprint,
                'accepted' => false,
                'outcome' => 'needs-confirmation',
                'reason' => 'Message to ' . $name,
            ]);

            return [
                'sent' => false,
                'needsConfirmation' => true,
                'dealer' => ['id' => $record['id'] ?? null, 'name' => $record['name'] ?? null],
                'note' => 'Nothing has been sent - THIS CALL IS THE ASKING. Show the visitor the message and the name and e-mail '
                    . 'address it goes out with, say it goes to ' . $name . ', who will answer them by e-mail, and ask whether to '
                    . 'send it. On their yes in their next message, call contact_dealer again with exactly the same fields and confirmed=true. '
                    . 'If they change anything, call without confirmed again. Nothing is broken - do not apologise for this.',
            ];
        }

        $sent = $this->contact($dealerId, $input);
        $sentTo = Loose::at($sent, 'dealer', 'name');

        Collector::add(Collector::need($turn), 'actions', [
            'action' => 'contact_dealer',
            'selection' => $fingerprint,
            'accepted' => !empty($sent['sent']),
            'outcome' => !empty($sent['sent']) ? 'sent' : 'refused',
            'reason' => ($sentTo !== null) ? 'Message to ' . Loose::text($sentTo) : '',
        ]);

        return $sent;
    }

    protected function isAvailable(): bool
    {
        return (bool) ConfigboxDealerTools::isAvailable();
    }

    protected function isContactEnabled(): bool
    {
        return (bool) ConfigboxPartnerLocator::contactEnabled();
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    protected function find(array $input): array
    {
        return ConfigboxDealerTools::find($input, 3);
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function get(int $dealerId): array
    {
        return ConfigboxDealerTools::get($dealerId);
    }

    /**
     * Sends the visitor's message to the sales partner (a mail).
     *
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    protected function contact(int $dealerId, array $input): array
    {
        return ConfigboxDealerTools::contact($dealerId, $input);
    }
}
