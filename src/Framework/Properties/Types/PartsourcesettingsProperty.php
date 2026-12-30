<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Modules\ModuleKind;
use Rovexo\CbxCore\Framework\Properties\Modules\ModuleKinds;
use Rovexo\CbxCore\Framework\Properties\Modules\ModuleSettings;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use stdClass;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The settings blob of a part source - the ONE writer of the `settings` column, the way
 * KenedoPropertyPaymentmethodparams is the one writer of a payment method's params.
 *
 * The per-field form rows are `providersetting` properties with `settingsRegistry => 'parts'`;
 * they render and never write. This property collects their posted values for the chosen adapter
 * and builds the blob through ConfigboxProviderSettings, where secrets get encrypted at rest and a
 * blank secret keeps its stored value.
 */
#[LegacyName('KenedoPropertyPartsourcesettings')]
class PartsourcesettingsProperty extends KenedoProperty
{
    /**
     * Which kind of module these settings are for (ModuleKinds).
     *
     * @return string
     */
    protected function getRegistryName()
    {
        return Settings::of($this)->getText('settingsRegistry') ?: 'parts';
    }

    /**
     * @return ModuleKind
     */
    protected function getKind()
    {
        return Cbx::get(ModuleKinds::class)->get($this->getRegistryName());
    }

    /**
     * The settings hold credentials; the browser's list of changes has no use for them.
     *
     * @param object $record
     * @return void
     */
    public function redactRecordForClient($record)
    {
        if (isset($record->{$this->propertyName})) {
            $record->{$this->propertyName} = '';
        }
    }

    /**
     * @param object $data
     * @return string What is stored for the chosen module, '' for a new record and for one that had another module
     */
    protected function getStoredBlob($data)
    {
        $kind = $this->getKind();

        return Cbx::get(ModuleSettings::class)->findStored(
            (string) $this->model->getTableName(),
            (string) $this->propertyName,
            $kind->keyField,
            $kind->keepsSeveral() ? null : (string) ($data->{$kind->keyField} ?? ''),
            (int) ($data->id ?? 0)
        );
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $data->{$this->propertyName} = $this->readSentSettings($data) ?? KRequest::getVar($this->propertyName, '');
    }

    /**
     * @param object $data
     * @return string|null The chosen module's settings as they are stored; null where the request has none of its inputs
     */
    protected function readSentSettings($data)
    {
        $kind = $this->getKind();
        $settings = Cbx::get(ModuleSettings::class);

        $key = (string) ($data->{$kind->keyField} ?? '');
        $fields = $kind->has($key) ? $kind->getFields($key) : [];
        $sent = $settings->readSent($fields, $kind->inputPrefix . $key . '_');

        if ($sent === []) {
            return null;
        }

        $stored = $this->getStoredBlob($data);
        $complete = $settings->complete($fields, $sent, $stored);
        $complete = $settings->fillFrom($complete, $kind->getPreset($key, $complete['preset'] ?? ''));

        return $settings->write($fields, $complete, $stored);
    }

    /**
     * Nobody types the settings as one text: the form's rows are `providersetting` fields.
     *
     * @return string
     */
    public function getBodyAdmin()
    {
        return '';
    }

    /**
     * @return bool
     */
    public function usesWrapper()
    {
        return false;
    }

    /**
     * @param object $data
     * @return bool
     */
    public function check($data)
    {
        return true;
    }
}
