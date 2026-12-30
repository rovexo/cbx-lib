<?php

namespace Rovexo\CbxCore\Api\Controllers;

use ConfigboxApiResponse;
use ConfigboxBackOfficeAccounts;
use ConfigboxCommerce2ManagerScope;
use ConfigboxFormTokenHelper;
use ConfigboxPunchoutDocuments;
use ConfigboxPunchoutHelper;
use ConfigboxPunchoutOrderHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Api\Controllers\PunchOutAdminController as ConfigboxControllerPunchoutadmin;
use Rovexo\CbxCore\Api\Views\PunchOutAdminView as ConfigboxViewPunchoutadmin;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_merge;
use function array_unique;
use function array_values;
use function implode;
use function sprintf;
use function trim;

/**
 * ConfigboxControllerPunchoutadmin - the back office's "PunchOut and purchase orders": the store's
 * supplier network account (SAP Ariba), every PunchOut account with what the store sets on it (where
 * carts may go, the buyer's network ID, where documents go), the purchase orders the purchasing
 * systems sent and the documents the store sent back - with a test send and a retry.
 *
 * @see ConfigboxPunchoutHelper
 * @see ConfigboxPunchoutOrderHelper
 * @see ConfigboxPunchoutDocuments
 * @see ConfigboxViewPunchoutadmin
 */
