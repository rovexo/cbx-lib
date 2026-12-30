<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Closure;
use ConfigboxApiResponse;
use KRequest;
use Rovexo\CbxCore\Catalog\Translation\Preview\PreviewPlaces;
use Rovexo\CbxCore\Catalog\Translation\Preview\PreviewSession;
use Rovexo\CbxCore\Catalog\Translation\Review\ReviewList;
use Rovexo\CbxCore\Catalog\Translation\Review\ReviewText;
use Rovexo\CbxCore\Catalog\Translation\Review\TextReview;
use Rovexo\CbxCore\Catalog\Translation\TranslatableField;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlan;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlans;
use Rovexo\CbxCore\Catalog\Translation\TranslationRecords;
use Rovexo\CbxCore\Catalog\Views\Admin\TranslationTextsView;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * What is done with single translations: from the list in the back office, and from the preview in the shop. There
 * the administrator is the one the preview was opened for (PreviewSession), not somebody signed in to the website.
 */
#[LegacyName('ConfigboxControllerAdmintranslationtexts')]
class TranslationTextsController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admintranslationtexts';

    /**
     * @return array<string, string>
     */
    protected function getTaskGuards(): array
    {
        return \array_fill_keys(
            ['approve', 'approveAll', 'write', 'writeElsewhere', 'remember', 'sendBack', 'keep', 'translateNow', 'showOriginal'],
            KenedoController::GUARD_FORM
        );
    }

    /**
     * @param string $task
     */
    public function isAuthorized($task = ''): bool
    {
        return Cbx::get(PreviewSession::class)->actAsAdministrator() || parent::isAuthorized($task);
    }

    protected function getDefaultModel()
    {
        return null;
    }

    protected function getDefaultView()
    {
        return null;
    }

    protected function getDefaultViewList()
    {
        return null;
    }

    protected function getDefaultViewForm()
    {
        return null;
    }

    /** The bar and the panel of the preview, as HTML. */
    public function getPanel(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        /** @var TranslationTextsView $view */
        $view = KenedoView::getView('ConfigboxViewAdmintranslationtexts');
        $view->prepare($this->getPlan(), (int) KRequest::getInt('productId', 0));
        $view->renderView('bar');
        $view->renderView('panel');
    }

    /** The texts of a page of the shop. */
    public function getTexts(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            $list = Cbx::get(ReviewList::class);
            $productId = (int) KRequest::getInt('productId', 0);
            $listId = (int) KRequest::getInt('listId', 0);
            $texts = match (true) {
                $productId > 0 => $list->getOfPage($this->getPlan(), $productId, (int) KRequest::getInt('pageId', 0)),
                $listId > 0 => $list->getOfProductList($this->getPlan(), $listId),
                default => [],
            };

            return ['texts' => \array_map(static fn (ReviewText $text): array => $text->toArray(), $texts)];
        });
    }

    /** Where to go on when a page is done: its product's next page, or the next product. */
    public function getNext(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            $places = Cbx::get(PreviewPlaces::class);
            $productId = (int) KRequest::getInt('productId', 0);

            return ['pageUrl' => ($productId === 0) ? '' : $places->getOpenPageUrl($this->getPlan(), $productId, (int) KRequest::getInt('pageId', 0))]
                + $places->getWay($this->getPlan(), $productId);
        });
    }

    /** `ids` separated by commas. */
    public function approve(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            Cbx::get(TextReview::class)->approve($this->getPlan(), \array_values(\array_filter(\explode(',', (string) KRequest::getString('ids', '')))));

            return [];
        });
    }

    /** All texts of the list as it is filtered. */
    public function approveAll(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(fn (): array => ['count' => Cbx::get(TextReview::class)->approveAll(
            $this->getPlan(),
            (string) KRequest::getKeyword('show', TranslationRecords::LIST_LOOK),
            (string) KRequest::getKeyword('group', ''),
            (int) KRequest::getInt('productId', 0),
            (string) KRequest::getString('search', '')
        )]);
    }

    /** A person's own translation. */
    public function write(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            $review = Cbx::get(TextReview::class);
            $id = $this->getId();
            // What people may write is what they may write in the record's own form
            $translation = match ($review->get($this->getPlan(), $id)->field->input) {
                TranslatableField::RAW => KRequest::getVar('translation', ''),
                TranslatableField::HTML => KRequest::getHtml('translation', ''),
                default => KRequest::getString('translation', ''),
            };
            $answer = $review->write($this->getPlan(), $id, \is_string($translation) ? $translation : '');

            return ['text' => $answer['text']->toArray(), 'elsewhere' => $answer['elsewhere']];
        });
    }

    /** The same at the other places that still have the word it had before (`before`). */
    public function writeElsewhere(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(fn (): array => ['count' => Cbx::get(TextReview::class)->writeElsewhere($this->getPlan(), $this->getId(), (string) KRequest::getVar('before', ''))]);
    }

    /** Adds it to the store's words. */
    public function remember(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            Cbx::get(TextReview::class)->remember($this->getPlan(), $this->getId());

            return [];
        });
    }

    /** For the next portion of whoever translates the language. */
    public function sendBack(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(fn (): array => ['text' => Cbx::get(TextReview::class)->sendBack($this->getPlan(), $this->getId(), (string) KRequest::getString('wish', ''))->toArray()]);
    }

    /** It stays as it is after all. */
    public function keep(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(fn (): array => ['text' => Cbx::get(TextReview::class)->keep($this->getPlan(), $this->getId())->toArray()]);
    }

    /** At once, with the store's own AI, which its provider bills by tokens. */
    public function translateNow(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(fn (): array => ['text' => Cbx::get(TextReview::class)->translateNow($this->getPlan(), $this->getId(), (string) KRequest::getString('wish', ''))->toArray()]);
    }

    /** The preview shows the language the texts are translated from, or goes back. */
    public function showOriginal(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $this->answer(function (): array {
            Cbx::get(PreviewSession::class)->showOriginal(KRequest::getInt('on', 0) === 1);

            return [];
        });
    }

    protected function getId(): string
    {
        return (string) KRequest::getString('id', '');
    }

    /**
     * @return TranslationPlan The preview's, or the one the list is about
     * @throws ValidationException
     */
    protected function getPlan(): TranslationPlan
    {
        $plan = Cbx::get(PreviewSession::class)->getPlan() ?? Cbx::get(TranslationPlans::class)->get((string) KRequest::getString('language', ''));

        if ($plan === null) {
            throw new ValidationException(KText::_('CBX_TRANSLATE_UNKNOWN_LANGUAGE', 'This language is not in the list.'));
        }

        return $plan;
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
