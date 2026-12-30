<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Payment\Models;

use Commerce2PaymentProviderRegistry;
use Commerce2PaymentService;
use Commerce2ProviderSecrets;
use ConfigboxCommerceHelper;
use ConfigboxRecordPaymentProvider;
use ConfigboxWritePaymentProvider;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Models\PaymentProviderModel as ConfigboxModelPaymentProvider;
use stdClass;

use function array_map;
use function in_array;
use function mb_substr;
use function method_exists;
use function natcasesort;
use function property_exists;
use function strtoupper;
use function trim;

/**
 * ConfigboxModelPaymentProvider — an enabled/configured payment-provider instance for this shop (cbx_payment
 * _provider). Admin CRUD via getPropertyDefinitions(); the storefront reads the published rows to build the
 * checkout's payment options.
 *
 * Replaces the legacy "payment method row + serialized INI params" with a typed model: `provider_key` picks a
 * pluggable provider (folders under payment_providers/, listed by Commerce2PaymentProviderRegistry), and
 * `settings` is that provider's per-shop config as JSON. Country/customer-class filter columns are reserved
 * (nullable) for the eligibility resolver — the same "hook now, enforce later" pattern the spec uses.
 *
 * @see Commerce2PaymentProviderRegistry
 * @see docs/cb4-specs/com_configbox_commerce2_payment_plan.md §2, §5
  * @method ConfigboxRecordPaymentProvider|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordPaymentProvider[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWritePaymentProvider getDataFromRequest()
 */
