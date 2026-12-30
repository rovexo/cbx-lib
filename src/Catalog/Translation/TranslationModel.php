<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use ConfigboxAiModels;
use Rovexo\CbxCore\Assistant\Advisor\Transport\ModelTransport;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Commerce\MailLinks;

/**
 * The AI model CBX translates with: the setting `ai_translation_model` in the AI settings. Every screen that says
 * which model is at work, and the translating itself, ask here.
 */
class TranslationModel
{
    public function __construct(protected Database $database, protected ModelTransport $transport, protected MailLinks $links)
    {
    }

    /**
     * @return string A model choice of ConfigboxAiModels
     */
    public function getChoice(): string
    {
        $stored = \trim((string) $this->database->getValue('SELECT `ai_translation_model` FROM `#__cbx_config_ai` WHERE `config_id` = 1'));

        return ($stored === '' || $stored === '0') ? ConfigboxAiModels::DEFAULT_CHOICE : $stored;
    }

    /**
     * @return string "Anthropic · Claude Sonnet 5"; the stored choice as it is when this version does not know it
     */
    public function getName(): string
    {
        $choice = $this->getChoice();

        return (string) (ConfigboxAiModels::getChoices(ConfigboxAiModels::USE_TRANSLATION)[$choice] ?? $choice);
    }

    /**
     * @return bool Whether it could translate now: the model is known and its provider's key is there
     */
    public function isUsable(): bool
    {
        return $this->transport->isUsable($this->getChoice());
    }

    /**
     * @return string Where it is changed: the settings with the group "Translations" open. A full back office address, also when an
     *                agent or the command line asks
     */
    public function getSettingsUrl(): string
    {
        return $this->links->getBackOfficeUrl('index.php?option=com_configbox&controller=adminconfig&open=ai_translation_start');
    }
}
