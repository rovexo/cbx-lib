<?php

namespace Rovexo\CbxCore\Pricing\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxEuVatRates;
use ConfigboxUpdateHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Types\NumberProperty as KenedoPropertyNumber;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Controllers\Admin\TaxClassEuRatesController as ConfigboxControllerAdmintaxclasseurates;
use Rovexo\CbxCore\Pricing\Views\Admin\TaxClassEuRatesView as ConfigboxViewAdmintaxclasseurates;

use function is_numeric;
use function ob_clean;
use function preg_match;
use function strtoupper;
use function trim;

/**
 * The EU rates of a tax class: per member state the shipped rate of the class's category and the class's own rate
 * where the store knows better (ConfigboxEuVatRates::getClassTable()).
 *
 * Tasks: display (class_id), setCategory (class_id, category), saveOverride (class_id, country, rate - empty: back to
 * the shipped rate). The two that change something answer JSON {data: {message, row, rowHtml}} to the screen's script
 * (configbox/adminTaxClassEuRates, output_mode=view_only) and redirect back for a plain form post.
 *
 * @see ConfigboxViewAdmintaxclasseurates
 */
#[LegacyName('ConfigboxControllerAdmintaxclasseurates')]
class TaxClassEuRatesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admintaxclasseurates';

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdmintaxclasseurates');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Only where the EU rate table exists.
	 *
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {
		return ConfigboxUpdateHelper::tableExists('#__cbx_eu_vat_rate') && parent::isAuthorized($task);
	}

	/**
	 * The class's EU rate category.
	 */
	function setCategory() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$classId = KRequest::getInt('class_id', 0);
		if (!$classId || !ConfigboxEuVatRates::setClassCategory($classId, KRequest::getKeyword('category', ''))) {
			$this->answer(false, $classId, KText::_('TAX_CLASS_EU_RATES_CATEGORY_REFUSED', 'This rate cannot be used for the class.'));
			return;
		}
		$this->answer(true, $classId, KText::_('TAX_CLASS_EU_RATES_CATEGORY_SAVED', 'The class uses this rate now.'));
	}

	/**
	 * The class's own rate for a member state, or back to the shipped rate.
	 */
	function saveOverride() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$classId = KRequest::getInt('class_id', 0);
		$country = strtoupper(KRequest::getKeyword('country', ''));
		$posted = trim(KRequest::getString('rate', ''));
		// No digit at all is no rate (readLocalizedNumber() would read it as 0)
		$rate = ($posted === '') ? null : (preg_match('/\d/', $posted) ? KenedoPropertyNumber::readLocalizedNumber($posted, KText::_('DECIMAL_MARK', '.')) : 'invalid');

		if (!$classId || ($rate !== null && !is_numeric($rate)) || !ConfigboxEuVatRates::setClassOverride($classId, $country, ($rate === null) ? null : (float) $rate)) {
			$this->answer(false, $classId, KText::_('TAX_CLASS_EU_RATES_OVERRIDE_REFUSED', 'Enter a rate between 0 and 99.99, or leave the field empty for the shipped rate.'), $country);
			return;
		}

		$this->answer(true, $classId, ($rate === null)
			? KText::_('TAX_CLASS_EU_RATES_OVERRIDE_CLEARED', 'The shipped rate applies again.')
			: KText::_('TAX_CLASS_EU_RATES_OVERRIDE_SAVED', 'The rate is saved for this class.'), $country);
	}

	/**
	 * JSON for the screen's script (the country's row as it is now), a redirect back for a form.
	 *
	 * @param bool   $ok
	 * @param int    $classId
	 * @param string $message
	 * @param string $country
	 */
	protected function answer($ok, $classId, $message, $country = '') {

		if (KenedoPlatform::p()->getOutputMode() === 'view_only') {
			if (!$ok) {
				ob_clean();
				ConfigboxApiResponse::validationFailed('TAX_CLASS_EU_RATES_REFUSED', $message)->send();
				return;
			}
			$row = null;
			foreach (ConfigboxEuVatRates::getClassTable($classId)->rows as $candidate) {
				if ($candidate->code === $country) {
					$row = $candidate;
				}
			}
			$html = ($country !== '') ? $this->getDefaultView()->getRowHtml($classId, $country) : '';
			$this->sendJsonResponse(array('data' => array('message' => $message, 'row' => $row, 'rowHtml' => $html)));
			return;
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=admintaxclasseurates&class_id='.(int) $classId, false), $message, $ok ? 'notice' : 'error');
	}

}
