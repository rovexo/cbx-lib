<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxSecretStore;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Forms\SecretInput;
use Rovexo\CbxCore\Framework\Properties\Types\StringProperty as KenedoPropertyString;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function defined;
use function is_array;
use function is_scalar;
use function trim;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertySecret - a write-only value: an API key, a client secret, a signing secret, a password.
 *
 * Once stored it is never sent anywhere again:
 *
 * - **The form** shows "Stored - ends in ‧‧‧‧1234" (last four only, and nothing for a short value) and a
 *   Replace button (admin.js) that brings up an empty input. The input is disabled until then, so an
 *   untouched form posts nothing for it.
 * - **An empty submit keeps the stored value**: getDataFromRequest() hands on NULL, which storage leaves
 *   alone (updateObject() skips NULLs; a callback-stored field gets no storeValue call).
 * - **The API** never returns it: the type is always apiSensitive (the read schema marks it writeOnly;
 *   ConfigboxApiRecord::project() and listings strip it). Writes are accepted.
 * - **The form markup's data-record**, the listing cell and getOutputValueFromRecordData() never carry it.
 *
 * Definition settings on top of the string type's:
 *
 * | Setting | |
 * |---|---|
 * | `encrypted` | true: stored encrypted (ConfigboxSecretStore). Only where every reader decrypts - plaintext from before is read as it is and encrypted on its next save, so switching needs no migration. |
 * | `showOnNew` | true: a NEW record's form shows the value initData() put in (a generated secret the operator must copy into the other side) in clear, once. |
 * | `optionTags` `USE_TEXTAREA` | the replacement is entered in a textarea (extra headers). |
 * | `removable` | offer Remove (default: when not required). False where an empty value means something else (a webhook generates a new secret). |
 * | `keyCheck` | array(controller, task, params, label): a button that asks the service whether the key works (renderCheckButton()). |
 * | `helpText` | a line under the field that is always shown. |
 *
 * The same rendering serves the secrets inside the payment providers' settings blobs
 * (Commerce2ProviderSecrets::renderField(), the classic providersetting `secret` field):
 * renderSecretInput().
 *
 * @see docs/technical/property-types/secret.md
 */
#[LegacyName('KenedoPropertySecret')]
class SecretProperty extends KenedoPropertyString
{
    /**
     * Values shorter than this show no ending - four characters would give away too much of them.
     */
    public const MIN_LENGTH_FOR_ENDING = SecretInput::MIN_LENGTH_FOR_ENDING;

    /**
     * The request key (input name + this) the Remove button sets to 1.
     */
    public const CLEAR_SUFFIX = SecretInput::CLEAR_SUFFIX;

    /**
     * The type's template places `helpText` itself.
     * @return bool
     */
    protected function rendersHelpTextItself()
    {
        return true;
    }

    /**
     * A secret is never returned by the API, whatever the definition says.
     */
    public function isApiSensitive()
    {
        return true;
    }

