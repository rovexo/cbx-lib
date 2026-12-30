<?php

namespace Rovexo\CbxCore\Pricing\Controllers\Admin;

use ConfigboxApiResponse;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Controllers\Admin\CurrenciesController as ConfigboxControllerAdmincurrencies;
use Rovexo\CbxCore\Pricing\Models\CurrenciesModel as ConfigboxModelCurrencies;
use Rovexo\CbxCore\Pricing\Views\Admin\CurrenciesView as ConfigboxViewAdmincurrencies;
use Rovexo\CbxCore\Pricing\Views\Admin\CurrencyView as ConfigboxViewAdmincurrency;

use function array_slice;

#[LegacyName('ConfigboxControllerAdmincurrencies')]
class CurrenciesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincurrencies';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Making a currency the base or the default changes the store.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'makeBase'    => KenedoController::GUARD_FORM,
			'makeDefault' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @return ConfigboxModelCurrencies
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCurrencies');
	}

	/**
	 * @return ConfigboxViewAdmincurrencies
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmincurrencies
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmincurrencies');
	}

	/**
	 * @return ConfigboxViewAdmincurrency
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmincurrency');
	}
	
	function makeBase() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$this->applyCurrencyFlag('base');

	}

	function makeDefault() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$this->applyCurrencyFlag('default');

	}

	/**
	 * Flags one currency as the base or the default one.
	 *
	 * Both tasks were the same twenty lines twice over, and both put their FAILURE message into
	 * `messages` - the success channel - so a currency that could not be made base said so in a
	 * success-styled notice. Now: 400 when nothing was picked, 409 when the model refused, 200 with
	 * the wording in meta.feedback otherwise.
	 *
	 * @param string $flag 'base' or 'default'
	 * @return void
	 */
	protected function applyCurrencyFlag($flag) {

		$id = KRequest::getInt('ids');

		$labels = array(
			'base' => array(
				'none'    => 'CURRENCIES_FAILURE_MSG_MAKE_BASE_NO_RECORD_CHOSEN',
				'failed'  => 'CURRENCIES_FAILURE_MSG_MAKE_BASE',
				'success' => 'CURRENCIES_SUCCESS_MSG_MAKE_BASE',
			),
			'default' => array(
				'none'    => 'CURRENCIES_FAILURE_MSG_MAKE_DEFAULT_NO_RECORD_CHOSEN',
				'failed'  => 'CURRENCIES_FAILURE_MSG_MAKE_DEFAULT',
				'success' => 'CURRENCIES_SUCCESS_MSG_MAKE_DEFAULT',
			),
		);

		if ($id == 0) {

			ConfigboxApiResponse::badRequest('NO_RECORDS_SELECTED', KText::_($labels[$flag]['none']))->send();

			return;
		}

		$model = $this->getDefaultModel();

		try {
			$success = ($flag === 'base') ? $model->makeBase($id) : $model->makeDefault($id);
		}
		catch (KenedoValidationException $e) {

			ConfigboxApiResponse::conflict(($flag === 'base') ? 'MAKE_BASE_FAILED' : 'MAKE_DEFAULT_FAILED', $e->getMessage())
				->addErrorsFromMessages('MODEL_ERROR', array_slice($e->getMessages(), 1))
				->send();

			return;
		}
		catch (KenedoSystemException $e) {

			$this->sendSystemFailure($e, ($flag === 'base') ? 'MAKE_BASE_FAILED' : 'MAKE_DEFAULT_FAILED', KText::_($labels[$flag]['failed']));

			return;
		}

		if (!$success) {

			ConfigboxApiResponse::conflict(($flag === 'base') ? 'MAKE_BASE_FAILED' : 'MAKE_DEFAULT_FAILED', KText::_($labels[$flag]['failed']))->send();

			return;
		}

		// Only what was made from the tables this changed (the currencies): the other entries stay
		$this->purgeCacheAfterChanges();

		ConfigboxApiResponse::ok(array('id' => $id, 'flag' => $flag))
			->addMeta('feedback', KText::_($labels[$flag]['success']))
			->send();

	}
	
}