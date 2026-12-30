<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\ReviewsController as ConfigboxControllerAdminreviews;
use Rovexo\CbxCore\Store\Models\ReviewsModel as ConfigboxModelReviews;
use Rovexo\CbxCore\Store\Views\Admin\ReviewsView as ConfigboxViewAdminreviews;
use Rovexo\CbxCore\Store\Views\Admin\ReviewView as ConfigboxViewAdminreview;

#[LegacyName('ConfigboxControllerAdminreviews')]
class ReviewsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminreviews';

	/**
	 * @return ConfigboxModelReviews
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelReviews');
	}

	/**
	 * @return ConfigboxViewAdminreviews
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminreviews
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminreviews');
	}

	/**
	 * @return ConfigboxViewAdminreview
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminreview');
	}

}
