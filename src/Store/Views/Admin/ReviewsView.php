<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Mvc\ViewTools as KenedoViewHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\ReviewsModel as ConfigboxModelReviews;
use Rovexo\CbxCore\Store\Views\Admin\ReviewsView as ConfigboxViewAdminreviews;

use function str_replace;

#[LegacyName('ConfigboxViewAdminreviews')]
class ReviewsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminreviews';

	public $component = 'com_configbox';
	public $controllerName = 'adminreviews';

	/**
	 * @return ConfigboxModelReviews
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelReviews');
	}

	function getPageTitle() {
		return KText::_('Reviews');
	}

	/**
	 * The first time the list is opened in a session, it shows the reviews that wait for approval - when some do.
	 * Whatever the person chooses afterwards (also "all") stays.
	 *
	 * @return string[]
	 */
	function getFiltersFromUpdatedState() {

		$filters = parent::getFiltersFromUpdatedState();

		$properties = $this->getDefaultModel()->getProperties();
		$filterName = isset($properties['published']) ? (string) $properties['published']->getFilterName() : '';
		$givenKey = $this->getListInstanceKey().'.waiting_filter_given';

		if ($filterName === '' || KenedoViewHelper::getState($givenKey)) {
			return $filters;
		}

		KenedoViewHelper::setState($givenKey, 1);

		$requestName = 'filter_'.str_replace('.', '$', $filterName);
		if (!isset($filters[$filterName]) && KRequest::getVar($requestName, null) === null && $this->getDefaultModel()->countWaiting() > 0) {
			$filters[$filterName] = '0';
			KenedoViewHelper::setState($this->getListInstanceKey().'.'.$filterName, '0');
		}

		return $filters;
	}

}