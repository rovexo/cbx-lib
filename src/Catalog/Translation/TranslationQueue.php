<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use KenedoLanguageHelper;
use KenedoObserver;
use Rovexo\CbxCore\Catalog\Cache\CacheAfterChanges;

/**
 * Hands out the texts that wait for a translation and takes the translations back. CBX's own AI (TranslationRunner)
 * and an agent of the store (Agent\TranslationTools) work through the same queue, so the same texts are left alone,
 * the same checks hold and one can go on where the other stopped.
 *
 * What needs no translator is settled on the way: texts without words are copied, and words that are translated
 * already at another record of the same field ("White" at forty questions) are taken from there.
 *
 * Event: onConfigboxBeforeTranslationStored(&$translation, $field, $recordId, $languageTag)
 */
class TranslationQueue
{
    public const STORED = 'stored';
    /** A person wrote the text there is: it stays */
    public const KEPT = 'kept';
    /** The translation is damaged; the text is still the worker's */
    public const REFUSED = 'refused';
    /** Refused too often: left to a person */
    public const FAILED = 'failed';
    /** The source was changed or deleted while it was worked on */
    public const CHANGED = 'changed';

    /** Seconds a text is reserved. A worker that went away blocks its texts no longer than that */
    protected const CLAIM_SECONDS = 600;

    protected const MOST_ATTEMPTS = 3;

    /** Longer texts explain themselves; for a word or two the other languages say which meaning is meant */
    protected const READ_ALONG_UP_TO = 30;
    protected const READ_ALONG_LANGUAGES = 2;

    /** What a column of the type TEXT holds */
    protected const MOST_BYTES = 65535;

    /** @var list<int>|null */
    protected ?array $typesInUse = null;

    public function __construct(
        protected TranslatableFields $fields,
        protected TranslationRecords $records,
        protected TranslationPlans $plans,
        protected TextPlaces $places,
        protected TextSurroundings $surroundings,
        protected MarkupReader $reader,
        protected WebAddresses $addresses,
        protected CacheAfterChanges $cache
    ) {
    }

    /**
     * The next texts, reserved for the worker.
     *
     * @param string            $worker         Who asks, for the screen
     * @param int               $mostCharacters About so many characters of source text; one text is given in any case
     * @param list<string>|null $areas          Only texts of these areas of the store; null for all
     * @return list<QueuedText>
     */
    public function take(TranslationPlan $plan, string $worker, int $mostCharacters, int $mostTexts, ?array $areas = null): array
    {
        $taken = [];
        $characters = 0;

        foreach ($this->getFields($plan, $areas) as $field) {
            $before = [];

            foreach ($this->getSources($plan) as $from) {
                while (\count($taken) < $mostTexts && $characters < $mostCharacters) {
                    $open = $this->records->findOpen($field, $from, $plan->to, $before, 200);

                    if ($open === []) {
                        break;
                    }

                    $left = $this->settle($field, $plan, $from, $open);
                    $chosen = [];

                    foreach (\array_unique($left) as $key => $text) {
                        $length = \mb_strlen($text);

                        if (\count($taken) + \count($chosen) >= $mostTexts || ($characters > 0 && $characters + $length > $mostCharacters)) {
                            $characters = $mostCharacters;
                            break;
                        }

                        $chosen[$key] = $text;
                        $characters += $length;
                    }

                    $claimed = \array_flip($this->records->claim($field, $plan->to, $chosen, $worker, static::CLAIM_SECONDS));
                    $chosen = \array_intersect_key($chosen, $claimed);
                    \array_push($taken, ...$this->makeQueued($field, $plan, $from, $chosen));
                }

                if (\count($taken) >= $mostTexts || $characters >= $mostCharacters) {
                    return $taken;
                }

                $before[] = $from;
            }
        }

        return $taken;
    }

