<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Journal;

use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Session\Session;
use stdClass;

/**
 * The journal's conversation of a turn: finds the one the panel refers to, binds it, or starts a new one.
 *
 * The panel echoes the reference it was handed; the server stays authoritative. A reference that does not exist
 * or belongs to ANOTHER cart position (a stale echo, or someone pasting a foreign id) starts a fresh conversation
 * rather than appending to the wrong record.
 *
 * ONE CONVERSATION FROM THE PRODUCT FINDER TO THE CART. The panel carries its transcript from the finder onto the
 * configurator it hands over to, and the journal's row follows: a row the finder started - bound to nothing,
 * position 0 - is BOUND to the first configuration it reaches, and a turn made back on the finder keeps appending
 * to the row it belongs to. What still starts a fresh row is a reference bound to one configuration arriving with
 * another.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Journal\Conversations`.
 */
class Conversations
{
    /** The session's list of the conversations it started for a visitor without a customer record */
    public const STARTED_KEY = 'chatadvisor_started';

    protected const TABLE = '#__cbx_chat_conversations';

    protected const SESSION_CONTEXT = 'com_configbox';

    public function __construct(
        protected Database $database,
        protected Session $session,
        protected RequestCustomer $requestCustomer,
        protected JournalWriter $writer
    ) {
    }

    /**
     * @param string               $reference As echoed by the panel, or ''
     * @param array<array-key, mixed> $settings  The assistant's settings (persona, model)
     * @param string               $surface   Which panel sent the message
     * @return object The conversation's row (id, reference and the counters); every value of a row that was
     *                found is a text, as the database gives it
     * @throws \Rovexo\CbxCore\Framework\Database\DatabaseException When the row cannot be stored
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::resolveConversation')]
    public function resolve(string $reference, int $cartPositionId, int $productId, string $pageUrl, array $settings, string $surface = 'configurator'): object
    {
        $reference = \strtoupper(\trim($reference));

        if ($reference !== '' && \preg_match('/^CADV-[A-Z0-9-]{4,28}$/', $reference)) {
            $row = $this->database->getRow('SELECT * FROM `' . self::TABLE . '` WHERE `reference` = :reference', ['reference' => $reference]);
            $found = ($row !== null) ? (object) $row : null;

            if ($found && TraceValues::int($found->cart_position_id ?? null) === $cartPositionId) {
                return $found;
            }

            // The finder's turns carry no position, whatever the row is bound to by now
            if ($found && $surface === 'productlist') {
                return $found;
            }

            // A row the finder started reaches its first configuration: bind it. The reference alone is public,
            // and a row must not be re-pointed at someone else's configuration by echoing it. In the finder most
            // visitors have no customer record yet - they get one with their first configuration. Such a row
            // names nobody, so it is bound only in the session it was started in.
            $userId = $this->requestCustomer->getId();

            if ($found && TraceValues::int($found->cart_position_id ?? null) === 0 && $cartPositionId) {
                $foundUserId = TraceValues::int($found->user_id ?? null);
                $foundId = TraceValues::int($found->id ?? null);

                if (($userId && $foundUserId === $userId) || ($foundUserId === 0 && $this->isStartedHere($foundId))) {
                    $found->user_id = $userId;
                    $found->cart_position_id = $cartPositionId;
                    $found->product_id = $productId;
                    $found->page_url = \substr($pageUrl, 0, 1024);
                    $found->updated_at = $this->now();

                    $this->database->run(
                        'UPDATE `' . self::TABLE . '` SET `cart_position_id` = :positionId, `product_id` = :productId, `user_id` = :userId, `page_url` = :pageUrl, `updated_at` = :updatedAt WHERE `id` = :id',
                        ['positionId' => $cartPositionId, 'productId' => $productId, 'userId' => $userId, 'pageUrl' => $found->page_url, 'updatedAt' => $found->updated_at, 'id' => $foundId]
                    );

                    return $found;
                }
            }
        }

        // A new conversation. The reference doubles as the PUBLIC id other logs point at: sortable by time,
        // unambiguous, and short enough to read out loud.
        $row = new stdClass();
        $row->reference = $this->newReference();
        $row->product_id = $productId;
        $row->cart_position_id = $cartPositionId;
        $row->user_id = $this->requestCustomer->getId();
        $row->page_url = \substr($pageUrl, 0, 1024);
        $row->persona = $settings['persona'] ?? null;
        $row->model = $settings['model'] ?? null;
        $row->created_at = $this->now();
        $row->updated_at = $this->now();

        // Asked in the cart: the line is in it already
        if ($surface === 'cart' && $cartPositionId) {
            $row->in_cart_at = $row->created_at;
        }

        $id = $this->writer->insert(self::TABLE, \get_object_vars($row));

        if ($id) {
            $row->id = $id;
        }

        if ($row->user_id === 0) {
            $started = TraceValues::items($this->session->get(static::STARTED_KEY, [], self::SESSION_CONTEXT));
            $started[] = $id;
            $this->session->set(static::STARTED_KEY, \array_slice($started, -20), self::SESSION_CONTEXT);
        }

        return $row;
    }

    /**
     * @return bool Whether the conversation began in this session, by a visitor without a customer record
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::isStartedHere')]
    public function isStartedHere(int $conversationId): bool
    {
        return \in_array($conversationId, TraceValues::items($this->session->get(static::STARTED_KEY, [], self::SESSION_CONTEXT)), true);
    }

    /**
     * @return string A new reference: CADV-, the time in base 36, four random characters
     */
    protected function newReference(): string
    {
        return 'CADV-' . \strtoupper(\base_convert((string) \time(), 10, 36)) . '-' . \strtoupper(\substr(\bin2hex(\random_bytes(3)), 0, 4));
    }

    /**
     * @return string Now in UTC, as the journal's tables keep times
     */
    protected function now(): string
    {
        return \gmdate('Y-m-d H:i:s');
    }
}
