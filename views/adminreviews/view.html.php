<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminreviews extends KenedoView {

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