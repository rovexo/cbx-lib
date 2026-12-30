<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Confirmations;

use Rovexo\CbxCore\Api\Tokens\TokenScopes;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;

/**
 * The calls the back-office assistant asks about first: it deletes nothing and changes no order, payment or
 * customer for somebody who is not a full administrator until they said yes. The first call is kept in the
 * journal of the conversation and does nothing; the same call runs once the person has written again.
 *
 * A store that wants other calls asked about replaces this class with
 * `CbxCustom\Assistant\BackOffice\Confirmations\ConfirmedCalls` and its needsConfirmation().
 */
class ConfirmedCalls
{
    /** The outcomes of a journal row: the call waits for the person's yes, and it ran after it */
    public const WAITING = 'waits_for_yes';
    public const CONFIRMED = 'confirmed';

    /** Areas of which every change is asked about */
    protected const AREAS = [TokenScopes::AREA_QUOTES, TokenScopes::AREA_ORDERS, TokenScopes::AREA_PAYMENTS, TokenScopes::AREA_CUSTOMERS];

    /** Hours a question stays open */
    protected const HOURS = 24;

    public function __construct(protected Database $database, protected BackOfficeUsers $backOfficeUsers)
    {
    }

    /**
     * Whether this person is asked before the assistant makes such changes for them.
     */
    public function isAsked(int $backOfficeUserId): bool
    {
        return $this->backOfficeUsers->getBackOfficeAccessLevel($backOfficeUserId) !== 'full';
    }

    /**
     * Whether a call deletes something, or changes an order, a payment or a customer.
     *
     * @param array<array-key, mixed> $input The call's arguments
     * @param array<string, mixed> $annotations The tool's MCP annotations
     * @param list<string> $areas The areas the call works in: of the tool's scope and of the record it names
     */
    public function needsConfirmation(string $tool, array $input, array $annotations, array $areas): bool
    {
        if (!empty($annotations['readOnlyHint']) || !empty($input['dry_run'])) {
            return false;
        }

        if (\array_intersect(static::AREAS, $areas) !== []) {
            return true;
        }

        return match ($tool) {
            // Declared destructive for what they can do at worst
            'cbx_import_product_package' => ($input['mode'] ?? '') === 'exact',
            'cbx_change_recommendation' => ($input['change'] ?? '') === 'delete',
            'cbx_translation_switch' => false,
            default => !empty($annotations['destructiveHint']),
        };
    }

    /**
     * The question this call was put to the person with, when they have answered since.
     *
     * @param int $turnId The turn that is running
     * @param bool $withinTurn Whether a question of the same turn counts: for an app of the person's own, which has no
     *                         turns and asks the person in its own window
     * @return int The journal row, 0 when the person was not asked yet
     */
    public function findAnswered(int $conversationId, int $turnId, string $tool, string $fingerprint, bool $withinTurn = false): int
    {
        return (int) $this->database->getValue(
            'SELECT `id` FROM `#__cbx_chat_events`
            WHERE `conversation_id` = :conversation AND `tool_name` = :tool AND `outcome` = :waiting AND `selection` = :fingerprint
                AND `turn_id` ' . ($withinTurn ? '<=' : '<') . ' :turn AND `created_at` >= :since
            ORDER BY `id` DESC LIMIT 1',
            [
                'conversation' => $conversationId,
                'tool' => $tool,
                'waiting' => self::WAITING,
                'fingerprint' => $fingerprint,
                'turn' => $turnId,
                'since' => \gmdate('Y-m-d H:i:s', $this->getNow() - static::HOURS * 3600),
            ]
        );
    }

    /**
     * A yes is for one call: the question is closed, and the next such call is asked about again.
     */
    public function close(int $conversationId, string $tool, string $fingerprint): void
    {
        $this->database->run(
            'UPDATE `#__cbx_chat_events` SET `outcome` = :confirmed
            WHERE `conversation_id` = :conversation AND `tool_name` = :tool AND `outcome` = :waiting AND `selection` = :fingerprint',
            ['confirmed' => self::CONFIRMED, 'conversation' => $conversationId, 'tool' => $tool, 'waiting' => self::WAITING, 'fingerprint' => $fingerprint]
        );
    }

    /**
     * What makes two calls the same: the tool and its arguments, in whatever order they come.
     *
     * @param array<array-key, mixed> $input
     */
    public function getFingerprint(string $tool, array $input): string
    {
        return \hash('sha256', $tool . "\n" . \json_encode($this->sort($input), \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * What the assistant reads instead of a result.
     */
    public function getAnswer(bool $withinTurn = false): string
    {
        return 'NOT DONE YET: this deletes something or changes an order, a payment or a customer, and the person you work for confirms that first. '
            . 'Tell them in one or two sentences exactly what will happen and to which record, ask for their yes, and stop there. '
            . ($withinTurn ? 'Once they said yes, make the same call with the same arguments again: it runs then. ' : 'When they answered yes in their next message, make the same call with the same arguments again: it runs then. ')
            . 'When they say no, leave it. Several such calls: make them all now, and ask once for all of them.';
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    protected function sort(array $values): array
    {
        if (!\array_is_list($values)) {
            \ksort($values, \SORT_STRING);
        }

        foreach ($values as $key => $value) {
            if (\is_array($value)) {
                $values[$key] = $this->sort($value);
            }
        }

        return $values;
    }

    protected function getNow(): int
    {
        return \time();
    }
}
