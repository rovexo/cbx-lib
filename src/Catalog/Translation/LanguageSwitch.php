<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use KenedoLanguageHelper;
use KenedoObserver;
use KenedoPlatform;
use KText;
use Rovexo\CbxCore\Framework\Cache\CachePurge;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\RecordPages;

/**
 * Makes a language visible in the store, or takes it out again. Its texts stay either way.
 *
 * Event: onConfigboxLanguageSwitched($languageTag, $isLive), after it was done.
 */
class LanguageSwitch
{
    public function __construct(
        protected Database $database,
        protected CachePurge $cache,
        protected WebAddresses $addresses,
        protected TranslationPlans $plans,
        protected TranslationGroups $groups,
        protected ?RecordPages $recordPages = null
    ) {
    }

    public function isLive(string $languageTag): bool
    {
        return $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_active_languages` WHERE `tag` = :tag', ['tag' => $languageTag]) !== '0';
    }

    /**
     * @return bool Whether the website (Joomla, WordPress ...) has the language. Without it no visitor can choose it
     */
    public function isInWebsite(string $languageTag): bool
    {
        return KenedoLanguageHelper::getLanguageByTag($languageTag) !== null;
    }

    /**
     * @return bool Whether CBX's own texts (buttons, messages) are there in the language; they are English otherwise
     */
    public function hasInterfaceTexts(string $languageTag): bool
    {
        return \str_starts_with($languageTag, 'en-') || \is_file(KenedoPlatform::p()->getComponentDir('com_configbox') . '/language/' . $languageTag . '/frontend.ini');
    }

    /**
     * @throws ValidationException when the website does not have the language
     */
    public function switchOn(string $languageTag): void
    {
        if (!$this->isInWebsite($languageTag)) {
            throw new ValidationException(\sprintf(KText::_('CBX_TRANSLATE_NOT_IN_WEBSITE', 'Your website does not have the language %s yet. Install it there first.'), $languageTag));
        }

        if (!$this->isLive($languageTag)) {
            $this->addresses->complete([$languageTag]);
            $this->database->run('INSERT INTO `#__cbx_active_languages` (`tag`) VALUES (:tag)', ['tag' => $languageTag]);
            $this->finish($languageTag, true);
        }
    }

    /**
     * @throws ValidationException for the store's main language
     */
    public function switchOff(string $languageTag): void
    {
        if ($languageTag === KenedoLanguageHelper::getMainLanguageTag()) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_MAIN_STAYS', 'This is the main language of your store. Choose another one in the settings first.'));
        }

        if ($this->isLive($languageTag)) {
            // One the store always had: with a plan it stays in the list of languages, and can be switched on again
            if ($this->plans->get($languageTag) === null) {
                $this->plans->save(new TranslationPlan($languageTag, (string) KenedoLanguageHelper::getMainLanguageTag(), $this->groups->getDefault()));
            }

            $this->database->run('DELETE FROM `#__cbx_active_languages` WHERE `tag` = :tag', ['tag' => $languageTag]);
            $this->finish($languageTag, false);
        }
    }

    protected function finish(string $languageTag, bool $isLive): void
    {
        KenedoLanguageHelper::forgetActiveLanguages();
        $this->cache->purge();

        // The host may keep the words of addresses as the names of pages, one per language
        $this->recordPages?->renewPages();

        KenedoObserver::triggerEvent('onConfigboxLanguageSwitched', [$languageTag, $isLive]);
    }
}
