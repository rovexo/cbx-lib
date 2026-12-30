<?php

namespace Rovexo\CbxCore\Api\Controllers\Admin;

use ConfigboxApiHtmlHelper;
use ConfigboxApiResponse;
use ConfigboxApiTokenHelper;
use ConfigboxBackOfficeAccounts;
use ConfigboxOpenApiHelper;
use ConfigboxPostmanHelper;
use KRequest;
use KSession;
use Rovexo\CbxCore\Api\Keys\KeyHolder;
use Rovexo\CbxCore\Api\Keys\ServerKey;
use Rovexo\CbxCore\Api\Keys\StaffKeys;
use Rovexo\CbxCore\Cbx;
use ConfigboxEntityApiHelper;
use Rovexo\CbxCore\Api\Controllers\Admin\ApiTokensController as ConfigboxControllerAdminapitokens;
use Rovexo\CbxCore\Api\Models\ApiTokensModel as ConfigboxModelApiTokens;
use Rovexo\CbxCore\Api\Views\Admin\ApiTokensView as ConfigboxViewAdminapitokens;
use Rovexo\CbxCore\Api\Views\Admin\ApiTokenView as ConfigboxViewAdminapitoken;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function header;
use function json_encode;
use function mb_substr;
use function ob_clean;
use function sprintf;
use function strlen;
use function trim;

/**
 * Admin screen for API bearer tokens. The `admin` name prefix puts every inherited task behind
 * the host's core.manage gate (KenedoController::isAuthorized()).
 *
 * The staff's keys: every personal key and the store's. The other lists are controllers of their own on the same model:
 * MyKeysController, ServerKeysController, CustomerKeysController. A key is made by StaffKeys; its clear text is parked
 * for exactly one view, and only its hash is stored.
 */