#[LegacyName('ConfigboxModelPaymentProvider')]
class PaymentProviderModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'paymentprovider';

    /** The names' type in #__cbx_strings */
    public const TITLE_LANG_TYPE = 142;

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'payment-provider';
    }

    public function getTableName()
    {
        return '#__cbx_payment_provider';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
            'positionList' => 10, 'canSortBy' => true, 'positionForm' => 10000,
        ];

        // The pluggable provider this row configures — a static dropdown of the discovered provider folders.
        $propDefs['provider_key'] = [
            'name' => 'provider_key', 'dataType' => 'varchar(64)',
            'label' => KText::_('COMMERCE2_PAYMENT_LABEL_PROVIDER'),
            'tooltip' => KText::_('COMMERCE2_PAYMENT_TOOLTIP_PROVIDER'),
            'type' => 'dropdown',
            'choices' => self::getProviderChoices(),
            // A new one starts with nothing chosen - not with whichever provider comes first by name
            'placeholder' => KText::_('COMMERCE2_PAYMENT_CHOOSE_PROVIDER', 'Choose a provider'),
            'required' => 1,
            'makeEditLink' => true, 'component' => 'com_configbox', 'controller' => 'adminpaymentproviders',
            'positionList' => 20, 'positionForm' => 20000,
            'apiTitle' => 'Provider key',
            'apiDescription' => 'Identifier of the connector implementation this record configures. Must match a connector the store ships.',
        ];

        // What buyers read at checkout, per language. The table's column `title` stays as a copy of the main
        // language's name (store()), for code that reads the row as it is.
        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('COMMERCE2_PAYMENT_LABEL_TITLE'),
            'tooltip' => KText::_('COMMERCE2_PAYMENT_TOOLTIP_TITLE'),
            'type' => 'translatable', 'stringTable' => '#__cbx_strings', 'langType' => self::TITLE_LANG_TYPE,
            'required' => 0, 'addSearchBox' => true,
            'positionList' => 30, 'positionForm' => 30000,
            'apiTitle' => 'Name',
            'apiDescription' => 'The name of the payment method as customers read it at checkout, one per language (`title_en_GB`, `title_de_DE`, …). A language without one shows the name of the store\'s main language; left empty there as well, the connector\'s own name is taken when the record is saved. Changing it changes the checkout from then on; an order keeps the payment method by its `provider_key`.',
        ];

        $propDefs['published'] = [
            'name' => 'published', 'dataType' => 'tinyint(1)', 'label' => KText::_('Published'),
            'type' => 'boolean', 'default' => 0, 'addDropdownFilter' => true,
            'positionList' => 40, 'positionForm' => 40000,
        ];

        $propDefs['test_mode'] = [
            'name' => 'test_mode', 'label' => KText::_('COMMERCE2_PAYMENT_LABEL_TEST_MODE'),
            'type' => 'boolean', 'default' => 1, 'addDropdownFilter' => true,
            'positionList' => 50, 'positionForm' => 50000,
            'apiTitle' => 'Test mode',
            'apiDescription' => 'Whether the provider runs against its sandbox. Payments taken in test mode are not real.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'label' => KText::_('Ordering'),
            'type' => 'number', 'numberType' => 'integer', 'default' => 0,
            'canSortBy' => true, 'positionForm' => 60000,
        ];

        // Per-provider config (API keys etc.) as JSON. The admin form renders the provider's own settings.php
        // partial (via the commerce2providersettings property type) and harvests only the provider's declared
        // keys on save. Not shown in the list - and apiSensitive, because these ARE the provider credentials:
        // before the flag, a read-scope API token got Stripe secret keys back from GET /payment-provider/{id}.
        $propDefs['settings'] = [
            'name' => 'settings', 'dataType' => 'longtext', 'label' => KText::_('COMMERCE2_PAYMENT_LABEL_SETTINGS'),
            'type' => 'commerce2providersettings', 'required' => 0, 'default' => null, 'apiSensitive' => true, 'hideAdminLabel' => true,
            'positionForm' => 70000,
            'apiDescription' => 'The provider\'s credentials and options (API keys, webhook secret, test mode), as the provider\'s form sets them.',
        ];

        // Reserved eligibility filters (country_codes, customer_class) are engine-owned columns for the future
        // eligibility resolver — deliberately NO property (they stay NULL, and don't clutter the admin form),
        // mirroring how the snapshot/JSON columns are handled elsewhere.

        $propDefs['created_at'] = [
            'name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'canSortBy' => true, 'positionList' => 90, 'positionForm' => 900000,
            'label' => KText::_('COMMERCE2_LABEL_CREATED_AT', 'Created'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_AT', 'When this record was first written. Set once, on insert, and maintained automatically - never send it.'),
        ];
        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 900100,
            'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.'),
        ];

        return $propDefs;
    }

    /**
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage($data)
    {
        $this->completeTitles($data);
        // Secrets: a blank one keeps the stored value, every one is stored encrypted (Commerce2ProviderSecrets).
        if (isset($data->settings) && !empty($data->provider_key)) {
            $data->settings = Commerce2ProviderSecrets::merge($data->provider_key, $data->settings, !empty($data->id) ? (int) $data->id : 0);
        }
        ConfigboxCommerceHelper::stampTimestamps($data);
        return parent::prepareForStorage($data);
    }

    /**
     * Gives every active language's name a value the translatable property can store:
     *  - what was sent for the language, also an empty one (the name of the main language is shown then);
     *  - a plain `title` from code that knows no languages counts for all of them;
     *  - a language nothing was said about keeps the name it has;
     *  - without a name in the main language, the provider's own name is taken, in each language's words.
     *
     * @param stdClass $data
     * @return void
     */
    protected function completeTitles($data)
    {

        $tags = KenedoLanguageHelper::getActiveLanguageTags();
        $stored = !empty($data->id) ? (self::getStoredTitles([(int) $data->id])[(int) $data->id] ?? []) : [];
        $sent = [];

        foreach ($tags as $tag) {
            $key = KenedoLanguageHelper::getTranslationKey('title', $tag);
            if (isset($data->{$key})) {
                $sent[$tag] = trim((string) $data->{$key});
            }
        }

        $plain = (isset($data->title) && !$sent) ? trim((string) $data->title) : '';
        $titles = [];

        foreach ($tags as $tag) {
            $titles[$tag] = isset($sent[$tag]) ? $sent[$tag] : (($plain !== '') ? $plain : (string) ($stored[$tag] ?? ''));
        }

        $mainTag = KenedoLanguageHelper::getMainLanguageTag();

        if (!empty($data->provider_key) && (string) ($titles[$mainTag] ?? '') === '') {
            $provider = Commerce2PaymentProviderRegistry::getProvider($data->provider_key);
            $currentTag = KText::getLanguageTag();
            foreach ($titles as $tag => $title) {
                if ($title === '') {
                    KText::setLanguage($tag);
                    $titles[$tag] = $provider ? (string) $provider->getTitle() : (string) $data->provider_key;
                }
            }
            KText::setLanguage($currentTag);
        }

        foreach ($titles as $tag => $title) {
            $data->{KenedoLanguageHelper::getTranslationKey('title', $tag)} = $title;
        }
    }

    /**
     * @param stdClass $data
     * @return bool
     */
    public function store($data)
    {

        // The form of a provider without settings of its own (Pay on invoice) sends none: what is stored stays
        if (property_exists($data, 'settings') == false) {
            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery('SELECT `settings` FROM `#__cbx_payment_provider` WHERE `id` = :id AND `provider_key` = :key', ['id' => (int) ($data->id ?? 0), 'key' => (string) ($data->provider_key ?? '')]);
            $data->settings = $db->loadResult() ?: null;
        }

        $result = parent::store($data);

        // The row's own copy of the name, in the main language
        $key = KenedoLanguageHelper::getTranslationKey('title', KenedoLanguageHelper::getMainLanguageTag());

        if (!empty($data->id) && isset($data->{$key})) {
            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery('UPDATE `#__cbx_payment_provider` SET `title` = :title WHERE `id` = :id', ['title' => mb_substr((string) $data->{$key}, 0, 255), 'id' => (int) $data->id]);
            $db->query();
        }

        return $result;
    }

    /**
     * @param int[] $ids
     * @return array<int, array<string, string>> provider id => language tag => name, without empty ones
     */
    protected static function getStoredTitles(array $ids)
    {

        if (!$ids) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery(
            "SELECT `key`, `language_tag`, `text` FROM `#__cbx_strings` WHERE `type` = :type AND `key` IN (:ids) AND `text` != ''",
            ['type' => self::TITLE_LANG_TYPE, 'ids' => array_map('intval', $ids)]
        );

        $titles = [];
        foreach ((array) $db->loadObjectList() as $row) {
            $titles[(int) $row->key][$row->language_tag] = (string) $row->text;
        }

        return $titles;
    }

    /**
     * A method's name in the reader's language (KText's current one): for texts written for one person, such as an
     * order e-mail in the recipient's language.
     *
     * @param stdClass $row cbx_payment_provider row
     * @return string
     */
    public static function getTitleForReader($row)
    {
        $rows = self::withTitles([clone $row]);
        return (string) $rows[0]->title;
    }

    /**
     * Puts the name in the reader's language into each row's `title`: the language's, else the main language's
     * (as every translatable text falls back), else the row's own copy.
     *
     * @param stdClass[] $rows cbx_payment_provider rows
     * @return stdClass[]
     */
    protected static function withTitles(array $rows)
    {

        $titles = self::getStoredTitles(array_map(function ($row) {
            return (int) $row->id;
        }, $rows));
        $languageTag = KText::getLanguageTag();
        $mainTag = KenedoLanguageHelper::getMainLanguageTag();

        foreach ($rows as $row) {
            $own = $titles[(int) $row->id] ?? [];
            $row->title = $own[$languageTag] ?? $own[$mainTag] ?? (string) $row->title;
        }

        return $rows;
    }

    /**
     * The name of a payment method in the reader's language, by its provider key - what a document names as its way of
     * payment. The published row first, also an unpublished one (an order keeps the method it was paid with).
     *
     * @param string $providerKey
     * @return string '' when the store has no such method
     */
    public function getTitleForKey($providerKey)
    {

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('SELECT * FROM `#__cbx_payment_provider` WHERE `provider_key` = :key ORDER BY `published` DESC, `id` LIMIT 1', ['key' => (string) $providerKey]);
        $row = $db->loadObject();

        if (!$row) {
            return '';
        }

        $rows = self::withTitles([$row]);
        return trim((string) $rows[0]->title);
    }

    /**
     * The published provider rows for the storefront checkout (a provider must also be currently installed +
     * configured to appear). Ordered.
     *
     * @param bool   $forAgents Include the methods that only take AI agents' delegated payments
     * @param string $currency  The ISO code the order will be in: a provider that names its currencies (getCurrencies(),
     *                          asked for with method_exists()) and not this one is left out. '' for any.
     *
     * @return stdClass[]
     */
    public function getEnabledProviders($forAgents = false, $currency = '')
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_payment_provider` WHERE `published` = 1 ORDER BY `ordering`, `id`');
        $rows = $db->loadObjectList();
        if (!$rows) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $provider = Commerce2PaymentProviderRegistry::getProvider($row->provider_key);
            if (!$provider) {
                continue; // folder removed since it was enabled — hide it rather than error the checkout
            }
            $settings = Commerce2PaymentService::settingsOf($row);
            if ($provider->isConfigured($settings) == false) {
                continue; // half-configured — don't offer it
            }
            // A method that only takes AI agents' delegated payments has nothing to show a person.
            if (!$forAgents && method_exists($provider, 'isAgentOnly') && $provider->isAgentOnly($settings)) {
                continue;
            }
            // A method for some currencies only (TWINT: Swiss francs)
            $currencies = ($currency !== '' && method_exists($provider, 'getCurrencies')) ? (array) $provider->getCurrencies($settings) : [];
            if ($currencies && !in_array(strtoupper($currency), array_map('strtoupper', $currencies), true)) {
                continue;
            }
            $out[] = $row;
        }
        return self::withTitles($out);
    }

    /**
     * A single enabled provider row by id (storefront guard: only a published, installed, configured provider
     * is honoured). Returns null otherwise.
     *
     * @param int $id
     * @return stdClass|null
     */
    public function getEnabledProvider($id)
    {
        $id = (int) $id;
        if ($id === 0) {
            return null;
        }
        foreach ($this->getEnabledProviders() as $row) {
            if ((int) $row->id === $id) {
                return $row;
            }
        }
        return null;
    }

    /**
     * @return array<string, string> provider_key => title, for the admin dropdown
     */
    protected static function getProviderChoices()
    {
        $choices = [];
        foreach (Commerce2PaymentProviderRegistry::getProviderKeys() as $key) {
            $provider = Commerce2PaymentProviderRegistry::getProvider($key);
            $choices[$key] = $provider ? $provider->getTitle() : $key;
        }
        // By name, so adding and editing list them alike (the registry's order is the folders' order on disk)
        natcasesort($choices);
        return $choices;
    }

}
