<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Closure;
use ConfigboxApiResponse;
use ConfigboxBackOfficeAccounts;
use KenedoLanguageHelper;
use KRequest;
use Rovexo\CbxCore\Catalog\Translation\FixedWords;
use Rovexo\CbxCore\Catalog\Translation\LanguageOverview;
use Rovexo\CbxCore\Catalog\Translation\LanguageSwitch;
use Rovexo\CbxCore\Catalog\Translation\Preview\PreviewSession;
use Rovexo\CbxCore\Catalog\Translation\Review\TextReview;
use Rovexo\CbxCore\Catalog\Translation\SampleTexts;
use Rovexo\CbxCore\Catalog\Translation\TranslationGroups;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlan;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlans;
use Rovexo\CbxCore\Catalog\Translation\TranslationRecords;
use Rovexo\CbxCore\Catalog\Translation\TranslationRunner;
use Rovexo\CbxCore\Catalog\Views\Admin\LanguagesView;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Languages: which the store has, adding one with AI, its progress, checking it, switching it on, and the store's words.
 *
 * The screen is chosen with `screen` (LanguagesView::SCREENS), its language with `language`.
 */
#[LegacyName('ConfigboxControllerAdminlanguages')]
class LanguagesController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminlanguages';

    /**
     * @return array<string, string>
     */
    protected function getTaskGuards(): array
    {
        return \array_fill_keys(
            ['prepare', 'tryTexts', 'step', 'pause', 'resume', 'retryFailed', 'setTranslator', 'switchOn', 'switchOff', 'saveWords', 'translateWordAgain', 'openShop'],
            KenedoController::GUARD_FORM
        );
    }

    protected function getDefaultModel()
    {
        return null;
    }

    /**
     * @return LanguagesView
     */
    protected function getDefaultView()
    {
        /** @var LanguagesView $view */
        $view = KenedoView::getView('ConfigboxViewAdminlanguages');

        return $view;
    }

    protected function getDefaultViewList()
    {
        return $this->getDefaultView();
    }

    protected function getDefaultViewForm()
    {
        return $this->getDefaultView();
    }

    /** What there is to translate for a choice of language and source, as HTML: the table of kinds */
    public function getKinds(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $view = $this->getDefaultView();
        $view->prepareKinds($this->readPlan(true));
        $view->renderView('kinds');
    }

    /** How far a language is, as HTML */
    public function getProgress(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $view = $this->getDefaultView();
        $view->prepareProgress($this->getPlan());
        $view->renderView('progressstatus');
    }

    /** Three texts translated with the store's AI and what is chosen so far. Nothing is stored. */
    public function tryTexts(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(fn (): array => ['texts' => Cbx::get(SampleTexts::class)->translate($this->readPlan(true), (int) KRequest::getInt('round', 0))]);
    }

    /** Keeps what was chosen and starts. The texts come with step(), or from the agent. */
    public function prepare(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            $plan = $this->readPlan(false);
            Cbx::get(TranslationPlans::class)->save($plan);
            Cbx::get(TranslationRunner::class)->start($plan);

            return ['redirectUrl' => $this->getDefaultView()->getUrl(($plan->translator === TranslationPlan::BY_AGENT) ? 'agent' : 'progress', $plan->to)];
        });
    }

    /** One portion with the store's AI. The page asks again until nothing is left. */
    public function step(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            $result = Cbx::get(TranslationRunner::class)->step($this->getPlan());

            return $result + ['status' => $this->getPlan()->status];
        });
    }

    public function pause(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            Cbx::get(TranslationPlans::class)->setStatus($this->getPlan()->to, TranslationPlan::PAUSED);

            return [];
        });
    }

    public function resume(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            Cbx::get(TranslationRunner::class)->start($this->getPlan());

            return [];
        });
    }

    public function retryFailed(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            $plan = $this->getPlan();
            Cbx::get(TranslationRecords::class)->retryFailed($plan->to);
            Cbx::get(TranslationRunner::class)->start($plan);

            return [];
        });
    }

    /** Lets CBX translate the rest, or the store's own agent. */
    public function setTranslator(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            $translator = (KRequest::getKeyword('translator', '') === TranslationPlan::BY_AGENT) ? TranslationPlan::BY_AGENT : TranslationPlan::BY_CBX;
            $plan = $this->getPlan()->with(translator: $translator, status: TranslationPlan::RUNNING);
            Cbx::get(TranslationPlans::class)->save($plan);
            // The other one may still hold some
            Cbx::get(TranslationRecords::class)->release($plan->to);
            Cbx::get(TranslationRunner::class)->start($plan);

            return ['redirectUrl' => $this->getDefaultView()->getUrl(($translator === TranslationPlan::BY_AGENT) ? 'agent' : 'progress', $plan->to)];
        });
    }

    public function switchOn(): void
    {
        $this->switchTo(true);
    }

    public function switchOff(): void
    {
        $this->switchTo(false);
    }

    /** All words of the store as the screen has them: [{word, was, stays, translations: {tag: text}}]. */
    public function saveWords(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            $words = \json_decode((string) KRequest::getVar('words', '[]'), true);

            if (!\is_array($words)) {
                throw new ValidationException(KText::_('CBX_TRANSLATE_WORDS_INVALID', 'The words could not be read. Please try again.'));
            }

            return ['changed' => Cbx::get(FixedWords::class)->replaceAll(\array_values($words))];
        });
    }

    /** After a changed word: the texts that use another one are sent back. */
    public function translateWordAgain(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(fn (): array => ['count' => Cbx::get(TextReview::class)->sendBackWord($this->getPlan(), (string) KRequest::getString('word', ''))]);
    }

    /** The address that opens the shop in the language for this administrator, once. */
    public function openShop(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            $session = Cbx::get(PreviewSession::class);
            $plan = $this->getPlan();

            if (!$session->isOffered()) {
                throw new ValidationException(KText::_('CBX_TRANSLATE_NO_PREVIEW', 'This website cannot show the preview. Please check the texts in the list.'));
            }

            return ['url' => $session->createLink((int) ConfigboxBackOfficeAccounts::getCurrentUserId(), $plan->to, (int) KRequest::getInt('productId', 0))];
        });
    }

    protected function switchTo(bool $isLive): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function () use ($isLive): array {
            $tag = (string) KRequest::getString('language', '');
            $overview = Cbx::get(LanguageOverview::class);

            if (!isset($overview->getKnown()[$tag]) || $tag === $overview->getMainTag()) {
                throw new ValidationException(KText::_('CBX_TRANSLATE_UNKNOWN_LANGUAGE', 'This language is not in the list.'));
            }

            $isLive ? Cbx::get(LanguageSwitch::class)->switchOn($tag) : Cbx::get(LanguageSwitch::class)->switchOff($tag);

            return ['redirectUrl' => $this->getDefaultView()->getUrl($isLive ? 'switchon' : 'list', $isLive ? $tag : '')];
        });
    }

    /**
     * @throws ValidationException
     */
    protected function getPlan(): TranslationPlan
    {
        $tag = (string) KRequest::getString('language', '');
        $language = Cbx::get(LanguageOverview::class)->getAll()[$tag] ?? null;

        if ($language === null || $language['isMain']) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_UNKNOWN_LANGUAGE', 'This language is not in the list.'));
        }

        // Asked for the first time: a language the store had already
        if (!$language['hasPlan']) {
            Cbx::get(TranslationPlans::class)->save($language['plan']);
        }

        return $language['plan'];
    }

    /**
     * @param bool $isDraft Whether it is only looked at: then a language that is not chosen yet is no mistake
     * @throws ValidationException
     */
    protected function readPlan(bool $isDraft): TranslationPlan
    {
        $overview = Cbx::get(LanguageOverview::class);
        $tag = (string) KRequest::getString('language', '');
        $from = (string) KRequest::getString('from', $overview->getMainTag());
        $isKnown = isset($overview->getKnown()[$tag]) && $tag !== $overview->getMainTag();

        if (!$isKnown && !isset($overview->getAddable()[$tag])) {
            if (!$isDraft) {
                throw new ValidationException(KText::_('CBX_TRANSLATE_CHOOSE_LANGUAGE', 'Please choose the new language.'));
            }

            $tag = '';
        }

        if ($from === $tag || !\in_array($from, (array) KenedoLanguageHelper::getActiveLanguageTags(), true)) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_CHOOSE_SOURCE', 'Please choose a language of your shop to translate from.'));
        }

        $chosen = \explode(',', (string) KRequest::getString('groups', ''));
        $groups = \array_values(\array_intersect(\array_keys(Cbx::get(TranslationGroups::class)->getAll()), $chosen));

        if ($groups === [] && !$isDraft) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_CHOOSE_KINDS', 'Please choose what to translate.'));
        }

        return (Cbx::get(TranslationPlans::class)->get($tag) ?? new TranslationPlan($tag, $from, []))->with(
            from: $from,
            groups: $groups,
            isFormal: KRequest::getInt('formal', 1) === 1,
            about: \mb_substr(\trim((string) KRequest::getString('about', '')), 0, 2000),
            translator: (KRequest::getKeyword('translator', '') === TranslationPlan::BY_AGENT) ? TranslationPlan::BY_AGENT : TranslationPlan::BY_CBX,
            status: TranslationPlan::RUNNING,
            message: ''
        );
    }

    /**
     * @param Closure(): array<string, mixed> $work
     */
    protected function answer(Closure $work): void
    {
        try {
            $response = ConfigboxApiResponse::ok($work());
        } catch (ValidationException $e) {
            $response = ConfigboxApiResponse::validationFailed('TRANSLATION_REFUSED', $e->getMessage());
        }

        $response->send();
    }
}
