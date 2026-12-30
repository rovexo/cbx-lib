<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use KLog;
use KText;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Throwable;

/**
 * A few texts of the catalogue translated with the choices of a plan that is not kept yet, so that the administrator
 * sees what they get before all of it is paid for.
 */
class SampleTexts
{
    /** A short name, a longer text and a message: where names, sentences and placeholders show */
    protected const GROUPS = [TranslationGroups::ANSWERS, TranslationGroups::PRODUCTS, TranslationGroups::EMAILS];

    protected const LONGEST = 600;

    public function __construct(
        protected TranslationQueue $queue,
        protected TranslationRecords $records,
        protected TextTranslator $translator,
        protected TranslationModel $model,
        protected StoreContext $context,
        protected FixedWords $words,
        protected ProviderFailure $failure
    ) {
    }

    /**
     * @param int $round Another one brings other texts
     * @return list<array{source: string, translation: string, where: string}>
     * @throws ValidationException when the AI cannot be asked
     */
    public function translate(TranslationPlan $plan, int $round): array
    {
        if ($plan->to === '') {
            throw new ValidationException(KText::_('CBX_TRANSLATE_CHOOSE_LANGUAGE', 'Please choose the new language.'));
        }

        if (!$this->model->isUsable()) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_NO_KEY', 'CBX has no key for the AI model yet. Add it in the settings, or let your own agent translate.'));
        }

        $texts = $this->choose($plan, $round);

        if ($texts === []) {
            return [];
        }

        try {
            $brief = $plan->getBrief($this->model->getChoice(), $this->context->getLines($plan), $this->words->getFor($plan->to));
            $answers = $this->translator->translate(\array_map(static fn (QueuedText $text): SourceText => $text->toSourceText(), $texts), $brief);
        } catch (Throwable $e) {
            KLog::log('Texts could not be translated for a sample: ' . $e->getMessage(), 'error');

            throw new ValidationException($this->failure->getText($e, KText::_('CBX_TRANSLATE_TRY_FAILED', 'The AI did not answer. Please try again.')));
        }

        return \array_map(static fn (QueuedText $text): array => [
            'source' => $text->source, 'translation' => (string) ($answers[$text->getId()]->text ?? ''), 'where' => $text->field->label,
        ], $texts);
    }

    /**
     * @return list<QueuedText>
     */
    protected function choose(TranslationPlan $plan, int $round): array
    {
        $texts = [];
        $fields = $this->queue->getFields($plan);

        // Where the usual kinds are not chosen, the others have to do. Addresses need no AI
        $groups = \array_values(\array_unique(\array_map(static fn (TranslatableField $field): string => $field->group, $fields)));
        $groups = \array_unique(\array_merge(\array_intersect(static::GROUPS, $groups), \array_diff($groups, [TranslationGroups::ADDRESSES])));

        foreach ($groups as $group) {
            if (\count($texts) >= \count(static::GROUPS)) {
                break;
            }

            $best = null;
            $wantsLong = $group === TranslationGroups::PRODUCTS;

            foreach ($fields as $field) {
                if ($field->group !== $group) {
                    continue;
                }

                $rows = $this->records->list($field, $plan->from, $plan->to, [], TranslationRecords::LIST_ALL, null, '', 20, $round * 20)['rows'];

                foreach ($rows as $row) {
                    $length = \mb_strlen($row['source']);

                    if ($length > static::LONGEST || \preg_match('/\p{L}{3}/u', \strip_tags($row['source'])) !== 1) {
                        continue;
                    }

                    // The longest of the products' texts, else the first that has a few words
                    if ($best === null || ($wantsLong && $length > $best[2]) || (!$wantsLong && $best[2] < 12 && $length > $best[2])) {
                        $best = [$field, $row['key'], $length];
                    }
                }
            }

            $text = ($best === null) ? null : $this->queue->get($plan, $best[0], $best[1]);

            if ($text !== null && $text->from === $plan->from) {
                $texts[] = $text;
            }
        }

        return $texts;
    }
}
