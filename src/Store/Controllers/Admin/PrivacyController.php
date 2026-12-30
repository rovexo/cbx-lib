<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxPrivacy;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\Admin\PrivacyController as ConfigboxControllerAdminprivacy;
use Rovexo\CbxCore\Store\Views\Admin\PrivacyCardView as ConfigboxViewAdminprivacycard;
use Throwable;

use function is_string;
use function preg_match;
use function preg_quote;
use function strpos;
use function trim;

/**
 * The data protection actions on a customer, from the "Data protection" card of the customer screens (classic
 * customer and Commerce customer): download everything kept about the person, and anonymise it on a deletion
 * request. Both are POST with the form token; both are written to the staff activity log and to the record of
 * data protection requests (ConfigboxPrivacy).
 *
 * Params: customer_id (a #__cbx_users id) or party_id (a #__cbx_party id); anonymise also `confirmed` (the
 * tick "I have a deletion request ..."), `reference` (the request's number in the store's own records, optional)
 * and `return` (base64 URL to go back to).
 *
 * @see ConfigboxPrivacy
 * @see ConfigboxViewAdminprivacycard the card
 */
#[LegacyName('ConfigboxControllerAdminprivacy')]
class PrivacyController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminprivacy';

	/**
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'downloadData' => KenedoController::GUARD_FORM,
			'anonymise'    => KenedoController::GUARD_FORM,
		);
	}

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return NULL;
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * The subject the request names.
	 *
	 * @return array|null
	 */
	protected function getRequestedSubject() {

		$partyId = KRequest::getInt('party_id', 0);
		if ($partyId) {
			return ConfigboxPrivacy::getSubjectForParty($partyId);
		}

		$customerId = KRequest::getInt('customer_id', 0);
		if ($customerId) {
			return ConfigboxPrivacy::getSubjectForCustomer($customerId);
		}

		return null;
	}

	/**
	 * The ZIP with everything kept about the person. Answers JSON on a failure (the card's script shows it).
	 */
	function downloadData() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$subject = $this->getRequestedSubject();

		if (!$subject) {
			ConfigboxApiResponse::notFound('NO_SUCH_CUSTOMER', KText::_('PRIVACY_NO_SUCH_CUSTOMER', 'That customer couldn\'t be found.'))->send();
			return;
		}

		try {
			$path = ConfigboxPrivacy::buildExport($subject, 'backoffice');
		}
		catch (Throwable $e) {
			KLog::log('Customer data download failed: '.$e->getMessage(), 'error');
			ConfigboxApiResponse::serverError('EXPORT_FAILED', KText::_('PRIVACY_EXPORT_FAILED', 'The download couldn\'t be prepared. Please try again.'))->send();
			return;
		}

		ConfigboxPrivacy::sendExport($path);
	}

	/**
	 * Anonymises the person on a deletion request, then goes back to the customer screen with what was done.
	 */
	function anonymise() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$returnUrl = $this->getReturnUrl();
		$subject = $this->getRequestedSubject();

		if (!$subject) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('PRIVACY_NO_SUCH_CUSTOMER', 'That customer couldn\'t be found.'), 'error');
			$this->setRedirect($returnUrl);
			return;
		}

		if (KRequest::getInt('confirmed', 0) !== 1) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('PRIVACY_ANONYMISE_NOT_CONFIRMED', 'Nothing was changed: please tick that you have a deletion request from this person.'), 'error');
			$this->setRedirect($returnUrl);
			return;
		}

		try {
			$summary = ConfigboxPrivacy::anonymise($subject, array(
				'channel'   => 'backoffice',
				'reference' => trim(KRequest::getString('reference', '')),
			));
		}
		catch (Throwable $e) {
			KLog::log('Anonymising a customer failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('PRIVACY_ANONYMISE_FAILED', 'The customer couldn\'t be anonymised. Nothing more was changed after the error; the details are in the error log.'), 'error');
			$this->setRedirect($returnUrl);
			return;
		}

		KenedoPlatform::p()->sendSystemMessage(ConfigboxPrivacy::describeSummary($summary), 'notice');
		$this->setRedirect($returnUrl);
	}

	/**
	 * @return string
	 */
	protected function getReturnUrl() {

		$return = KRequest::getString('return', '');

		if ($return !== '') {
			$url = KLink::base64UrlDecode($return);
			// Back into the back office only - never to a URL somebody else put into the form.
			if (is_string($url) && $url !== '' && preg_match('#^(index\.php|/|' . preg_quote(KenedoPlatform::p()->getUrlBase(), '#') . ')#', $url) && strpos($url, '//') !== 0) {
				return $url;
			}
		}

		$partyId = KRequest::getInt('party_id', 0);
		if ($partyId) {
			return KLink::getRoute('index.php?option=com_configbox&controller=parties&task=edit&id='.$partyId, false);
		}

		return KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.KRequest::getInt('customer_id', 0), false);
	}

}
