<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation\Review;

use KenedoObserver;
use KLog;
use KText;
use Rovexo\CbxCore\Catalog\Cache\CacheAfterChanges;
use Rovexo\CbxCore\Catalog\Translation\FixedWords;
use Rovexo\CbxCore\Catalog\Translation\ProviderFailure;
use Rovexo\CbxCore\Catalog\Translation\StoreContext;
use Rovexo\CbxCore\Catalog\Translation\TextTranslator;
use Rovexo\CbxCore\Catalog\Translation\TranslationGroups;
use Rovexo\CbxCore\Catalog\Translation\TranslationModel;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlan;
use Rovexo\CbxCore\Catalog\Translation\TranslationQueue;
use Rovexo\CbxCore\Catalog\Translation\TranslationRecords;
use Rovexo\CbxCore\Catalog\Translation\WebAddresses;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Throwable;

/**
 * What a person does with a translation: approve it, write it themselves, or have it translated again.
 *
 * Translated again is two things. At once (translateNow()) CBX asks the AI model of the store, which is billed by
 * tokens - also where an agent on a subscription does the translating otherwise, because CBX cannot start that agent.
 * Sent back (sendBack()), the text waits for whoever translates the language: the agent, or CBX with its next portion.
 *
 * Event: onConfigboxTranslationReviewed($what, $ids, $languageTag), after 'approved', 'written' or 'sentBack'.
 */
class TextReview
{
    public function __construct(
        protected ReviewList $list,
        protected TranslationQueue $queue,
        protected TranslationRecords $records,
        protected TranslationModel $model,
        protected TextTranslator $translator,
        protected StoreContext $context,
        protected FixedWords $words,
        protected WebAddresses $addresses,
        protected CacheAfterChanges $cache,
        protected ProviderFailure $failure
    ) {
    }

    /**
     * @param list<string> $ids `5:12`
     */
    public function approve(TranslationPlan $plan, array $ids): void
    {
        $byType = [];

        foreach ($ids as $id) {
            [$type, $key] = $this->parse($id);
            $byType[$type][] = $key;
        }

        foreach (\array_intersect_key($byType, $this->queue->getFields($plan)) as $type => $keys) {
            $this->records->approve($type, $keys, $plan->to);
        }

        $this->tell('approved', $ids, $plan);
    }

    /**
     * @param string $which As ReviewList::find()
     * @return int How many were in the list
     */
    public function approveAll(TranslationPlan $plan, string $which, string $group, int $productId, string $search): int
    {
        // All at once: approving takes texts out of the list that is being read
        $texts = $this->list->find($plan, $which, $group, $productId, $search, 100000, 0)['texts'];
        $ids = \array_values(\array_map(static fn (ReviewText $text): string => $text->getId(), \array_filter($texts, static fn (ReviewText $text): bool => $text->translation !== '')));
        $this->approve($plan, $ids);

        return \count($ids);
    }

    /**
     * A person's own text. It is approved with that, and no machine writes over it.
     *
     * @return array{text: ReviewText, elsewhere: int} elsewhere: other places that still have the translation it had
     * @throws ValidationException for a text there is not, or an empty one
     */
    public function write(TranslationPlan $plan, string $id, string $translation): array
    {
        $text = $this->get($plan, $id);
        $translation = \trim($translation);

        if ($translation === '') {
            throw new ValidationException(KText::_('CBX_TRANSLATE_WRITE_SOMETHING', 'Please enter a text.'));
        }

        if ($translation === \trim($text->translation)) {
            $this->approve($plan, [$id]);

            return ['text' => $this->get($plan, $id), 'elsewhere' => 0];
        }

        $elsewhere = ($text->translation === '') ? [] : $this->findSame($plan, $text);
        $this->records->storeOwn($text->field->type, $text->key, $text->from, $plan->to, $text->source, $translation);
        $this->afterwards($plan, $text, [$text->key]);
        $this->tell('written', [$id], $plan);

        return ['text' => $this->get($plan, $id), 'elsewhere' => \count($elsewhere)];
    }

    /**
     * The same correction at every other place that has the same text and still the translation this one had.
     *
     * @param string $before The translation before the correction
     * @return int How many were changed
     */
    public function writeElsewhere(TranslationPlan $plan, string $id, string $before): int
    {
        $text = $this->get($plan, $id);
        $keys = ($before === '' || $before === $text->translation) ? [] : $this->records->findSame($text->field, $text->key, $text->from, $plan->to, $text->source, $before);

        foreach ($keys as $key) {
            $this->records->storeOwn($text->field->type, $key, $text->from, $plan->to, $text->source, $text->translation);
        }

        if ($keys !== []) {
            $this->afterwards($plan, $text, $keys);
            $this->tell('written', \array_map(static fn (int $key): string => $text->field->type . ':' . $key, $keys), $plan);
        }

        return \count($keys);
    }

    /**
     * The word is translated like this from now on.
     */
    public function remember(TranslationPlan $plan, string $id): void
    {
        $text = $this->get($plan, $id);

        if ($text->translation !== '' && $text->from === $plan->from && \mb_strlen($text->source) <= 190) {
            $this->words->set($text->source, false, [$plan->to => $text->translation]);
        }
    }

