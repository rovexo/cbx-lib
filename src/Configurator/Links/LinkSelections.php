<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

use ConfigboxConfiguration;
use ConfigboxConfiguratorApiHelper;
use ConfigboxQuestion;
use ConfigboxRulesHelper;

/**
 * Gives a new cart position the selections of a link, as far as they are possible now.
 *
 * A link is not signed, and the product may have changed since it was made. So nothing in it is trusted: every
 * selection is checked as if a customer made it at this moment. What no longer exists or no longer applies is left
 * out and named. Questions the link does not know (added since) start as they do in a new configuration.
 */
class LinkSelections
{
    public function __construct(protected ProductQuestions $questions)
    {
    }

    /**
     * Gives an empty position the selections of a link, and the starting answers of the questions the link does not
     * know.
     *
     * Whether a selection is possible depends on the others. So all of them stand in for real ones (simulated
     * selections) while each is checked, what fails is taken out, and the rest is checked again until nothing
     * fails any more.
     *
     * @param int $positionId The new position; the session points at it
     * @param array<int, string|null> $selections Question id => selection, null for a question left empty
     * @return list<int> The ids of the link's questions whose selection was left out, also of questions the product
     *                   no longer has
     */
    public function apply(int $positionId, int $productId, array $selections): array
    {
        $questionIds = $this->questions->getIdsOfProduct($productId);
        $candidates = [];
        $leftOut = [];

        foreach ($selections as $questionId => $selection) {
            if ($selection !== null && !isset($questionIds[$questionId])) {
                $leftOut[] = (int) $questionId;
            }
        }

        foreach ($questionIds as $questionId) {
            $question = $this->questions->get($questionId);

            if (!\array_key_exists($questionId, $selections)) {
                // A question the link does not know starts as in a new configuration
                if ($question->takesSelection() && $question->getInitialValue() !== null) {
                    $candidates[$questionId] = self::toText($question->getInitialValue());
                }
                continue;
            }

            if ($selections[$questionId] === null) {
                // The customer emptied it: it stays empty
                continue;
            }

            // The type makes the position's selection of what the link carries (an upload copies its file)
            $selection = $question->takesSelection() ? $question->getSelectionFromLink((string) $selections[$questionId], $positionId) : null;

            if ($selection === null || $selection === '') {
                $leftOut[] = $questionId;
            } else {
                $candidates[$questionId] = self::toText($selection);
            }
        }

        $configuration = ConfigboxConfiguration::getInstance($positionId);
        $configuration->addSimSelections($candidates);

        do {
            $allPossible = true;

            foreach ($candidates as $questionId => $selection) {
                $question = $this->questions->get($questionId);

                if ($this->isPossible($question, $selection)) {
                    continue;
                }

                $allPossible = false;
                unset($candidates[$questionId]);
                $configuration->unsetSimSelection($questionId);

                // A starting answer that is not possible is no loss to tell about
                if (isset($selections[$questionId])) {
                    $leftOut[] = $questionId;
                    // An upload's copy that was made for this position
                    $question->onSelectionDiscarded($selection, $positionId);
                }
            }
        } while (!$allPossible);

        foreach ($candidates as $questionId => $selection) {
            $configuration->setSelection($questionId, $selection);
        }

        $configuration->unsetSimSelections();

        foreach ($this->getAutoSelections() as $questionId => $selection) {
            $this->setAutoSelection($configuration, $questionId, $selection);
        }

        return $leftOut;
    }

    /**
     * Whether a customer could make this selection now. The checks of the runtime API's setSelection, in its
     * order: the question applies, the value is one the question takes, the answer can be selected, a number is a
     * number and within its limits, and the type itself accepts it.
     */
    protected function isPossible(ConfigboxQuestion $question, string $selection): bool
    {
        return $question->applies()
            && ConfigboxConfiguratorApiHelper::isSelectableValue($question, $selection)
            && ConfigboxConfiguratorApiHelper::isCurrentlySelectableAnswer($question, $selection) === true
            && ConfigboxConfiguratorApiHelper::valueMatchesInputRestriction($question, $selection)
            && ConfigboxConfiguratorApiHelper::valueIsWithinBounds($question, $selection) === true
            && $question->isValidValue($selection) === true;
    }

    /**
     * What the product's rules select by themselves for the configuration as it stands now (the position the
     * session points at).
     *
     * @return array<int, mixed> Question id => selection, as the rules give it (null takes a selection away)
     */
    protected function getAutoSelections(): array
    {
        $selections = [];
        $items = ConfigboxRulesHelper::getAutoSelectItems(true);

        foreach (\is_array($items) ? $items : [] as $questionId => $item) {
            $selections[(int) $questionId] = \is_object($item) ? ($item->selection ?? null) : null;
        }

        return $selections;
    }

    /**
     * Stores a selection the rules made, as the rules give it: a text, a number, or null to take one away. The
     * configuration class from before the namespaces takes all of these, whatever its doc comment says - which is
     * why it is asked as an object here and not by its type.
     */
    protected function setAutoSelection(object $configuration, int $questionId, mixed $selection): void
    {
        if (\method_exists($configuration, 'setSelection')) {
            $configuration->setSelection($questionId, $selection);
        }
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
