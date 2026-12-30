<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Translation\LanguageOverview;
use Rovexo\CbxCore\Catalog\Translation\Preview\PreviewPlaces;
use Rovexo\CbxCore\Catalog\Translation\Preview\PreviewSession;
use Rovexo\CbxCore\Catalog\Translation\TranslationModel;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlan;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Commerce\MailLinks;

/**
 * Checking translations in the shop: the parts bar and panel, and editor, which the list in the back office
 * (ConfigboxViewAdminlanguages) shows as well. The texts come by script: configbox/translationPreview, configbox/translationTexts.
 */
#[LegacyName('ConfigboxViewAdmintranslationtexts')]
class TranslationTextsView extends KenedoView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admintranslationtexts';

    public $component = 'com_configbox';

    public $controllerName = 'admintranslationtexts';

    public ?TranslationPlan $plan = null;

    public string $languageName = '';

    public string $sourceName = '';

    /** @var string "Anthropic · Claude Sonnet 5": what translates at once */
    public string $modelName = '';

    public bool $modelIsUsable = false;

    public string $urlModel = '';

    public bool $showsOriginal = false;

    /** @var string light, dark or auto: the administrator's in the back office */
    public string $scheme = 'auto';

    /** @var array{number: int, count: int, previous: string, next: string, open: string, openTitle: string, openCount: int} */
    public array $way = ['number' => 0, 'count' => 0, 'previous' => '', 'next' => '', 'open' => '', 'openTitle' => '', 'openCount' => 0];

    /** @var list<array{title: string, url: string}> */
    public array $products = [];

    /** @var string The list in the back office, with what no page of the shop shows */
    public string $urlList = '';

    public function getDefaultModel()
    {
        return null;
    }

    public function prepare(TranslationPlan $plan, int $productId): void
    {
        $overview = Cbx::get(LanguageOverview::class);
        $session = Cbx::get(PreviewSession::class);
        $places = Cbx::get(PreviewPlaces::class);
        $model = Cbx::get(TranslationModel::class);
        $this->plan = $plan;
        $this->languageName = $overview->getName($plan->to);
        $this->sourceName = $overview->getName($plan->from);
        $this->modelName = $model->getName();
        $this->modelIsUsable = $model->isUsable();
        $this->urlModel = $model->getSettingsUrl();
        $this->showsOriginal = $session->showsOriginal();
        $this->scheme = $session->getScheme();
        $this->way = $places->getWay($plan, $productId);
        $this->products = $places->getProducts($plan);
        $this->urlList = Cbx::get(MailLinks::class)->getBackOfficeUrl('index.php?option=com_configbox&controller=adminlanguages&screen=review&language=' . $plan->to);
    }

    /**
     * @return array<string, string> Tag => name in the language of the back office, which the shop's page does not know
     */
    public function getLanguageNames(): array
    {
        $names = [];

        foreach (Cbx::get(LanguageOverview::class)->getAll() as $language) {
            $names[$language['tag']] = $language['name'];
        }

        return $names;
    }

    /**
     * @return array<string, string> For the script
     */
    public function getScriptTexts(): array
    {
        return [
            'message' => \sprintf(
                KText::_('CBX_TRANSLATE_MESSAGE_AGAIN', 'Translate the texts I sent back in %1$s (%2$s) again. Use the CBX tools and begin with cbx_translation_status.'),
                $this->languageName,
                $this->plan->to ?? ''
            ),
        ];
    }
}
