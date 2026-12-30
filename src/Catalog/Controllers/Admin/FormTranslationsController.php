<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use ConfigboxApiResponse;
use KRequest;
use Rovexo\CbxCore\Catalog\Translation\Form\FormText;
use Rovexo\CbxCore\Catalog\Translation\Form\FormTranslator;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;

/**
 * Translates a text while its form is open, for the button "Translate" (configbox/translateField). Nothing is stored:
 * whoever may open the back office may ask, and saving the form asks for the rights to the record.
 */
#[LegacyName('ConfigboxControllerAdminformtranslations')]
class FormTranslationsController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminformtranslations';

    /**
     * @return array<string, string>
     */
    protected function getTaskGuards(): array
    {
        return ['translate' => KenedoController::GUARD_FORM];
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

    /**
     * Takes `langType`, `id`, `text`, `language` (into which), `title`, and as JSON `others` (tag => text) and
     * `parents` (`question_id` => 12). Answers with `text`.
     */
    public function translate(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();

        $text = new FormText(
            (int) KRequest::getInt('langType', 0),
            (int) KRequest::getInt('id', 0),
            $this->getRaw('text'),
            \trim(\strip_tags($this->getRaw('title'))),
            \array_map('strval', \array_filter($this->getList('others'), 'is_string')),
            \array_map('intval', \array_filter($this->getList('parents'), 'is_numeric'))
        );

        try {
            $response = ConfigboxApiResponse::ok(['text' => Cbx::get(FormTranslator::class)->translate($text, (string) KRequest::getString('language', ''))]);
        } catch (ValidationException $e) {
            $response = ConfigboxApiResponse::validationFailed('TRANSLATION_REFUSED', $e->getMessage());
        }

        $response->send();
    }

    protected function getRaw(string $name): string
    {
        $value = KRequest::getVar($name, '', 'METHOD', 'raw');

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getList(string $name): array
    {
        $values = \json_decode($this->getRaw($name), true);
        $list = [];

        foreach (\is_array($values) ? $values : [] as $key => $value) {
            $list[(string) $key] = $value;
        }

        return $list;
    }
}