    /**
     * Takes a translation back.
     *
     * @param string|null $translation The text as it is to be stored; null when there is none that can be used
     * @param string      $note        Why a person should look at it
     * @param string      $problem     Why there is no translation
     * @return string STORED, KEPT, REFUSED, FAILED or CHANGED
     */
    public function hand(TranslationPlan $plan, TranslatableField $field, int $key, string $from, ?string $translation, string $note, string $problem, string $worker): string
    {
        $current = $this->records->find($field, $key, $from, $plan->to);

        if ($current !== null && $current['target'] !== '' && !$current['isMachines']) {
            $this->records->release($plan->to, $field->type, [$key]);

            return self::KEPT;
        }

        if ($current === null || ($current['claimedHash'] !== '' && $current['claimedHash'] !== \sha1($current['source']))) {
            $this->records->release($plan->to, $field->type, [$key]);

            return self::CHANGED;
        }

        if ($translation !== null) {
            KenedoObserver::triggerEvent('onConfigboxBeforeTranslationStored', [&$translation, $field, $key, $plan->to]);
            $problem = (\strlen($translation) > static::MOST_BYTES) ? 'length' : $problem;
        }

        if ($translation === null || $problem !== '') {
            $attempts = $current['attempts'] + 1;
            $this->records->storeProblem($field->type, $key, $from, $plan->to, $current['source'], $problem, $attempts, static::MOST_ATTEMPTS);

            return ($attempts >= static::MOST_ATTEMPTS) ? self::FAILED : self::REFUSED;
        }

        $this->records->store($field->type, $key, $from, $plan->to, $current['source'], $translation, $note, $worker);
        $this->addAddress($plan, $field, $key);

        return self::STORED;
    }

    /**
     * One text with all that helps to translate it, whether it is waiting or not. Nothing is reserved.
     */
    public function get(TranslationPlan $plan, TranslatableField $field, int $key): ?QueuedText
    {
        foreach ($this->getSources($plan) as $from) {
            $text = $this->records->getTexts($field->type, [$key], [$from])[$key][$from] ?? '';

            if ($text !== '') {
                return $this->makeQueued($field, $plan, $from, [$key => $text])[0] ?? null;
            }
        }

        return null;
    }

    /**
     * After translations came in: the time is noted, and a language that is live shows them.
     */
    public function finish(TranslationPlan $plan): void
    {
        $this->plans->touch($plan->to);
        $this->cache->purge();
    }

    /**
     * @param list<string>|null $areas Only texts of these areas; null for all
     * @return array<string, array{total: int, done: int, own: int, open: int, outdated: int, failed: int, notes: int, approved: int, again: int, characters: int}> By group
     */
    public function count(TranslationPlan $plan, ?array $areas = null): array
    {
        $groups = [];

        foreach ($this->getFields($plan, $areas) as $field) {
            $before = [];

            foreach ($this->getSources($plan) as $from) {
                $counts = $this->records->count($field, $from, $plan->to, $before);
                $before[] = $from;

                $sum = $groups[$field->group] ?? ['total' => 0, 'done' => 0, 'own' => 0, 'open' => 0, 'outdated' => 0, 'failed' => 0, 'notes' => 0, 'approved' => 0, 'again' => 0, 'characters' => 0];

                foreach (\array_keys($sum) as $name) {
                    $sum[$name] += $counts[$name];
                }

                $groups[$field->group] = $sum;
            }
        }

        return $groups;
    }

    /**
     * @return list<string> The languages texts are taken from: the plan's first, then the others the store has
     */
    public function getSources(TranslationPlan $plan): array
    {
        return \array_values(\array_unique(\array_diff([$plan->from, ...$this->getActiveTags()], [$plan->to])));
    }

    /**
     * @param list<string>|null $areas
     * @return array<int, TranslatableField> The fields of the plan the store has texts of
     */
    public function getFields(TranslationPlan $plan, ?array $areas = null): array
    {
        $this->typesInUse ??= $this->records->getTypesInUse();

        return \array_filter(
            $this->fields->getOfGroups($plan->groups),
            fn (TranslatableField $field): bool => $field->group !== TranslationGroups::ADDRESSES
                && \in_array($field->type, $this->typesInUse ?? [], true)
                && ($areas === null || \in_array($field->area, $areas, true))
        );
    }

