<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use KenedoLanguageHelper;
use KenedoPlatform;
use KText;
use Locale;

/**
 * The languages of the store and how far their translation is, for the back office.
 */
class LanguageOverview
{
    /** Offered where the website does not say which languages it could have: those CBX's own texts are there in */
    protected const LANGUAGES = [
        'en-GB', 'en-US', 'de-DE', 'fr-FR', 'fr-CA', 'nb-NO', 'sv-SE', 'da-DK', 'fi-FI', 'nl-NL', 'es-ES', 'pt-PT', 'pt-BR', 'it-IT', 'pl-PL', 'cs-CZ', 'sk-SK', 'hu-HU', 'ro-RO', 'ru-RU', 'tr-TR',
        'el-GR', 'bg-BG', 'hr-HR', 'sl-SI', 'et-EE', 'lv-LV', 'lt-LT', 'uk-UA', 'ja-JP', 'zh-CN', 'zh-TW', 'ko-KR', 'ar-SA', 'he-IL',
    ];

    public function __construct(
        protected TranslationPlans $plans,
        protected TranslationQueue $queue,
        protected TranslationGroups $groups,
        protected LanguageSwitch $switch
    ) {
    }

    public function getMainTag(): string
    {
        return (string) KenedoLanguageHelper::getMainLanguageTag();
    }

    /**
     * @return array<string, array{tag: string, name: string, isMain: bool, isLive: bool, hasPlan: bool, plan: TranslationPlan, counts: array<string, int>}>
     *         By tag: the main language, the live ones, then those that are being prepared
     */
    public function getAll(): array
    {
        $main = $this->getMainTag();
        $plans = $this->plans->getAll();
        $live = \array_map('strval', \array_values((array) KenedoLanguageHelper::getActiveLanguageTags()));
        $languages = [];

        foreach (\array_unique([$main, ...$live, ...\array_keys($plans)]) as $tag) {
            $plan = $plans[$tag] ?? $this->getUsualPlan($tag);
            $languages[$tag] = [
                'tag' => $tag,
                'name' => $this->getName($tag),
                'isMain' => $tag === $main,
                'isLive' => \in_array($tag, $live, true),
                'hasPlan' => isset($plans[$tag]),
                'plan' => $plan,
                // The main language is the original: nothing to count against
                'counts' => ($tag === $main) ? [] : $this->sum($this->queue->count($plan)),
            ];
        }

        return $languages;
    }

    /**
     * What a language is translated with that nobody set up here: one the store had already.
     */
    public function getUsualPlan(string $tag): TranslationPlan
    {
        $main = $this->getMainTag();
        $live = \array_map('strval', \array_values((array) KenedoLanguageHelper::getActiveLanguageTags()));
        $others = \array_values(\array_diff($live, [$tag]));

        return new TranslationPlan($tag, ($tag === $main) ? ($others[0] ?? $main) : $main, $this->groups->getDefault());
    }

    /**
     * @return array<string, string> Tag => name: those that can be added, the website's own first
     */
    public function getAddable(): array
    {
        $known = \array_keys($this->getKnown());
        $addable = [];

        foreach (\array_unique([...\array_map('strval', \array_keys((array) KenedoPlatform::p()->getLanguages())), ...static::LANGUAGES]) as $tag) {
            // The tables keep five characters
            if (!\in_array($tag, $known, true) && \preg_match('/^[a-z]{2}-[A-Z]{2}$/', $tag) === 1) {
                $addable[$tag] = $this->getName($tag);
            }
        }

        \uasort($addable, static fn (string $a, string $b): int => \strcoll($a, $b));

        return $addable;
    }

    /**
     * @return array<string, string> Tag => name: live or being prepared
     */
    public function getKnown(): array
    {
        $names = [];

        foreach (\array_unique([...\array_map('strval', \array_values((array) KenedoLanguageHelper::getActiveLanguageTags())), ...\array_keys($this->plans->getAll())]) as $tag) {
            $names[$tag] = $this->getName($tag);
        }

        return $names;
    }

    /**
     * @return string "French", with the country where the store or the choice has another French
     */
    public function getName(string $tag): string
    {
        if ($this->hasVariants($tag) && \class_exists(Locale::class)) {
            $name = (string) Locale::getDisplayName(\str_replace('-', '_', $tag), \str_replace('-', '_', (string) KText::getLanguageTag()));

            return \mb_strtoupper(\mb_substr($name, 0, 1)) . \mb_substr($name, 1);
        }

        return (string) KenedoLanguageHelper::getLabel($tag);
    }

    /**
     * @param array<string, array<string, int>> $counts By group
     * @return array<string, int>
     */
    public function sum(array $counts): array
    {
        $sum = ['total' => 0, 'done' => 0, 'own' => 0, 'open' => 0, 'outdated' => 0, 'failed' => 0, 'notes' => 0, 'approved' => 0, 'again' => 0, 'characters' => 0];

        foreach ($counts as $count) {
            foreach (\array_keys($sum) as $name) {
                $sum[$name] += $count[$name] ?? 0;
            }
        }

        return $sum;
    }

    protected function hasVariants(string $tag): bool
    {
        $language = \substr($tag, 0, 3);

        return \count(\array_filter(static::LANGUAGES, static fn (string $other): bool => \str_starts_with($other, $language))) > 1;
    }
}