#[LegacyName('ConfigboxControllerAdminapitokens')]
class ApiTokensController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminapitokens';

	/**
	 * @return ConfigboxModelApiTokens
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelApiTokens');
	}

	/** @var array{id: int, everything: bool, permissions: string[]}|null What store() leaves for afterStore() */
	protected $permissionsToChange = null;

	/**
	 * @return KenedoView
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return KenedoView
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminapitokens');
	}

	/**
	 * @return KenedoView
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminapitoken');
	}

	/**
	 * The kind of key this screen makes (KeyHolder), '' for a screen that makes none.
	 *
	 * @return string
	 */
	protected function getKindToMake() {
		return KeyHolder::STORE;
	}

	/**
	 * Whether a key belongs to this screen. Every task that names keys asks this first.
	 *
	 * @param object $record A record of the overview
	 * @return bool
	 */
	protected function isOfThisScreen($record) {
		return in_array((string) $record->key_group, array('staff', 'customers', 'server'), true);
	}

	/**
	 * Whether a key can be changed on this screen: a key of the kind it makes that still works.
	 *
	 * @param object $record
	 * @return bool
	 */
	protected function mayChange($record) {
		return $this->isOfThisScreen($record) && (string) $record->status === 'active' && (string) $record->key_kind === $this->getKindToMake();
	}

	/**
	 * The key in the request, checked; anything else ends the request.
	 *
	 * @return object|null null for a new key
	 */
	protected function getRequestedKey() {

		$id = KRequest::getInt('id', 0);

		if ($id === 0) {
			if ($this->getKindToMake() === '') {
				$this->abortUnauthorized();
			}
			return null;
		}

		$record = $this->getDefaultModel()->getRecord($id);

		if (!$record || !$this->mayChange($record)) {
			$this->abortUnauthorized();
		}

		return $record;
	}

	/** The form: only for a key that can be changed here. */
	function edit() {
		$this->isAuthorized() or $this->abortUnauthorized();
		$this->getRequestedKey();
		parent::edit();
	}

	/** Keys are not removed: the row says who ended the key and why. */
	function delete() {
		$this->isAuthorized() or $this->abortUnauthorized();
		ConfigboxApiResponse::badRequest('CANNOT_REMOVE_KEY', KText::_('KEYS_NOT_REMOVED', 'Keys are not removed. Revoke a key and it stops working; the list keeps who ended it.'))->send();
	}

	/**
	 * Makes a key, or changes one: what it may do through StaffKeys, which gives nobody more than they hold, the other
	 * fields through the shared pipeline.
	 */
	function store() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$existing = $this->getRequestedKey();
		$everything = (KRequest::getInt('holds_everything', 0) === 1);
		$permissions = array_values(array_filter(array_map('trim', array_map('strval', KRequest::getArray('scopes')))));

		try {

			if ($existing) {
				if (KRequest::getVar('scopes_submitted', null) !== null) {
					// Asked first and written in afterStore(), once the other fields were accepted: all of it is saved, or nothing
					Cbx::get(StaffKeys::class)->checkChange((int) $existing->id, $everything, $permissions);
					$this->permissionsToChange = array('id' => (int) $existing->id, 'everything' => $everything, 'permissions' => $permissions);
				}
				parent::store();
				return;
			}

			$expires = trim(KRequest::getString('expires', ''));
			$made = $this->makeKey(KRequest::getString('name', ''), $everything, $permissions, ($expires !== '') ? $expires : null);
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'STORE_FAILED', KText::_('The record could not be saved.'));
			return;
		}

		// The next page shows the key once and forgets it; after that only its hash exists
		KSession::set(ConfigboxModelApiTokens::FLASH_KEY_MINTED_TOKEN, $made['token']);

		$model = $this->getDefaultModel();
		$model->forgetRecord($made['id']);
		$this->storeOwnFields($made['id']);

		ConfigboxApiResponse::created(array(
			'id'        => $made['id'],
			'wasInsert' => true,
			'token'     => $made['token'],
			'record'    => $model->getRecord($made['id']),
		))->send();

	}

	/** The permissions of a key that was changed, after its other fields were accepted. */
	protected function afterStore($success) {

		$change = $this->permissionsToChange;
		$this->permissionsToChange = null;

		if ($success && $change !== null) {
			Cbx::get(StaffKeys::class)->changePermissions($change['id'], $change['everything'], $change['permissions']);
		}
	}

	/**
	 * @param string      $name
	 * @param bool        $everything
	 * @param string[]    $permissions
	 * @param string|null $expires
	 * @return array{id: int, token: string, name: string, scopes: list<string>, expires: string|null}
	 * @throws KenedoValidationException
	 */
	protected function makeKey($name, $everything, array $permissions, $expires) {

		$contact = KRequest::getInt('contact_account_id', 0);

		if ($contact === 0) {
			throw new KenedoValidationException(KText::_('KEY_CONTACT_MISSING', 'Choose a contact person: somebody has to know what this key is for.'), array(array('field' => 'contact_account_id', 'label' => KText::_('KEY_CONTACT', 'Contact person'), 'message' => KText::_('KEY_CONTACT_MISSING', 'Choose a contact person: somebody has to know what this key is for.'))));
		}

		return Cbx::get(StaffKeys::class)->makeForStore($name, $permissions, $contact, $expires, ConfigboxApiTokenHelper::CREATED_VIA_BACKOFFICE, (int) ConfigboxBackOfficeAccounts::getCurrentUserId());
	}

	/**
	 * The fields a customization added to the model: a key is made by StaffKeys, which knows only core's.
	 *
	 * @param int $id
	 */
	protected function storeOwnFields($id) {

		$model = $this->getDefaultModel();
		$core = array_keys($model->getPropertyDefinitions());

		if (!array_diff(array_keys($model->getProperties()), $core)) {
			return;
		}

		KRequest::setVar('id', $id);
		$this->seedRequestFromExistingRecord($model);
		$data = $model->getDataFromRequest();
		$data->id = $id;
		$record = $model->getRecord($id);
		foreach ($core as $name) {
			if ($name !== 'id' && isset($record->$name)) {
				$data->$name = $record->$name;
			}
		}
		ConfigboxEntityApiHelper::runStorePipeline($model, $data);
		$model->forgetRecord($id);
	}

	/**
	 * Copying a token row is meaningless - the secret exists once, at mint time. A copy would
	 * show as an active token that no credential can ever match. The listing toolbar does not
	 * offer the task; this refusal covers direct calls.
	 */
	function copy() {

		$this->isAuthorized() or $this->abortUnauthorized();

		ConfigboxApiResponse::badRequest('CANNOT_COPY_TOKEN', KText::_('API keys cannot be copied - each key gets its own secret when it is created. Create a new one instead.'))->send();

	}

	/**
	 * Whether a key can be ended here. The key the server's commands run with is replaced, not ended.
	 *
	 * @param object $record
	 * @return bool
	 */
	protected function mayRevoke($record) {
		return $this->isOfThisScreen($record) && !((string) $record->key_group === 'server' && Cbx::get(ServerKey::class)->isInUse((int) $record->id));
	}

	/**
	 * What the Revoke dialog shows before anything happens: the selected keys that still work, by
	 * name and owner, and the dialog's words (configbox/adminApiTokens writes no text of its own).
	 * Changes nothing.
	 */
	function revokePreview() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {
			ConfigboxApiResponse::badRequest('NO_RECORDS_SELECTED', KText::_('API_KEYS_REVOKE_NONE_SELECTED', 'Please select the keys to revoke.'))->send();
			return;
		}

		$model = $this->getDefaultModel();
		$keys = array();
		$skipped = 0;

		foreach ($ids as $id) {

			$record = $model->getRecord((int) $id);

			if (!$record || (string) $record->status !== 'active' || !$this->mayRevoke($record)) {
				$skipped++;
				continue;
			}

			$keys[] = array(
				'id'    => (int) $record->id,
				'name'  => (string) $record->name,
				'owner' => $this->describeOwner($record),
				'note'  => !empty($record->access_id) ? KText::_('API_KEYS_REVOKE_SYSTEM_NOTE', 'This ends the whole system access: the system cannot sign in any more, and the customer is told by e-mail.') : '',
			);
		}

		ConfigboxApiResponse::ok(array(
			'keys'    => $keys,
			'skipped' => $skipped,
			'dialog'  => array(
				'title'        => KText::_('API_KEYS_REVOKE_TITLE', 'Revoke API keys'),
				'lead'         => (count($keys) === 1)
					? KText::_('API_KEYS_REVOKE_LEAD_ONE', 'This key stops working at once:')
					: sprintf(KText::_('API_KEYS_REVOKE_LEAD_MANY', 'These %s keys stop working at once:'), count($keys)),
				'nothing'      => KText::_('API_KEYS_REVOKE_NOTHING', 'None of the selected keys works any more - there is nothing to revoke.'),
				'skipped'      => $skipped ? sprintf(KText::_('API_KEYS_REVOKE_SKIPPED', '%s of the selected keys are expired or revoked already and stay as they are.'), $skipped) : '',
				'irreversible' => KText::_('API_KEYS_REVOKE_IRREVERSIBLE', 'A revoked key cannot be switched on again. Its owner sees it as revoked by the store, with your reason, and can make a new key if their account allows it.'),
				'reasonLabel'  => KText::_('API_KEYS_REVOKE_REASON', 'Reason (optional, the owner sees it)'),
				'confirmLabel' => KText::_('API_KEYS_REVOKE_CONFIRM', 'Revoke'),
				'busyLabel'    => KText::_('API_KEYS_REVOKE_BUSY', 'Revoking...'),
				'cancelLabel'  => KText::_('Cancel'),
			),
		))->send();

	}

	/**
	 * Revokes the selected keys - the store's, customers' and system accesses' alike - and records
	 * that the store did it, who, and the reason. A key that does not work any more is left as it is.
	 */
	function revokeKeys() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {
			ConfigboxApiResponse::badRequest('NO_RECORDS_SELECTED', KText::_('API_KEYS_REVOKE_NONE_SELECTED', 'Please select the keys to revoke.'))->send();
			return;
		}

		$reason = mb_substr(trim(KRequest::getString('reason', '')), 0, 500);
		// The back-office user (revoked_by `store` says which table the id is from)
		$userId = (int) ConfigboxBackOfficeAccounts::getCurrentUserId();
		$model = $this->getDefaultModel();
		$revoked = array();

		foreach ($ids as $id) {

			$record = $model->getRecord((int) $id);

			if (!$record || (string) $record->status !== 'active' || !$this->mayRevoke($record)) {
				continue;
			}

			// One implementation with `cbx:key:revoke` and cbx_revoke_api_key: a key of a system
			// access ends the access (ConfigboxApiTokenHelper::revokeAsStore()).
			ConfigboxApiTokenHelper::revokeAsStore((int) $record->id, $userId, $reason);
			$model->forgetRecord((int) $record->id);
			$revoked[] = (int) $record->id;
		}

		$feedback = (count($revoked) === 1)
			? KText::_('API_KEYS_REVOKED_ONE', 'The key was revoked.')
			: sprintf(KText::_('API_KEYS_REVOKED_MANY', '%s keys were revoked.'), count($revoked));

		ConfigboxApiResponse::ok(array('revoked' => $revoked))->addMeta('feedback', $feedback)->send();

	}

	/**
	 * "Anna Huber (Fjordholm AS)" - the key's owner in words, for the Revoke dialog.
	 *
	 * @param object $record A record of the overview
	 * @return string
	 */
	protected function describeOwner($record) {

		if ((string) $record->owner_type === 'person') {
			return ConfigboxBackOfficeAccounts::getFullName((int) $record->owner_account_id);
		}

		if ((string) $record->owner_type === 'store') {
			return KText::_('API_KEYS_OWNER_STORE', 'The store');
		}

		if (!empty($record->access_id)) {
			$who = sprintf(KText::_('API_KEYS_OWNER_SYSTEM', 'System: %s'), (string) $record->access_name);
		}
		else {
			$who = trim((string) $record->owner_first_name.' '.(string) $record->owner_last_name);
			if ($who === '') {
				$who = (string) $record->owner_email;
			}
		}

		return ((string) $record->owner_company_name !== '') ? $who.' ('.$record->owner_company_name.')' : $who;
	}

	/**
	 * The browsable API reference of this store, for the admin who is signed in - the same page
	 * `configbox:api:export -f html` writes. /cbx-api/v1/openapi.json needs a bearer key, which a
	 * browser link cannot send; the admin's session is the credential here instead.
	 */
	function apiReference() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$html = ConfigboxApiHtmlHelper::render();

		ob_clean();
		header('Content-Type: text/html; charset=utf-8');
		header('Cache-Control: no-cache, must-revalidate');
		echo $html;

		// The page is the whole answer: the request ends here, through the platform, so that a kernel can catch it
		$this->finishResponse();

	}

	/**
	 * The API description as a file: `description=openapi` (OpenAPI 3.1, every schema inlined - for
	 * Swagger UI, Redoc, Insomnia, Bruno or a client generator) or `description=postman` (a ready
	 * Postman collection). Same sources as `configbox:api:export`.
	 */
	function downloadApiDescription() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$document = ConfigboxOpenApiHelper::buildDocument();

		if (KRequest::getKeyword('description', 'openapi') === 'postman') {
			$data = ConfigboxPostmanHelper::buildCollection($document);
			$fileName = 'configbox.postmancollection.json';
		}
		else {
			$data = $document;
			$fileName = 'openapi.json';
		}

		$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		return $this->getResponses()->download($json, $fileName, 'application/json; charset=utf-8')
			->setHeader('Content-Length', (string) strlen($json))
			->setHeader('Cache-Control', 'no-cache, must-revalidate');

	}

}
