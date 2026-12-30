<?php

namespace Rovexo\CbxCore\Store\Controllers;

use ConfigboxApiResponse;
use ConfigboxPrivacy;
use ConfigboxRateLimitHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\PrivacyController as ConfigboxControllerPrivacy;
use Throwable;

use function header;
use function max;
use function strtotime;
use function time;

/**
 * The customer's own data protection tasks on the storefront: "Download my data" (GDPR Art. 15 and 20), in the
 * customer's account (section Account security, part `yourdata`).
 *
 * Signed-in customers with a shop account only, POST with the form token, at most three downloads an hour per
 * customer (rate limit `data_export`, changeable with the system variable rate_limit_data_export). The ZIP is the
 * same the back office downloads for them (ConfigboxPrivacy::buildExport()), minus nothing: what the store wrote
 * for itself (internal notes) is left out there already.
 *
 * Deleting is not offered here on purpose: an erasure is a request to the store, which checks who asks and keeps
 * what tax law makes it keep. The part says how to ask.
 *
 * @see ConfigboxPrivacy
 */
#[LegacyName('ConfigboxControllerPrivacy')]
class PrivacyController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'privacy';

	/**
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'downloadMyData' => KenedoController::GUARD_FORM,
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
	 * @return int The signed-in customer with a shop account, 0 for anybody else
	 */
	protected function getCustomerId() {

		if (KenedoPlatform::p()->isLoggedIn() == false) {
			return 0;
		}

		$user = ConfigboxUserHelper::getUser();

		return ($user && (int) $user->is_temporary === 0 && !empty($user->platform_user_id)) ? (int) ConfigboxUserHelper::getUserId() : 0;
	}

	/**
	 * The ZIP with everything the store keeps about the signed-in customer.
	 */
	function downloadMyData() {

		$customerId = $this->getCustomerId();

		if ($customerId === 0) {
			ConfigboxApiResponse::unauthenticated('SIGN_IN_REQUIRED', KText::_('PRIVACY_SIGN_IN_REQUIRED', 'Please sign in to download your data.'))->send();
			return;
		}

		// One download per interval (a day by default): the page says from when again (ConfigboxPrivacy::getCustomerDownloadWait())
		$wait = ConfigboxPrivacy::getCustomerDownloadWait($customerId);
		if ($wait) {
			$response = ConfigboxApiResponse::problem(429, 'DOWNLOADED_RECENTLY', ConfigboxPrivacy::describeCustomerDownloadWait($wait));
			header('Retry-After: '.max(1, strtotime($wait['next'].' UTC') - time()));
			$response->send();
			return;
		}

		$limit = ConfigboxRateLimitHelper::hit('data_export', 'customer:'.$customerId);

		if (!$limit['allowed']) {
			$response = ConfigboxApiResponse::problem(429, 'TOO_MANY_DOWNLOADS', KText::_('PRIVACY_TOO_MANY_DOWNLOADS', 'You downloaded your data several times in the last hour. Please try again later.'));
			header('Retry-After: '.(int) $limit['retryAfter']);
			$response->send();
			return;
		}

		$subject = ConfigboxPrivacy::getSubjectForCustomer($customerId);

		if (!$subject) {
			ConfigboxApiResponse::notFound('NO_SUCH_CUSTOMER', KText::_('PRIVACY_NO_SUCH_CUSTOMER', 'That customer couldn\'t be found.'))->send();
			return;
		}

		try {
			$path = ConfigboxPrivacy::buildExport($subject, 'customer');
		}
		catch (Throwable $e) {
			KLog::log('Customer\'s own data download failed: '.$e->getMessage(), 'error');
			ConfigboxApiResponse::serverError('EXPORT_FAILED', KText::_('PRIVACY_EXPORT_FAILED', 'The download couldn\'t be prepared. Please try again.'))->send();
			return;
		}

		ConfigboxPrivacy::sendExport($path);
	}

}
