<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxCommerce2PartnerMail;
use ConfigboxCommerce2SettingsFields;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeptElsewhere;
use Rovexo\CbxCore\Framework\Properties\Storing\PlainArrays;
use Rovexo\CbxCore\Sales\Commerce\TextsPerLanguage;
use stdClass;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The welcome e-mail a sales partner gets: a subject and a text per active language.
 *
 * No column and no table of its own - the texts are kept in the Commerce 2 settings under
 * `partner_welcome_subject_<language tag>` and `partner_welcome_body_<language tag>`, which is
 * where ConfigboxCommerce2PartnerMail::getWelcomeText() reads them. An empty text means "send the
 * built-in one", so the built-in text shows as the input's placeholder.
 *
 * On a record the value is `array(<language tag> => array('subject' => ..., 'body' => ...))` for
 * every active language, '' where the store wrote nothing. A write takes the same shape; a
 * language (or one of its two texts) that is left out stays as it is.
 *
 * @see ConfigboxCommerce2PartnerMail
 */
#[LegacyName('KenedoPropertyPartnerwelcometexts')]
class PartnerwelcometextsProperty extends KenedoProperty
{
    use KeptElsewhere;

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/partnersettings.css'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            'type' => 'object',
            'description' => 'Language tag (e.g. en-GB) => the welcome e-mail in that language. An empty subject or body sends the built-in text.',
            'additionalProperties' => [
                'type' => 'object',
                'properties' => [
                    'subject' => ['type' => 'string', 'description' => 'The e-mail\'s subject line. Empty sends the built-in subject.'],
                    'body' => ['type' => 'string', 'description' => 'The e-mail\'s text. Empty sends the built-in text.'],
                ],
            ],
        ];
    }

    /**
     * The inputs post `<name>[<language tag>][subject|body]`. Nothing posted at all means "not part
     * of this request" and leaves the texts alone.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        if (Cbx::get(Request::class)->getVar($this->propertyName) === null) {
            $data->{$this->propertyName} = null;
            return;
        }

        $data->{$this->propertyName} = $this->cleanTexts(Cbx::get(Request::class)->getArray($this->propertyName));
    }

    /**
     * Writes the texts that differ from what is stored - saving a form untouched writes nothing.
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $texts = $data->{$this->propertyName} ?? null;
        unset($data->{$this->propertyName});

        // Not sent - or sent while the store does not work with sales partners, when the form hides
        // the field and what it posts is not a choice anybody made.
        if ($texts === null || ConfigboxCommerce2SettingsFields::isDormantPartnerSetting($this->propertyName)) {
            return true;
        }

        Cbx::get(TextsPerLanguage::class)->write('partner_welcome_', ['subject', 'body'], $this->cleanTexts($texts));

        return true;
    }

    /**
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $data->{$this->propertyName} = Cbx::get(TextsPerLanguage::class)->read('partner_welcome_', ['subject', 'body']);
    }

    /**
     * @param mixed $texts
     * @return array<array-key, array<string, string>> language tag => array of 'subject' and/or 'body', each trimmed
     */
    protected function cleanTexts($texts)
    {
        return Cbx::get(TextsPerLanguage::class)->clean(Cbx::get(PlainArrays::class)->of($texts), ['subject', 'body']);
    }
}
