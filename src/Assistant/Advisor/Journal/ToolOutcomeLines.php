<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Journal;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * One short line that says how a tool call ended, for the journal and the diagnostic log.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Journal\ToolOutcomeLines`.
 */
class ToolOutcomeLines
{
    /**
     * @param string               $name   The tool's name
     * @param array<array-key, mixed> $result What the tool returned
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::summarizeToolResult')]
    public function summarize(string $name, array $result): string
    {
        // Not empty, rather than set: the information readers answer with the full shape every time - ok, text
        // AND an `error` that is '' on success - so "set" called every successful read an error
        if (!empty($result['error'])) {
            return 'ERROR: ' . TraceValues::text($result['error']);
        }

        if ($name === 'set_selection') {
            if (!empty($result['sizeCheck'])) {
                return 'not the size named: ' . TraceValues::text(TraceValues::at($result, 'sizeCheck', 'visitorSaid')) . ', nearest ' . TraceValues::text(TraceValues::at($result, 'sizeCheck', 'nearest', 'title'));
            }

            if (!empty($result['notNeeded'])) {
                return 'not needed: ' . TraceValues::text(TraceValues::at($result, 'notNeeded', 0, 'rule')) . ' is met by ' . TraceValues::text(TraceValues::at($result, 'notNeeded', 0, 'metBy'));
            }

            if (!empty($result['accepted'])) {
                return 'accepted -> "' . TraceValues::text(TraceValues::at($result, 'question', 'outputValue')) . '"';
            }

            if (!empty($result['needsConfirmation'])) {
                return 'needs confirmation';
            }

            return 'refused' . (isset($result['code']) ? ' (' . TraceValues::text($result['code']) . ')' : '') . (isset($result['detail']) ? ': ' . TraceValues::text($result['detail']) : '');
        }

        if ($name === 'add_to_cart') {
            return !empty($result['success']) ? 'in the cart' : 'refused: ' . (isset($result['error']) ? TraceValues::text($result['error']) : '?');
        }

        // The cart tools answer with the task's own data on success and its problem fields on a refusal, so the
        // one thing worth saying is which it was - and, for the removal, that the visitor is being asked
        if ($name === 'list_cart_lines') {
            return isset($result['count']) ? TraceValues::text($result['count']) . ' line(s)' : 'read';
        }

        if ($name === 'ask_which_cart_line') {
            return !empty($result['ok']) ? $this->countOf($result['choices'] ?? null) . ' lines offered' : 'not offered: ' . (isset($result['error']) ? TraceValues::text($result['error']) : '?');
        }

        if ($name === 'set_cart_quantity' || $name === 'remove_cart_line' || $name === 'copy_cart_line' || $name === 'edit_configuration') {
            if (!empty($result['needsLineChoice'])) {
                return 'ambiguous - asked which line';
            }

            if (!empty($result['needsConfirmation'])) {
                return 'asking the visitor first';
            }

            if (isset($result['code'])) {
                return 'refused (' . TraceValues::text($result['code']) . ')' . (isset($result['detail']) ? ': ' . TraceValues::text($result['detail']) : '');
            }

            if ($name === 'set_cart_quantity') {
                return 'quantity now ' . (isset($result['quantity']) ? TraceValues::text($result['quantity']) : '?');
            }

            if ($name === 'remove_cart_line') {
                return 'removed from the cart';
            }

            return isset($result['cartPositionId']) ? 'done -> position ' . TraceValues::text($result['cartPositionId']) : 'done';
        }

        if ($name === 'add_wishlist_item') {
            return 'noted';
        }

        if ($name === 'find_dealers') {
            return isset($result['dealers']) ? $this->countOf($result['dealers']) . ' partner(s)' . (empty($result['origin']) ? ', no place' : '') : 'read';
        }

        if ($name === 'contact_dealer') {
            return !empty($result['sent']) ? 'sent' : (!empty($result['needsConfirmation']) ? 'asking the visitor first' : 'not sent');
        }

        if ($name === 'show_page' || $name === 'scroll_to_question') {
            // Kept as it was: an error that is not empty was reported above, so this can only say "ERROR: "
            // with nothing after it (an `error` of '' or 0)
            return isset($result['error']) ? 'ERROR: ' . TraceValues::text($result['error']) : 'queued for the visitor\'s page';
        }

        return \substr((string) \json_encode($result, JSON_UNESCAPED_UNICODE), 0, 200);
    }

    /**
     * @return int How many entries a list has. What is no list is an Error, as counting it always was
     */
    protected function countOf(mixed $list): int
    {
        if (!\is_array($list) && !$list instanceof \Countable) {
            throw new \TypeError('count(): Argument #1 ($value) must be of type Countable|array, ' . \get_debug_type($list) . ' given');
        }

        return \count($list);
    }
}
