<?php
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
class KenedoPropertySecret extends KenedoPropertyString {

	/**
	 * The type's template places `helpText` itself.
	 * @return bool
	 */
	protected function rendersHelpTextItself() {
		return true;
	}


	/** Values shorter than this show no ending - four characters would give away too much of them. */
	const MIN_LENGTH_FOR_ENDING = 12;

	/** The request key (input name + this) the Remove button sets to 1. */
	const CLEAR_SUFFIX = '__secret_clear';

	/** A secret is never returned by the API, whatever the definition says. */
	function isApiSensitive() {
		return true;
	}

	/** Never in the form's data-record attribute. */
	public function redactRecordForClient($record) {
		if (isset($record->{$this->propertyName})) {
			$record->{$this->propertyName} = '';
		}
	}

	/**
	 * Empty means "keep what is stored" (NULL); anything else is the new value, encrypted when the
	 * definition says so.
	 */
	function getDataFromRequest(&$data) {

		$value = KRequest::getVar($this->propertyName, NULL, 'METHOD', 'raw');
		$value = is_scalar($value) ? trim((string) $value) : '';

		// Remove (a field that is not required): the stored value is cleared. Checked first: a store
		// through the entity API pipeline (the admin form's too) seeds the request with the stored
		// record, so the field itself reads as the stored value when the form did not post it.
		if (KRequest::getVar($this->propertyName.self::CLEAR_SUFFIX, '', 'METHOD', 'raw') === '1' && $this->getPropertyDefinition('removable', !$this->isRequired())) {
			$data->{$this->propertyName} = '';
			return true;
		}

		if ($value === '') {
			$data->{$this->propertyName} = NULL;
			return true;
		}

		$data->{$this->propertyName} = $this->getPropertyDefinition('encrypted') ? ConfigboxSecretStore::encrypt($value) : $value;

		return true;
	}

	function prepareForStorage(&$data) {
		return true;
	}

	/**
	 * Nothing submitted keeps the stored value. The base table needs nothing for that (updateObject()
	 * skips NULLs), but a side table (`storeExternally`) would be written NULL - so skip it there.
	 */
	function store(&$data) {
		if (!isset($data->{$this->propertyName}) && ($this->getPropertyDefinition('storeExternally') || $this->usesValueCallbacks())) {
			unset($data->{$this->propertyName});
			return true;
		}
		return parent::store($data);
	}

	/** Required: a stored value counts - an untouched form submits nothing for it. */
	function check($data) {

		if ($this->isRequired() && $this->applies($data)) {
			$value = isset($data->{$this->propertyName}) ? (string) $data->{$this->propertyName} : '';
			if ($value === '' && $this->getStoredValue($data) === '') {
				throw KenedoValidationException::forProperty($this, KText::sprintf('Field %s cannot be empty.', $this->propertyDefinition['label']));
			}
		}

		return true;
	}

	/** A listing never shows a secret - only whether one is stored. */
	function getOutputValueFromRecordData($record) {
		$value = isset($record->{$this->propertyName}) ? (string) $record->{$this->propertyName} : '';
		return ($value === '') ? '' : KText::_('COMMERCE2_SECRET_STORED', 'Stored');
	}

	/**
	 * What the form says about the stored value.
	 *
	 * @return string|null null: none stored; '': stored (too short to show an ending); '1234': stored, its ending
	 */
	public function getFormState() {
		$value = isset($this->data->{$this->propertyName}) ? (string) $this->data->{$this->propertyName} : '';
		if ($value === '') {
			return null;
		}
		return self::getEnding($this->getPropertyDefinition('encrypted') || ConfigboxSecretStore::isEncrypted($value) ? (string) ConfigboxSecretStore::decrypt($value) : $value);
	}

	/**
	 * The stored value of the record $data stands for, as stored (for check()).
	 *
	 * @param object $data
	 * @return string
	 */
	protected function getStoredValue($data) {
		if (empty($data->{$this->model->getTableKey()})) {
			return '';
		}
		$record = $this->model->getRecord((int) $data->{$this->model->getTableKey()});
		return ($record && isset($record->{$this->propertyName})) ? (string) $record->{$this->propertyName} : '';
	}

	/**
	 * @param string $plain
	 * @return string the last four characters, or '' for a short value
	 */
	public static function getEnding($plain) {
		$plain = (string) $plain;
		return (strlen($plain) >= self::MIN_LENGTH_FOR_ENDING) ? substr($plain, -4) : '';
	}

