<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Admin screen for API bearer tokens. The `admin` name prefix puts every inherited task behind
 * the host's core.manage gate (KenedoController::isAuthorized()).
 *
 * store() splits by record id: an UPDATE runs the normal pipeline (name, scopes, expiry, the
 * one-way revoked flag - validated by ConfigboxModelApiTokens), while a CREATE is a MINT - the
 * secret exists only inside ConfigboxApiTokenHelper::mint(), and the cleartext is parked for
 * exactly one view render so the admin can copy it. That is the only moment it is displayable;
 * only its hash is stored.
 */
class ConfigboxControllerAdminapitokens extends KenedoController {

	/**
	 * @return ConfigboxModelApiTokens
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelApiTokens');
	}

	/**
	 * @return ConfigboxViewAdminapitokens
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminapitokens
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminapitokens');
	}

	/**
	 * @return ConfigboxViewAdminapitoken
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminapitoken');
	}

	/**
	 * Updates go through the shared pipeline; creation is a mint.
	 *
	 * No purgeCache() on the mint path: tokens feed no cached catalog data, and the pipeline
	 * (which updates run through) purges on its own.
	 */
	function store() {

		$this->isAuthorized() or $this->abortUnauthorized();

		if (KRequest::getInt('id', 0)) {
			parent::store();
			return;
		}

		$name    = KRequest::getString('name', '');
		$scopes  = KRequest::getArray('scopes');
		$expires = KRequest::getString('expires', '');
		// "Acts as a customer" and its order limit (the scope grid's create-only fields) - what the CLI's
		// --for-customer / --order-limit and cbx_create_api_key's customer_id / order_limit pass.
		$actsAs = KRequest::getInt('cb_user_id', 0);
		$orderLimit = trim(KRequest::getString('order_limit_net', ''));

		try {
			$minted = ConfigboxApiTokenHelper::mint($name, $scopes, ($expires !== '') ? $expires : null, $actsAs, ($orderLimit !== '') ? $orderLimit : null);
			// The back-office user: on Magento an admin user, not the storefront's customer (created_via says which table)
			ConfigboxApiTokenHelper::recordMaker($minted['id'], ConfigboxApiTokenHelper::CREATED_VIA_BACKOFFICE, (int) ConfigboxBackOfficeAccounts::getCurrentUserId());
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'STORE_FAILED', KText::_('The record could not be saved.'));
			return;
		}

		// Park the cleartext for the next rendered view (the re-loaded list or form), which shows
		// it once and forgets it. After that only the hash exists.
		KSession::set(ConfigboxModelApiTokens::FLASH_KEY_MINTED_TOKEN, $minted['token']);

		$model = $this->getDefaultModel();
		$model->forgetRecord($minted['id']);

		// The cleartext travels in this one response too - it goes to the same authenticated admin
		// the reveal panel shows it to, and it is what lets a headless admin client (or a test)
		// mint without scraping HTML. It exists nowhere after this request.
		$payload = array(
			'id'        => $minted['id'],
			'wasInsert' => true,
			'token'     => $minted['token'],
			'record'    => $model->getRecord($minted['id']),
		);

		ConfigboxApiResponse::created($payload)->addMeta('feedback', KText::_('Record saved.'))->send();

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

			if (!$record || (string) $record->status !== 'active') {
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

			if (!$record || (string) $record->status !== 'active') {
				continue;
			}

			// One implementation with `configbox:token:revoke` and cbx_revoke_api_key: a key of a system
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
		exit;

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

		ob_clean();
		header('Content-Type: application/json; charset=utf-8');
		header('Content-Disposition: attachment; filename="'.$fileName.'"');
		header('Content-Length: '.strlen($json));
		header('Cache-Control: no-cache, must-revalidate');
		echo $json;
		exit;

	}

}
