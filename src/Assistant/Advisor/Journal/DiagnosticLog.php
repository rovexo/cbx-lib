<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Journal;

use KLog;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * A turn as a block of text in the log file `custom_chatadvisor` (written when the store switched "journal to
 * file" on). A person reads it to understand what the assistant did and why; the one machine-readable part is
 * the line `selections made`, which is JSON.
 *
 * The block names the customer (name and e-mail address) when the visitor is one - as it always did.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Journal\DiagnosticLog`.
 */
class DiagnosticLog
{
    public const LOG = 'custom_chatadvisor';

    public function __construct(protected RequestCustomer $requestCustomer, protected Customers $customers)
    {
    }

    /**
     * @param array<array-key, mixed> $diag The turn's diagnostic record
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::writeDiagnosticLog')]
    public function write(array $diag): void
    {
        KLog::log(\implode("\n", $this->getLines($diag)), static::LOG);
    }

    /**
     * @param array<array-key, mixed> $diag
     * @return list<string> The block, line by line
     */
    public function getLines(array $diag): array
    {
        $userId = $this->requestCustomer->getId();
        // No id is the customer of the request, as it always was
        $user = $this->customers->get(($userId === 0) ? null : $userId, false);

        $userLine = 'user #' . $this->requestCustomer->getId();

        if ($user && !empty($user->billing_email)) {
            $userLine .= ' (' . \trim(TraceValues::text($user->billing_first_name ?? '') . ' ' . TraceValues::text($user->billing_last_name ?? '')) . ' <' . TraceValues::text($user->billing_email) . '>)';
        } elseif ($user && !empty($user->is_temporary)) {
            $userLine .= ' (anonymous visitor)';
        }

        $text = static fn (string $key): string => TraceValues::text($diag[$key] ?? null);

        $lines = [];
        $lines[] = \str_repeat('=', 100);
        $lines[] = $text('reference') . ' | product #' . $text('productId') . ' | position #' . $text('cartPositionId') . ' | ' . $userLine
            . ' | ' . $text('model') . ' (' . $text('persona') . ')'
            . ' | tokens in/out: ' . TraceValues::text(TraceValues::at($diag, 'usage', 'input')) . '/' . TraceValues::text(TraceValues::at($diag, 'usage', 'output'));

        if (($diag['pageUrl'] ?? null) !== '') {
            $lines[] = 'url: ' . $text('pageUrl');
        }

        $lines[] = 'selections before:';

        foreach (TraceValues::items($diag['selectionsBefore'] ?? null) as $line) {
            $lines[] = '    ' . TraceValues::text($line);
        }

        $lines[] = 'visitor: ' . $text('visitorMessage');

        foreach (TraceValues::items($diag['rounds'] ?? null) as $i => $round) {
            $number = TraceValues::int($i) + 1;
            $reasoning = TraceValues::at($round, 'reasoning');
            $tools = TraceValues::items(TraceValues::at($round, 'tools'));

            if ($reasoning !== '' && \count($tools)) {
                $lines[] = 'reasoning [' . $number . ']: ' . TraceValues::text($reasoning);
            }

            foreach ($tools as $tool) {
                $lines[] = 'tool [' . $number . ']: ' . TraceValues::text(TraceValues::at($tool, 'name')) . ' ' . \json_encode(TraceValues::items($tool)['input'] ?? null, JSON_UNESCAPED_UNICODE)
                    . ' -> ' . TraceValues::text(TraceValues::at($tool, 'outcome'));
            }
        }

        $lines[] = 'reply: ' . ((($diag['reply'] ?? null) !== '') ? $text('reply') : '(none)');

        if (($diag['error'] ?? null) !== '') {
            $lines[] = 'ERROR: ' . $text('error');
        }

        $lines[] = 'selections made: ' . \json_encode($diag['actions'] ?? null, JSON_UNESCAPED_UNICODE);

        if (($diag['selectionsAfter'] ?? null) !== ($diag['selectionsBefore'] ?? null)) {
            $lines[] = 'selections after:';

            foreach (TraceValues::items($diag['selectionsAfter'] ?? null) as $line) {
                $lines[] = '    ' . TraceValues::text($line);
            }
        } else {
            $lines[] = 'selections after: (unchanged)';
        }

        foreach (TraceValues::items($diag['droppedConfirmations'] ?? null) as $dropped) {
            $lines[] = 'CONFIRMATION FLAG DROPPED: question ' . TraceValues::text(TraceValues::at($dropped, 'questionId')) . ', selection "' . TraceValues::text(TraceValues::at($dropped, 'selection'))
                . '" - the visitor had not been asked.';
        }

        foreach (TraceValues::items($diag['wishes'] ?? null) as $wish) {
            $visitorRequest = TraceValues::items($wish)['visitorRequest'] ?? null;

            $lines[] = 'WISHLIST [' . TraceValues::text(TraceValues::at($wish, 'category')) . ']: ' . TraceValues::text(TraceValues::at($wish, 'title')) . ' — ' . TraceValues::text(TraceValues::at($wish, 'details'))
                . (($visitorRequest !== '') ? ' (visitor asked: "' . TraceValues::text($visitorRequest) . '")' : '');
        }

        return $lines;
    }
}