	/**
	 * The Check button of a key (definition setting `keyCheck`) and the place its answer goes.
	 *
	 * The button posts to the given controller task with `params` plus `key` - the value typed into the
	 * field when it is open and not empty, nothing otherwise, so the task checks the stored key. The
	 * task answers {ok: bool, message: string} (admin.js shows it; the key never comes back).
	 *
	 * @param array $keyCheck controller, task, params (array), label (optional)
	 * @return string HTML
	 */
	public static function renderCheckButton(array $keyCheck) {

		$label = !empty($keyCheck['label']) ? (string) $keyCheck['label'] : KText::_('KENEDO_SECRET_CHECK', 'Check key');
		$params = (isset($keyCheck['params']) && is_array($keyCheck['params'])) ? $keyCheck['params'] : array();

		$html = '<div class="cb-secret-check mt-2 d-flex align-items-start gap-2 flex-wrap">';
		$html .= '<button type="button" class="btn btn-sm btn-outline-secondary trigger-check-secret"'
			.' data-controller="'.hsc((string) $keyCheck['controller']).'"'
			.' data-task="'.hsc((string) $keyCheck['task']).'"'
			.' data-params="'.hsc(json_encode((object) $params)).'">'
			.'<span class="cb-idle"><span class="fa fa-plug me-1" aria-hidden="true"></span>'.hsc($label).'</span>'
			.'<span class="cb-busy-label"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>'.hsc(KText::_('KENEDO_SECRET_CHECKING', 'Checking…')).'</span>'
			.'</button>';
		$html .= '<div class="cb-secret-check-result small" role="status" aria-live="polite"></div>';
		$html .= '</div>';

		return $html;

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
	 */
	public static function renderSecretInput($id, $name, $state, $multiline = false, $removable = false) {

		$html = '';
		$inputClass = 'form-control cb-secret-input';
		$disabled = '';

		if ($state !== null) {
			$stored = ($state === '')
				? KText::_('COMMERCE2_SECRET_STORED', 'Stored')
				: sprintf(KText::_('COMMERCE2_SECRET_STORED_ENDING', 'Stored - ends in %s'), "\u{2027}\u{2027}\u{2027}\u{2027}".$state);
			$html .= '<div class="cb-secret-stored d-flex align-items-center gap-2">';
			$html .= '<span class="form-control-plaintext cb-secret-stored-text"><span class="fa fa-lock me-1" aria-hidden="true"></span>'.hsc($stored).'</span>';
			$html .= '<button type="button" class="btn btn-sm btn-outline-secondary trigger-replace-secret" aria-controls="'.hsc($id).'">'.hsc(KText::_('COMMERCE2_SECRET_REPLACE', 'Replace')).'</button>';
			if ($removable) {
				$html .= '<button type="button" class="btn btn-sm btn-outline-danger trigger-remove-secret">'.hsc(KText::_('COMMERCE2_SECRET_REMOVE', 'Remove')).'</button>';
				$html .= '<input type="hidden" class="cb-secret-clear" name="'.hsc($name.self::CLEAR_SUFFIX).'" value="" disabled />';
			}
			$html .= '</div>';
			if ($removable) {
				$html .= '<div class="form-text cb-secret-removed d-none">'.hsc(KText::_('COMMERCE2_SECRET_REMOVED', 'Removed when you save.')).'</div>';
			}
			$inputClass .= ' d-none';
			$disabled = ' disabled';
		}

		$placeholder = ($state !== null) ? ' placeholder="'.hsc(KText::_('COMMERCE2_SECRET_REPLACE_PLACEHOLDER', 'Enter the new value')).'"' : '';

		if ($multiline) {
			$html .= '<textarea class="'.$inputClass.'" id="'.hsc($id).'" name="'.hsc($name).'" rows="3" autocomplete="off" spellcheck="false"'.$placeholder.$disabled.'></textarea>';
		}
		else {
			$html .= '<input class="'.$inputClass.'" type="password" id="'.hsc($id).'" name="'.hsc($name).'" value="" autocomplete="new-password"'.$placeholder.$disabled.' />';
		}

		return '<div class="cb-secret-field'.(($state !== null) ? ' cb-secret-field--stored' : '').'">'.$html.'</div>';
	}

}
