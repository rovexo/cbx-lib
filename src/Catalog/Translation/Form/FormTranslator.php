<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation\Form;

use KenedoLanguageHelper;
use KenedoModel;
use KenedoObserver;
use KLog;
use KText;
use Rovexo\CbxCore\Catalog\Translation\FixedWords;
use Rovexo\CbxCore\Catalog\Translation\LanguageOverview;
use Rovexo\CbxCore\Catalog\Translation\MarkupReader;
use Rovexo\CbxCore\Catalog\Translation\ProviderFailure;
use Rovexo\CbxCore\Catalog\Translation\SourceText;
use Rovexo\CbxCore\Catalog\Translation\StoreContext;
use Rovexo\CbxCore\Catalog\Translation\TextPlaces;
use Rovexo\CbxCore\Catalog\Translation\TextSurroundings;
use Rovexo\CbxCore\Catalog\Translation\TextTranslator;
use Rovexo\CbxCore\Catalog\Translation\TranslatableFields;
use Rovexo\CbxCore\Catalog\Translation\TranslationGroups;
use Rovexo\CbxCore\Catalog\Translation\TranslationModel;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlans;
use Rovexo\CbxCore\Framework\Compat\OldNames;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Mvc\ClassNames;
use Rovexo\CbxCore\Framework\Properties\Types\TranslatableProperty;
use Rovexo\CbxCore\Store\Licence\Addons;
use Throwable;

/**
 * The button "Translate" of a translatable field: translates what stands in the form, with the store's own AI model
 * (billed by tokens). It stores nothing; the form does, when the person saves it.
 */
class FormTranslator
{
    /** A longer text explains itself, a short one is clearer with what it is called in other languages */
    protected const READ_ALONG_UP_TO = 30;
    protected const READ_ALONG_LANGUAGES = 2;

    protected ?bool $isOn = null;

    public function __construct(
        protected Addons $addons,
        protected TranslationModel $model,
        protected TranslatableFields $fields,
        protected TranslationGroups $groups,
        protected TranslationPlans $plans,
        protected LanguageOverview $languages,
        protected TextPlaces $places,
        protected TextSurroundings $surroundings,
        protected StoreContext $context,
        protected FixedWords $words,
        protected MarkupReader $reader,
        protected TextTranslator $translator,
        protected ProviderFailure $failure
    ) {
    }

    /**
     * @return bool Whether the store translates with AI: it has the add-on, and the model for translations can be asked
     */
    public function isOn(): bool
    {
        return $this->isOn ??= $this->addons->has(Addons::AI) && $this->model->isUsable();
    }

    /**
     * @return bool Whether the field gets the button. A web address is made from the title, and a field whose
     *              definition says `translationGroup` => 'none' is not to be translated
     */
    public function isOfferedFor(TranslatableProperty $property, KenedoModel $model): bool
    {
        if (!$this->isOn()) {
            return false;
        }

        $declared = $property->getPropertyDefinition('translationGroup', '');
        $group = $this->groups->getOf(ClassNames::slugOf(OldNames::of($model), ClassNames::MODEL), (string) $property->propertyName, \is_string($declared) ? $declared : '');

        return $group !== TranslationGroups::NONE && $group !== TranslationGroups::ADDRESSES;
    }

    /**
     * @return string The model that translates, for the administrator
     */
    public function getModelName(): string
    {
        return $this->model->getName();
    }

    public function getSettingsUrl(): string
    {
        return $this->model->getSettingsUrl();
    }

    /**
     * @throws ValidationException with what the administrator can do about it
     */
    public function translate(FormText $text, string $to): string
    {
        $from = (string) KenedoLanguageHelper::getMainLanguageTag();
        $field = $this->fields->get($text->type);

        if (!$this->isOn()) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_NO_KEY', 'CBX has no key for the AI model yet. Add it in the settings, or let your own agent translate.'));
        }

        if ($field === null || $to === $from || !\in_array($to, (array) KenedoLanguageHelper::getActiveLanguageTags(), true)) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_GONE', 'This text is not there any more.'));
        }

        if (\trim($text->text) === '') {
            throw new ValidationException(\sprintf(KText::_('CBX_TRANSLATED_FIRST', 'Fill in %s first.'), $this->languages->getName($from)));
        }

        // Numbers, measurements without words, an empty paragraph
        if ($this->reader->read($text->text)->getTexts() === []) {
            return $text->text;
        }

        $plan = $this->plans->get($to) ?? $this->languages->getUsualPlan($to);
        $brief = $plan->getBrief($this->model->getChoice(), $this->context->getLines($plan), $this->words->getFor($to))->withSource($from);
        $failed = \sprintf(KText::_('CBX_TRANSLATED_FAILED', 'The AI could not translate it into %s. Please try again, or write it yourself.'), $this->languages->getName($to));

        try {
            $source = $this->describe($text, $from, $to);
            $answer = $this->translator->translate([$source], $brief)[$source->id] ?? null;
        } catch (Throwable $e) {
            KLog::log('A text of a form could not be translated: ' . $e->getMessage(), 'error');

            throw new ValidationException($this->failure->getText($e, $failed));
        }

        if ($answer === null || $answer->text === null || $answer->problem !== '') {
            throw new ValidationException($failed);
        }

        $translation = $answer->text;
        KenedoObserver::triggerEvent('onConfigboxFormTextTranslated', [&$translation, $field, $text->id, $to]);

        return $translation;
    }

    /**
     * The text with all that helps to translate it: where it stands, its neighbours, and its product.
     */
    protected function describe(FormText $text, string $from, string $to): SourceText
    {
        $field = $this->fields->get($text->type);

        if ($field === null) {
            return new SourceText($text->type . ':' . $text->id, $text->text);
        }

        $keys = [$text->id];
        $chains = [$text->id => $this->places->getChainOnForm($field, $text->id, $text->title, $text->parents, $from, $to)];
        $others = (\mb_strlen($text->text) > static::READ_ALONG_UP_TO) ? [] : \array_filter(
            \array_diff_key($text->others, [$from => '', $to => '']),
            static fn (string $other): bool => \trim($other) !== ''
        );

        return new SourceText(
            $text->type . ':' . $text->id,
            $text->text,
            $this->places->describe($field, $keys, $chains)[$text->id] ?? '',
            \array_slice($others, 0, static::READ_ALONG_LANGUAGES, true),
            $this->surroundings->getNeighbours($field, $keys, $chains, $from, $to)[$text->id] ?? [],
            $this->surroundings->getProducts($field, $chains, $from)[$text->id] ?? null
        );
    }
}