    /**
     * Puts it back on the pile of whoever translates the language.
     */
    public function sendBack(TranslationPlan $plan, string $id, string $wish): ReviewText
    {
        $text = $this->get($plan, $id);

        if ($text->translation === '') {
            throw new ValidationException(KText::_('CBX_TRANSLATE_NOTHING_THERE', 'This text is not translated yet.'));
        }

        $this->records->sendBack($text->field->type, $text->key, $text->from, $plan->to, $text->source, $text->translation, \trim($wish));
        $this->tell('sentBack', [$id], $plan);

        return $this->get($plan, $id);
    }

    /**
     * After a word got a fixed translation: sends back the texts that are this word alone and have another one. A text
     * a person wrote stays.
     *
     * @return int How many
     */
    public function sendBackWord(TranslationPlan $plan, string $word): int
    {
        $texts = $this->findWithOtherWord($plan, $word);

        foreach ($texts as $text) {
            $this->records->sendBack($text->field->type, $text->key, $text->from, $plan->to, $text->source, $text->translation, '');
        }

        $this->tell('sentBack', \array_map(static fn (ReviewText $text): string => $text->getId(), $texts), $plan);

        return \count($texts);
    }

    /**
     * @return list<ReviewText> Translations by a machine of exactly this word that are not the fixed one
     */
    public function findWithOtherWord(TranslationPlan $plan, string $word): array
    {
        $fixed = $this->words->getFor($plan->to)[$word] ?? '';

        if ($fixed === '') {
            return [];
        }

        return \array_values(\array_filter(
            $this->list->find($plan, TranslationRecords::LIST_ALL, '', 0, $word, 100000, 0)['texts'],
            static fn (ReviewText $text): bool => $text->source === $word && $text->translation !== '' && $text->translation !== $fixed && !$text->isOwn
        ));
    }

    public function keep(TranslationPlan $plan, string $id): ReviewText
    {
        $text = $this->get($plan, $id);
        $this->records->keep($text->field->type, [$text->key], $plan->to);

        return $this->get($plan, $id);
    }

    /**
     * Another translation at once, from the AI model of the store: it is billed by tokens.
     *
     * @throws ValidationException when the model cannot be asked, or its answer cannot be used; the text stays
     */
    public function translateNow(TranslationPlan $plan, string $id, string $wish): ReviewText
    {
        $text = $this->get($plan, $id);

        if (!$this->model->isUsable()) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_NO_KEY', 'CBX has no key for the AI model yet. Add it in the settings, or let your own agent translate.'));
        }

        $queued = $this->queue->get($plan, $text->field, $text->key);

        if ($queued === null) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_GONE', 'This text is not there any more.'));
        }

        $source = $queued->toSourceText($text->translation, \trim($wish));
        $model = $this->model->getChoice();
        $brief = $plan->getBrief($model, $this->context->getLines($plan), $this->words->getFor($plan->to))->withSource($queued->from);

        try {
            $answer = $this->translator->translate([$source], $brief)[$source->id] ?? null;
        } catch (Throwable $e) {
            KLog::log('A text could not be translated again: ' . $e->getMessage(), 'error');

            throw new ValidationException($this->failure->getText($e, KText::_('CBX_TRANSLATE_AGAIN_FAILED', 'The AI could not translate it. Please try again, or write it yourself.')));
        }

        if ($answer === null || $answer->text === null || $answer->problem !== '') {
            throw new ValidationException(KText::_('CBX_TRANSLATE_AGAIN_FAILED', 'The AI could not translate it. Please try again, or write it yourself.'));
        }

        $this->records->store($text->field->type, $text->key, $queued->from, $plan->to, $queued->source, $answer->text, $answer->note, $model);
        $this->afterwards($plan, $text, [$text->key]);

        return $this->get($plan, $id);
    }

    /**
     * @throws ValidationException
     */
    public function get(TranslationPlan $plan, string $id): ReviewText
    {
        [$type, $key] = $this->parse($id);
        $text = $this->list->get($plan, $type, $key);

        if ($text === null) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_GONE', 'This text is not there any more.'));
        }

        return $text;
    }

    /**
     * @return list<int>
     */
    protected function findSame(TranslationPlan $plan, ReviewText $text): array
    {
        return $this->records->findSame($text->field, $text->key, $text->from, $plan->to, $text->source, $text->translation);
    }

    /**
     * @param list<int> $keys
     */
    protected function afterwards(TranslationPlan $plan, ReviewText $text, array $keys): void
    {
        if (\in_array(TranslationGroups::ADDRESSES, $plan->groups, true)) {
            $this->addresses->fill($plan->to, $text->field->type, $keys);
        }

        $this->cache->purge();
    }

    /**
     * @param list<string> $ids
     */
    protected function tell(string $what, array $ids, TranslationPlan $plan): void
    {
        if ($ids !== []) {
            KenedoObserver::triggerEvent('onConfigboxTranslationReviewed', [$what, $ids, $plan->to]);
        }
    }

    /**
     * @return array{0: int, 1: int}
     * @throws ValidationException
     */
    protected function parse(string $id): array
    {
        if (\preg_match('/^(\d+):(\d+)$/', $id, $parts) !== 1) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_GONE', 'This text is not there any more.'));
        }

        return [(int) $parts[1], (int) $parts[2]];
    }
}
