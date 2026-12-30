<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxPaymentSecrets;
use ConfigboxPspHelper;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Properties\Modules\ModuleKinds;
use Rovexo\CbxCore\Framework\Properties\Modules\ModuleSettings;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use stdClass;

use function defined;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyPaymentmethodparams')]
class PaymentmethodparamsProperty extends KenedoProperty
{
    /**
     * @var KStorage data containing payment method parameters
     */
    public $settings;

    /**
     * The settings hold credentials of payment providers; the browser's list of changes has no use for them.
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
     * The record's stored settings as they are in the database (secrets encrypted) - for
     * ConfigboxPaymentSecrets::renderConnectorSecretInput(), which shows a stored secret's ending only.
     *
     * @return string
     */
    public function getStoredBlob()
    {
        return (string) ($this->data->{$this->propertyName} ?? '');
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        if (!empty($data->provider)) {
            $this->readProviderSettings($data);
        } elseif (!empty($data->connector_name)) {
            $this->readConnectorSettings($data);
        }
    }

    /**
     * @param object $data
     * @return void
     */
    protected function readProviderSettings($data)
    {
        $key = (string) ($data->provider ?? '');
        $kind = Cbx::get(ModuleKinds::class)->get('payments');

        if (!$kind->has($key)) {
            KLog::log('Payment method form: unknown provider "' . $key . '"', 'error');
            return;
        }

        $settings = Cbx::get(ModuleSettings::class);
        $fields = $kind->getFields($key);
        $sent = $settings->readSent($fields, $kind->inputPrefix . $key . '_');

        if ($sent === []) {
            $this->keepSettings($data, (array) ConfigboxPaymentSecrets::getSecretKeys('', $key));
            return;
        }

        $stored = $this->findStored($data, $kind->keyField, $key);
        $data->{$this->propertyName} = $settings->write($fields, $settings->complete($fields, $sent, $stored), $stored);
    }

    /**
     * A connector's settings have inputs with their plain names. A stored secret is not sent ("Stored - ends in ...");
     * its Remove button sends <name>__secret_clear.
     *
     * @param object $data
     * @return void
     */
    protected function readConnectorSettings($data)
    {
        $connector = (string) ($data->connector_name ?? '');
        $sent = [];
        $cleared = [];

        foreach (ConfigboxPspHelper::getPspConnectorSettingKeys($connector) as $name) {
            if (KRequest::getVar($name, null) !== null) {
                $sent[$name] = (string) KRequest::getString($name, '');
            }
            if (KRequest::getString($name . SecretProperty::CLEAR_SUFFIX, '') === '1') {
                $cleared[] = $name;
            }
        }

        if ($sent === [] && $cleared === []) {
            $this->keepSettings($data, (array) ConfigboxPaymentSecrets::getSecretKeys($connector));
            return;
        }

        $data->{$this->propertyName} = ConfigboxPaymentSecrets::buildConnectorBlob($connector, $sent, $cleared, $this->findStored($data, 'connector_name', $connector));
        ConfigboxPaymentSecrets::flushCache();
    }

    /**
     * For a request without the module's inputs: the settings as they were, or as a program sent them in one text.
     * Its secrets are encrypted then; those that are already stay as they are.
     *
     * @param object $data
     * @param string[] $secrets
     * @return void
     */
    protected function keepSettings($data, $secrets)
    {
        $data->{$this->propertyName} = ConfigboxPaymentSecrets::encryptBlobSecrets((string) KRequest::getVar($this->propertyName, ''), $secrets);
    }

    /**
     * @param object $data
     * @param string $keyField
     * @param string $key
     * @return string What is stored for this provider or connector; '' where the record had another one
     */
    protected function findStored($data, $keyField, $key)
    {
        return Cbx::get(ModuleSettings::class)->findStored((string) $this->model->getTableName(), (string) $this->propertyName, $keyField, $key, (int) ($data->id ?? 0));
    }
}