    /**
     * Stores what needs no translator.
     *
     * @param array<int, string> $open Record id => source text
     * @return array<int, string> The rest
     */
    protected function settle(TranslatableField $field, TranslationPlan $plan, string $from, array $open): array
    {
        $left = [];
        // A person did not like what was there: neither a copy nor the word from another place
        $again = \array_intersect_key($open, $this->records->getSentBack($field->type, \array_keys($open), $plan->to));
        $open = \array_diff_key($open, $again);

        foreach ($open as $key => $text) {
            if ($this->needsNoTranslation($text)) {
                $this->records->store($field->type, $key, $from, $plan->to, $text, $text, '', 'copy');
            } else {
                $left[$key] = $text;
            }
        }

        $translated = $this->records->findTranslated($field, $from, $plan->to, \array_values(\array_unique($left)));

        if ($translated === []) {
            return $again + $left;
        }

        $others = \array_values(\array_diff($this->getActiveTags(), [$from, $plan->to]));
        $keys = \array_keys($left);

        foreach ($translated as $places) {
            \array_push($keys, ...\array_column($places, 'key'));
        }

        $texts = $this->records->getTexts($field->type, $keys, $others);

        foreach ($left as $key => $text) {
            foreach ($translated[$text] ?? [] as $place) {
                // The same word with another translation in another language is another word
                if (\array_diff_assoc(\array_intersect_key($texts[$key] ?? [], $texts[$place['key']] ?? []), $texts[$place['key']] ?? []) === []) {
                    $this->records->store($field->type, $key, $from, $plan->to, $text, $place['text'], '', 'copy');
                    $this->addAddress($plan, $field, $key);
                    unset($left[$key]);
                    break;
                }
            }
        }

        return $again + $left;
    }

    protected function needsNoTranslation(string $text): bool
    {
        return $this->reader->read($text)->getTexts() === [] || (bool) \preg_match('~^\s*(?:https?://|www\.|mailto:|tel:|/|#)\S*\s*$|^\s*[^\s@<>]+@[^\s@<>]+\.\w+\s*$~i', $text);
    }

    /**
     * @param array<int, string> $texts
     * @return list<QueuedText>
     */
    protected function makeQueued(TranslatableField $field, TranslationPlan $plan, string $from, array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        $keys = \array_keys($texts);
        $chains = $this->places->getChains($field, $keys, $from, $plan->to);
        $places = $this->places->describe($field, $keys, $chains);
        $neighbours = $this->surroundings->getNeighbours($field, $keys, $chains, $from, $plan->to);
        $products = $this->surroundings->getProducts($field, $chains, $from);
        $short = \array_keys(\array_filter($texts, static fn (string $text): bool => \mb_strlen($text) <= static::READ_ALONG_UP_TO));
        $tags = \array_slice(\array_values(\array_diff($this->getActiveTags(), [$from, $plan->to])), 0, static::READ_ALONG_LANGUAGES);
        $others = $this->records->getTexts($field->type, $short, $tags);
        $sentBack = $this->records->getSentBack($field->type, $keys, $plan->to);
        $queued = [];

        foreach ($texts as $key => $text) {
            $queued[] = new QueuedText($field, $key, $from, $text, $places[$key] ?? '', $others[$key] ?? [], $neighbours[$key] ?? [], $products[$key] ?? null, $sentBack[$key] ?? null);
        }

        return $queued;
    }

    protected function addAddress(TranslationPlan $plan, TranslatableField $field, int $key): void
    {
        if (\in_array(TranslationGroups::ADDRESSES, $plan->groups, true)) {
            $this->addresses->fill($plan->to, $field->type, [$key]);
        }
    }

    /**
     * @return list<string>
     */
    protected function getActiveTags(): array
    {
        return \array_values(\array_map('strval', (array) KenedoLanguageHelper::getActiveLanguageTags()));
    }
}
