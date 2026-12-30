<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxCommerce2OrderMail;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeptElsewhere;
use Rovexo\CbxCore\Framework\Properties\Storing\PlainArrays;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;
use Rovexo\CbxCore\Sales\Commerce\TextsPerLanguage;
use stdClass;

use function array_keys;
use function defined;
use function in_array;
use function is_array;
use function is_scalar;

defined('CB_VALID_ENTRY') or die();

/**
 * The e-mails of Commerce orders (ConfigboxCommerce2OrderMail): per kind a switch, and a subject and a text per
 * active language.
 *
 * No column - kept in the Commerce 2 settings under `order_mail_<kind>` ('0' = off; a kind never set is on),
 * `order_mail_<kind>_subject_<tag>` and `order_mail_<kind>_text_<tag>`. An empty text means "send the built-in
 * one", so the built-in text shows as the input's placeholder.
 *
 * On a record: `array(<kind> => array('enabled' => '1'|'0', 'texts' => array(<tag> => array('subject' => ...,
 * 'text' => ...))))`. A write takes the same shape; what is left out stays as it is.
 *
 * @see ConfigboxCommerce2OrderMail
 */
#[LegacyName('KenedoPropertyOrdermails')]
class OrdermailsProperty extends KenedoProperty
{
    use KeptElsewhere;

    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/orderMails::initOnce'];
    }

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
            'description' => 'Kind of e-mail => its switch and texts.',
            'additionalProperties' => [
                'type' => 'object',
                'properties' => [
                    'enabled' => ['type' => 'string', 'enum' => ['0', '1'], 'description' => '1: the e-mail is sent, 0: it is not.'],
                    'texts' => [
                        'type' => 'object',
                        'description' => 'Language tag (e.g. en-GB) => subject and text. Empty sends the built-in one.',
                        'additionalProperties' => [
                            'type' => 'object',
                            'properties' => [
                                'subject' => ['type' => 'string', 'description' => 'The subject line. Empty sends the built-in subject.'],
                                'text' => ['type' => 'string', 'description' => 'What the mail says under its heading. Empty sends the built-in text.'],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * The form posts `<name>[<kind>][enabled]` (a hidden 0 before the checkbox) and
     * `<name>[<kind>][texts][<tag>][subject|text]`. Nothing posted leaves everything alone.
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

        $data->{$this->propertyName} = $this->clean(Cbx::get(Request::class)->getArray($this->propertyName));
    }

    /**
     * Writes what differs from what is stored - saving a form untouched writes nothing.
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $value = $data->{$this->propertyName} ?? null;
        unset($data->{$this->propertyName});

        if ($value === null) {
            return true;
        }

        $texts = Cbx::get(TextsPerLanguage::class);

        foreach ($this->clean($value) as $kind => $entry) {
            if (isset($entry['enabled']) && $entry['enabled'] !== (ConfigboxCommerce2OrderMail::isEnabled($kind) ? '1' : '0')) {
                Cbx::get(CommerceSettings::class)->set('order_mail_'.$kind, $entry['enabled']);
            }

            $texts->write('order_mail_'.$kind.'_', ['subject', 'text'], $entry['texts'] ?? []);

        }

        return true;
    }

    /**
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $texts = Cbx::get(TextsPerLanguage::class);
        $value = [];

        foreach (array_keys(ConfigboxCommerce2OrderMail::getKinds()) as $kind) {
            $value[$kind] = [
                'enabled' => ConfigboxCommerce2OrderMail::isEnabled($kind) ? '1' : '0',
                'texts' => $texts->read('order_mail_'.$kind.'_', ['subject', 'text']),
            ];
        }

        $data->{$this->propertyName} = $value;
    }

    /**
     * @param mixed $value
     * @return array<array-key, array{enabled?: string, texts?: array<array-key, array<string, string>>}> Known kinds only; enabled as '0'/'1'; texts trimmed
     */
    protected function clean($value)
    {
        $value = Cbx::get(PlainArrays::class)->of($value);
        $clean = [];

        foreach (array_intersect_key(is_array($value) ? $value : [], ConfigboxCommerce2OrderMail::getKinds()) as $kind => $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $clean[$kind] = [];

            if (isset($entry['enabled']) && is_scalar($entry['enabled'])) {
                $clean[$kind]['enabled'] = in_array((string) $entry['enabled'], ['1', 'true', 'on'], true) ? '1' : '0';
            }

            $texts = Cbx::get(TextsPerLanguage::class)->clean($entry['texts'] ?? null, ['subject', 'text']);

            if ($texts) {
                $clean[$kind]['texts'] = $texts;
            }

        }

        return $clean;
    }
}