#[LegacyName('ConfigboxControllerPunchoutadmin')]
class PunchOutAdminController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'punchoutadmin';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * A new secret and a retried delivery change something although their names do not say so.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'newSecret' => KenedoController::GUARD_FORM,
			'retry'     => KenedoController::GUARD_FORM,
		);
	}

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewPunchoutadmin
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewPunchoutadmin');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Back office, every task: the name carries no `admin` prefix.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	function display() {
		$this->wrapViewAndDisplay($this->getDefaultView());
	}

	/**
	 * Staff only, with a valid form token - or the message why not.
	 *
	 * @return bool
	 */
	protected function mayAct() {

		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('You are not permitted to do this.'), 'error');
			return false;
		}

		if (!ConfigboxFormTokenHelper::requestHasValidToken()) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxFormTokenHelper::getRefusalMessage(), 'error');
			return false;
		}

		return true;
	}

	protected function back($anchor = '', $accountId = 0) {
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=punchoutadmin'.($accountId ? '&account_id='.(int) $accountId : ''), false).($anchor !== '' ? '#'.$anchor : ''));
		$this->redirect();
	}

	/**
	 * The messages of a validation failure, one per line.
	 *
	 * @param KenedoValidationException $e
	 * @return string
	 */
	protected function describe(KenedoValidationException $e) {
		return implode(' ', array_unique(array_merge(array($e->getMessage()), array_values($e->getMessagesByField()))));
	}

	/** The store's supplier network account. */
	function saveNetwork() {

		if ($this->mayAct()) {
			try {
				ConfigboxPunchoutHelper::saveNetworkSettings(array(
					'enabled'        => KRequest::getInt('enabled', 0),
					'anid'           => KRequest::getString('anid', ''),
					'senderIdentity' => KRequest::getString('sender_identity', ''),
					'orderUrl'       => KRequest::getString('order_url', ''),
					'testUrl'        => KRequest::getString('test_url', ''),
					'secret'         => KRequest::getString('secret', ''),
				));
				KenedoPlatform::p()->sendSystemMessage(KText::_('PUNCHOUT_ADMIN_NETWORK_SAVED', 'The network account is saved.'), 'notice');
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($this->describe($e), 'error');
			}
		}

		$this->back('punchout-network');
	}

	/** What the store sets on one PunchOut account. */
	function saveAccount() {

		$accountId = KRequest::getInt('account_id');

		if ($this->mayAct()) {
			try {
				ConfigboxPunchoutHelper::saveAccountSettings($accountId, array(
					'return_url_prefixes'      => KRequest::getString('return_url_prefixes', ''),
					'network_id'               => KRequest::getString('network_id', ''),
					'orders_approved_upstream' => KRequest::getInt('orders_approved_upstream', 0),
					'outbound_url'             => KRequest::getString('outbound_url', ''),
					'outbound_identity'        => KRequest::getString('outbound_identity', ''),
					'outbound_secret'          => KRequest::getString('outbound_secret', ''),
					'outbound_documents'       => (array) KRequest::getVar('outbound_documents', array(), 'METHOD'),
					'oci_vendor_id'            => KRequest::getString('oci_vendor_id', ''),
				));
				KenedoPlatform::p()->sendSystemMessage(KText::_('PUNCHOUT_ADMIN_ACCOUNT_SAVED', 'The PunchOut settings are saved.'), 'notice');
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($this->describe($e), 'error');
			}
		}

		$this->back('punchout-account-'.$accountId, $accountId);
	}

	/**
	 * New PunchOut account: the customer it shops as, OCI or cXML, the identity and a name. The secret
	 * is made here and shown once, with what to give the customer (ConfigboxPunchoutHelper::getHandOff()).
	 * The same function as `configbox:punchout:account <identity> --for-customer=<id>`.
	 */
	function createAccount() {

		$accountId = 0;

		if ($this->mayAct()) {
			try {
				$account = ConfigboxPunchoutHelper::createAccount(
					KRequest::getString('title', ''),
					KRequest::getKeyword('protocol', ''),
					KRequest::getString('identity', ''),
					KRequest::getInt('cb_user_id', 0)
				);
				$accountId = (int) $account['id'];
				$this->parkSecret('created', $account);
				KLog::log('Back-office user '.ConfigboxBackOfficeAccounts::getCurrentUserId().' set up PunchOut account '.$accountId.' ('.$account['protocol'].', '.$account['identity'].').', 'info');
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($this->describe($e), 'error');
			}
		}

		$this->back($accountId ? 'punchout-secret' : 'punchout-accounts');
	}

	/** Revoke: the account is turned off for good. As `configbox:punchout:account --revoke=<id>`. */
	function revokeAccount() {

		if ($this->mayAct()) {
			try {
				$account = ConfigboxPunchoutHelper::endAccount(KRequest::getInt('account_id'));
				KenedoPlatform::p()->sendSystemMessage(sprintf(KText::_('PUNCHOUT_ADMIN_REVOKED', 'The PunchOut account %s is turned off. The purchasing system cannot sign in with it any more.'), $account['identity']), 'notice');
				KLog::log('Back-office user '.ConfigboxBackOfficeAccounts::getCurrentUserId().' turned off PunchOut account '.(int) $account['id'].'.', 'info');
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($this->describe($e), 'error');
			}
		}

		$this->back('punchout-accounts');
	}

	/** New secret, shown once; the old one keeps working for the overlap chosen. As `--new-secret=<id>`. */
	function newSecret() {

		$accountId = KRequest::getInt('account_id');
		$shown = false;

		if ($this->mayAct()) {
			try {
				$renewed = ConfigboxPunchoutHelper::renewSecret($accountId, KRequest::getInt('overlap', 0));
				$this->parkSecret('renewed', $renewed);
				$shown = true;
				KLog::log('Back-office user '.ConfigboxBackOfficeAccounts::getCurrentUserId().' gave PunchOut account '.$accountId.' a new secret.', 'info');
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($this->describe($e), 'error');
			}
		}

		$this->back($shown ? 'punchout-secret' : 'punchout-account-'.$accountId, $shown ? 0 : $accountId);
	}

	/**
	 * The customer picker of New PunchOut account: the customers matching `term`. JSON for the remote
	 * Tom Select (assets/javascript/tomselect.js).
	 */
	function searchCustomers() {

		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			ConfigboxApiResponse::ok(array('options' => array()))->send();
			return;
		}

		ConfigboxApiResponse::ok(array('options' => ConfigboxPunchoutHelper::searchCustomers(KRequest::getString('term', ''))))->send();
	}

	/**
	 * @param string $occasion created | renewed
	 * @param array  $account  id, protocol, identity, secret, [previousUntil]
	 */
	protected function parkSecret($occasion, array $account) {
		KSession::set(ConfigboxPunchoutHelper::FLASH_KEY_NEW_SECRET, array(
			'occasion'      => $occasion,
			'id'            => (int) $account['id'],
			'protocol'      => (string) $account['protocol'],
			'identity'      => (string) $account['identity'],
			'secret'        => (string) $account['secret'],
			'previousUntil' => isset($account['previousUntil']) ? $account['previousUntil'] : null,
		));
	}

	/** A test document (a ProfileRequest) to an account's document address. */
	function sendTest() {

		$accountId = KRequest::getInt('account_id');

		if ($this->mayAct()) {
			try {
				$document = ConfigboxPunchoutDocuments::sendTest($accountId);
				$sent = (isset($document['status']) && $document['status'] === 'sent');
				KenedoPlatform::p()->sendSystemMessage($sent
					? KText::_('PUNCHOUT_ADMIN_TEST_SENT', 'The test document was taken.')
					: sprintf(KText::_('PUNCHOUT_ADMIN_TEST_FAILED', 'The test document was not taken: %s'), trim((isset($document['http_status']) ? $document['http_status'] : '').' '.(isset($document['response_excerpt']) ? $document['response_excerpt'] : ''))), $sent ? 'notice' : 'error');
			}
			catch (Exception $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			}
		}

		$this->back('punchout-account-'.$accountId, $accountId);
	}

	/** Sends a document again that failed or waits. */
	function retry() {

		if ($this->mayAct()) {
			try {
				$document = ConfigboxPunchoutDocuments::retry(KRequest::getInt('document_id'));
				$sent = (isset($document['status']) && $document['status'] === 'sent');
				KenedoPlatform::p()->sendSystemMessage($sent
					? KText::_('PUNCHOUT_ADMIN_RETRY_SENT', 'The document was taken.')
					: KText::_('PUNCHOUT_ADMIN_RETRY_FAILED', 'The document was not taken; it is tried again later.'), $sent ? 'notice' : 'error');
			}
			catch (Exception $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			}
		}

		$this->back('punchout-documents');
	}

}