    /**
     * Never in the form's data-record attribute.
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
     * Empty means "keep what is stored" (NULL); anything else is the new value, encrypted when the
     * definition says so.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        // Remove (a field that is not required): the stored value is cleared. Checked first: a store
        // through the entity API pipeline (the admin form's too) seeds the request with the stored
        // record, so the field itself reads as the stored value when the form did not post it.
        if ($this->readSent($this->propertyName.self::CLEAR_SUFFIX) === '1' && $this->getPropertyDefinition('removable', !$this->isRequired())) {
            $data->{$this->propertyName} = '';
            return;
        }

        $value = $this->readSent($this->propertyName);

        if ($value === '') {
            $data->{$this->propertyName} = null;
            return;
        }

        $data->{$this->propertyName} = $this->getPropertyDefinition('encrypted') ? ConfigboxSecretStore::encrypt($value) : $value;
    }

    /**
     * @param string $name
     * @return string
     */
    protected function readSent($name)
    {
        $value = KRequest::getVar($name, null, 'METHOD', 'raw');

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * The value is already as it should be stored, since it was read in.
     *
     * @param stdClass $data
     * @return void
     */
    public function prepareForStorage(&$data)
    {
    }

    /**
     * Nothing submitted keeps the stored value. The base table needs nothing for that (updateObject()
     * skips NULLs), but a side table (`storeExternally`) would be written NULL - so skip it there.
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        if (!isset($data->{$this->propertyName}) && ($this->getPropertyDefinition('storeExternally') || $this->usesValueCallbacks())) {
            unset($data->{$this->propertyName});
            return true;
        }

        return parent::store($data);
    }

    /**
     * Required: a stored value counts - an untouched form submits nothing for it.
     */
    public function check($data)
    {
        if ($this->isRequired() && $this->applies($data) && $this->readValue($data) === '' && $this->getStoredValue($data) === '') {
            throw KenedoValidationException::forProperty($this, KText::sprintf('Field %s cannot be empty.', Settings::of($this)->getText('label')));
        }

        return true;
    }

    /**
     * @param object|null $record
     * @return string
     */
    protected function readValue($record)
    {
        $value = $record->{$this->propertyName} ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * A listing never shows a secret - only whether one is stored.
     */
    public function getOutputValueFromRecordData($record)
    {
        return ($this->readValue($record) === '') ? '' : KText::_('COMMERCE2_SECRET_STORED', 'Stored');
    }

    /**
     * What the form says about the stored value.
     *
     * @return string|null null: none stored; '': stored (too short to show an ending); '1234': stored, its ending
     */
    public function getFormState()
    {
        $value = $this->readValue($this->data);
        if ($value === '') {
            return null;
        }

        $isEncrypted = $this->getPropertyDefinition('encrypted') || ConfigboxSecretStore::isEncrypted($value);

        return self::getEnding($isEncrypted ? (string) ConfigboxSecretStore::decrypt($value) : $value);
    }

    /**
     * The stored value of the record $data stands for, as stored (for check()).
     *
     * @param object $data
     * @return string
     */
    protected function getStoredValue($data)
    {
        $id = $this->readRecordId($data);

        return ($id === 0) ? '' : $this->readValue($this->model->getRecord($id));
    }

    /**
     * @param string|null $plain
     * @return string the last four characters, or '' for a short value
     */
    public static function getEnding($plain)
    {
        return Cbx::get(SecretInput::class)->getEnding((string) $plain);
    }

    /**
     * The Check button of a key (definition setting `keyCheck`) and the place its answer goes.
     *
     * @param array<string, mixed> $keyCheck controller, task, params (array), label (optional)
     * @return string HTML
     * @see SecretInput::renderCheckButton()
     */
    public static function renderCheckButton(array $keyCheck)
    {
        $texts = [];
        foreach (['controller', 'task', 'label'] as $key) {
            $texts[$key] = is_scalar($keyCheck[$key] ?? null) ? (string) $keyCheck[$key] : '';
        }

        $params = $keyCheck['params'] ?? [];

        return Cbx::get(SecretInput::class)->renderCheckButton($texts['controller'], $texts['task'], is_array($params) ? $params : [], $texts['label']);
    }

    /**
     * The input part of a secret field (what goes into .property-body). Everything that shows a secret
     * uses it, so the behaviour is the same on every form.
     *
     * @param string      $id
     * @param string      $name      the input's name
     * @param string|null $state     getFormState(): null none stored, '' stored, '1234' stored with its ending
     * @param bool        $multiline a textarea instead of an input
     * @param bool        $removable offer Remove (posts <name>__secret_clear=1; only fields that read it)
     * @return string HTML
     * @see SecretInput::render()
     */
    public static function renderSecretInput($id, $name, $state, $multiline = false, $removable = false)
    {
        return Cbx::get(SecretInput::class)->render((string) $id, (string) $name, ($state === null) ? null : (string) $state, (bool) $multiline, (bool) $removable);
    }
}
