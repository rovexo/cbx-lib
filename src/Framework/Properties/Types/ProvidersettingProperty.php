<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxProviderSettings;
use ConfigboxSecretStore;
use Exception;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Modules\ModuleKind;
use Rovexo\CbxCore\Framework\Properties\Modules\ModuleKinds;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use stdClass;

use function array_column;
use function array_keys;
use function array_map;
use function defined;
use function is_object;
use function str_starts_with;
use function strlen;
use function substr;

defined('CB_VALID_ENTRY') or die();

/**
 * One payment-provider setting as a REAL form property (payments docs §15b).
 *
 * The payment-methods model declares one of these per provider config field, straight from the
 * registry's declarative getConfigFields() — so provider settings get the full framework: the
 * standard row chrome, tooltips, and above all `appliesWhen` on the provider select, which shows
 * and hides each provider's fields LIVE as the admin changes the choice. No save-first, no
 * hand-rendered sub-form.
 *
 * Storage is `layout`: these properties own no column and never appear in SQL, API schemas or
 * generated types. Their submitted values are collected by KenedoPropertyPaymentmethodparams,
 * which builds the method's params blob through ConfigboxProviderSettings (where secrets get
 * encrypted and blank secrets keep their stored value).
 */
#[LegacyName('KenedoPropertyProvidersetting')]
class ProvidersettingProperty extends KenedoProperty
{
    /**
     * The type's template places `helpText` itself.
     *
     * @return bool
     */
    protected function rendersHelpTextItself()
    {
        return true;
    }

    /**
     * @return string
     */
    public function getStorageKind()
    {
        return 'layout';
    }

    /**
     * No column of its own: nothing to select.
     *
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     * @return string[]
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        return [];
    }

    /**
     * And nothing to write into the base table on store.
     *
     * @param object $data
     * @return string[]
     */
    public function getDataKeysForBaseTable($data)
    {
        return [];
    }

    /**
     * Never a list column, never sortable - a form-only row.
     *
     * @return bool
     */
    public function usesWrapper()
    {
        return true;
    }

    /**
     * Which kind of module declares this setting: 'payments' (the default), 'parts', 'carriers' ... (ModuleKinds).
     *
     * @return string
     */
    public function getRegistry()
    {
        return Settings::of($this)->getText('settingsRegistry') ?: 'payments';
    }

    /**
     * @return ModuleKind
     */
    protected function getKind()
    {
        return Cbx::get(ModuleKinds::class)->get($this->getRegistry());
    }

    /**
     * @return string The key of the module this setting belongs to
     */
    protected function getModuleKey()
    {
        return Settings::of($this)->getText('providerKey');
    }

    /**
     * @deprecated The service ModuleKinds; a kind of the store is added there
     * @return array<string, array<string, mixed>> Kind => {blobProperty, inputPrefix, keyProperty, hasKey, getFields, getTitle, getProblem, getReady}
     */
    public static function getRegistryDefinitions()
    {
        return array_map(static fn (ModuleKind $kind): array => $kind->toArray(), Cbx::get(ModuleKinds::class)->getAll());
    }

    /**
     * @deprecated ModuleKinds::get()
     * @param string $registry
     * @return array<string, mixed>
     */
    public static function getRegistryDefinition($registry)
    {
        return Cbx::get(ModuleKinds::class)->get((string) $registry)->toArray();
    }

    /**
     * @return string The record's field with the settings
     */
    public function getBlobProperty()
    {
        return $this->getKind()->settingsField;
    }

    /**
     * The settings of this row's module as the record holds them: '' where they were entered for another module.
     *
     * @param object $data A record or form data
     * @return string
     */
    protected function getBlobFrom($data)
    {
        $kind = $this->getKind();

        return $kind->getOwnSettings($this->getModuleKey(), (string) ($data->{$kind->keyField} ?? ''), (string) ($data->{$this->getBlobProperty()} ?? ''));
    }

    /**
     * @return string The prefix of this setting's input name
     */
    public function getInputPrefix()
    {
        return $this->getKind()->inputPrefix;
    }

    /**
     * @return array<string, array<array-key, mixed>>
     *         The settings the module declares
     * @throws Exception For a module nobody knows
     */
    public function getConfigFields()
    {
        return $this->getKind()->getFields($this->getModuleKey());
    }

