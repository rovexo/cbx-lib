<?php

namespace Rovexo\CbxCore\Store\Controllers;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\ReviewFormController as ConfigboxControllerReviewform;
use Rovexo\CbxCore\Store\Models\ReviewsModel as ConfigboxModelReviews;
use Rovexo\CbxCore\Store\Views\ReviewFormView as ConfigboxViewReviewform;

#[LegacyName('ConfigboxControllerReviewform')]
class ReviewFormController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'reviewform';

	/**
	 * @return ConfigboxModelReviews $model
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelReviews');
	}

	/**
	 * @return ConfigboxViewReviewform
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewReviewform');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

}