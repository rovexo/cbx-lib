<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Replies;

use KText;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Reply checks that hold what the reply says about changes against the configuration: a sentence that claims a
 * change the configuration does not have goes (and a correction says what the question holds), and a question
 * that offers what the turn already did goes.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Replies\ChangeClaimChecks`.
 */
class ChangeClaimChecks
{
    public function __construct(protected AnswerMatchers $matchers, protected ReplyWords $words)
    {
    }

    /**
     * @param string                  $text  The reply
     * @param array<array-key, mixed> $after Question id => its selection after the turn
     * @return string The reply without the claims of changes that are not there; as it was when nothing would
     *                be left
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::checkChangeClaims')]
    public function check(string $text, int $productId, array $after): string
    {
        $claim = '/(?<!\p{L})(?:hinzugefügt|eingestellt|ausgewählt|gewählt|gesetzt|gewechselt|umgestellt|geändert|aktiviert|übernommen|ergänzt|eingebaut|added|selected|switched|changed|chosen|set (?:to|it|the|up|for)|now has|now comes with|ist jetzt|sind jetzt|hat jetzt|jetzt mit)(?!\p{L})/iu';
        $notAClaim = '/(?<!\p{L})(?:nicht|kein|keine|keinen|not|no longer|never|nie|without|ohne|statt|anstatt|anstelle|instead|bleibt|bleiben|stays|remains|weiterhin|oder|or|entweder|either)(?!\p{L})|n\'t(?!\p{L})/iu';

        if (!\preg_match($claim, $text)) {
            return $text;
        }

        $matchers = $this->matchers->get($productId);

        if (!$matchers) {
            return $text;
        }

        $titles = [];

        foreach ($matchers as $matcher) {
            $titles[$matcher['answerId']] = $matcher['title'];
        }

        $lines = \explode("\n", $text);

        foreach ($lines as $l => $line) {
            $sentences = $this->words->splitSentences($line);

            foreach ($sentences as $s => $sentence) {
                if (!\preg_match($claim, $sentence) || \preg_match($notAClaim, $sentence) || \preg_match('/\?\s*$/u', $sentence)) {
                    continue;
                }

                $plain = $this->words->withPlainNumbers($sentence);
                $wrong = [];

                foreach ($matchers as $matcher) {
                    if (!$this->words->namesWord($plain, $matcher['words'])) {
                        continue;
                    }

                    $now = $after[$matcher['questionId']] ?? '';

                    if ($now !== (string) $matcher['answerId']) {
                        $wrong[$matcher['questionId']] = $matcher;
                    }
                }

                if (!$wrong) {
                    continue;
                }

                $corrections = [];

                foreach ($wrong as $questionId => $matcher) {
                    $now = isset($after[$questionId]) ? TraceValues::int($after[$questionId]) : 0;

                    if ($now && isset($titles[$now])) {
                        $corrections[] = \sprintf(TraceValues::text(KText::_('CHATADVISOR_CLAIM_STAYS', '%1$s stays %2$s.')), $matcher['questionTitle'], $titles[$now]);
                    }
                }

                \preg_match('/^[ \t>]*(?:[-*][ \t]+|\d+\.[ \t]+)?/u', $sentence, $lead);
                $sentences[$s] = $corrections ? ($lead[0] ?? '') . \implode(' ', $corrections) : '';
            }

            $lines[$l] = \trim(\implode(' ', \array_filter($sentences, static fn (string $sentence): bool => \trim($sentence) !== '')));
        }

        $result = \trim((string) \preg_replace('/\n{3,}/', "\n\n", \implode("\n", $lines)));

        return ($result === '') ? $text : $result;
    }

    /**
     * @param string                  $text   The reply
     * @param array<array-key, mixed> $before Question id => its selection before the turn
     * @param array<array-key, mixed> $after  The same after it
     * @return string The reply without a question that offers what the turn already did
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::dropAskedAndDone')]
    public function dropAskedAndDone(string $text, int $productId, array $before, array $after): string
    {
        $asks = '/(?<!\p{L})(?:Soll ich|Sollen wir|Darf ich|Möchten Sie,? dass ich|Wollen Sie,? dass ich|Wünschen Sie,? dass ich|Shall I|Should I|May I|Do you want me to|Would you like me to|Shall we|Should we)(?!\p{L})/iu';

        if (!\preg_match($asks, $text)) {
            return $text;
        }

        $changed = [];

        foreach ($after as $questionId => $selection) {
            if (!isset($before[$questionId]) || $before[$questionId] !== $selection) {
                $changed[$questionId] = $selection;
            }
        }

        if (!$changed) {
            return $text;
        }

        $matchers = \array_filter(
            $this->matchers->get($productId),
            static fn (array $matcher): bool => isset($changed[$matcher['questionId']]) && $changed[$matcher['questionId']] === (string) $matcher['answerId']
        );

        if (!$matchers) {
            return $text;
        }

        $lines = \explode("\n", $text);

        foreach ($lines as $l => $line) {
            $sentences = $this->words->splitSentences($line);

            foreach ($sentences as $s => $sentence) {
                if (!\preg_match('/\?\s*$/u', $sentence) || !\preg_match($asks, $sentence)) {
                    continue;
                }

                $plain = $this->words->withPlainNumbers($sentence);

                foreach ($matchers as $matcher) {
                    if ($this->words->namesWord($plain, $matcher['words'])) {
                        $sentences[$s] = '';

                        break;
                    }
                }
            }

            $lines[$l] = \trim(\implode(' ', \array_filter($sentences, static fn (string $sentence): bool => \trim($sentence) !== '')));
        }

        $result = \trim((string) \preg_replace('/\n{3,}/', "\n\n", \implode("\n", $lines)));

        return ($result === '') ? $text : $result;
    }
}