    /**
     * The module's own verdict on the stored settings; `problem` is '' when all is well.
     *
     * @return array{title: string, problem: string, ready: string}
     * @throws Exception For a module nobody knows
     */
    public function getConfigurationProblem()
    {
        return $this->getKind()->getState($this->getModuleKey(), $this->getBlobFrom($this->getShownRecord()), (int) ($this->getShownRecord()->id ?? 0));
    }

    /**
     * A setting row is a row of the form and no field of the record: what it put there would reach everybody who reads
     * the record, a program included. The form reads the settings instead (applies()), and the browser's copy of the
     * record gets the value in redactRecordForClient().
     *
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        parent::appendDataForGetRecord($data);
    }

    /**
     * The browser shows and hides rows by the form's data-record, so the setting's form value -
     * secrets as presence flags, a missing one at its default - goes onto THAT copy, and only that.
     *
     * @param object $record The client's copy
     * @return void
     */
    public function redactRecordForClient($record)
    {
        if (!isset($record->{$this->propertyName}) && isset($record->{$this->getBlobProperty()})) {
            $record->{$this->propertyName} = $this->getFormValueFrom($record);
        }
    }

    /**
     * A setting row's `appliesWhen` names other settings of the module (the session fields show for a session
     * login), which are not fields of the record. So the question is asked about a copy of the record that has them,
     * secrets as presence flags and a missing one at its default: a row does not flash before the script runs.
     *
     * @param object $data
     * @return bool
     */
    public function applies($data)
    {
        $prefix = $this->getInputPrefix() . $this->getModuleKey() . '_';
        $names = [];

        foreach (array_keys((array) $this->getPropertyDefinition('appliesWhen', [])) as $name) {
            if (str_starts_with((string) $name, $prefix) && !isset($data->$name)) {
                $names[] = (string) $name;
            }
        }

        if ($names === []) {
            return parent::applies($data);
        }

        $copy = clone $data;
        $settings = $this->getFormSettings($data);
        $defaults = array_column($this->findConfigFields(), 'default', 'name');

        foreach ($names as $name) {
            $setting = substr($name, strlen($prefix));
            $copy->$name = (string) $settings->get($setting, $defaults[$setting] ?? '');
        }

        return parent::applies($copy);
    }

    /**
     * The rendered value comes from the record's settings, secrets reduced to presence flags.
     *
     * @return string
     */
    public function getFormValue()
    {
        return $this->getFormValueFrom($this->getShownRecord());
    }

    /**
     * For a `secret` setting: what the form may say about it (KenedoPropertySecret::renderSecretInput()) -
     * null none stored, '' stored, '1234' stored with its last four. Decrypted here, on the server; the
     * form value itself stays the presence flag.
     *
     * @return string|null
     */
    public function getSecretFormState()
    {
        $pairs = ConfigboxProviderSettings::parseBlob($this->getBlobFrom($this->getShownRecord()));
        $stored = (string) ($pairs[Settings::of($this)->getText('settingName')] ?? '');

        return ($stored === '') ? null : SecretProperty::getEnding((string) ConfigboxSecretStore::decrypt($stored));
    }

    /**
     * @param object $data A record or form data with the settings
     * @return string
     */
    protected function getFormValueFrom($data)
    {
        $settings = Settings::of($this);

        return (string) $this->getFormSettings($data)->get($settings->getText('settingName'), $settings->getText('default'));
    }

    /**
     * @param object $data
     * @return KStorage What the form may know: '1' or '' for a secret
     */
    protected function getFormSettings($data)
    {
        return ConfigboxProviderSettings::readBlobForFormFromFields($this->getBlobFrom($data), $this->findConfigFields());
    }

    /**
     * @return array<string, array<array-key, mixed>>
     *         None for a module nobody knows (any more)
     */
    protected function findConfigFields()
    {
        try {
            return $this->getConfigFields();
        } catch (Exception) {
            return [];
        }
    }

    /**
     * @return object
     */
    protected function getShownRecord()
    {
        return is_object($this->data) ? $this->data : (object) [];
    }

    /**
     * No direct write: one field writes the settings of the record (PartsourcesettingsProperty,
     * PaymentmethodparamsProperty). Rows that wrote each their own would overwrite each other.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
    }

    /**
     * Requiredness is ADVISORY on provider settings: the marker renders, but a save never fails on
     * an empty one - an admin parks a half-configured method deliberately (credentials arrive
     * later), the status row names what is missing, and the checkout offering fail-closes on
     * isConfigured(). Enforcing here would also mis-fire on hidden providers' fields, which POST
     * empty by construction.
     *
     * @param object $data
     * @return bool
     */
    public function check($data)
    {
        return true;
    }
}
