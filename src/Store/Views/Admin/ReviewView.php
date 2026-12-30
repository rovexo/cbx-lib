<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\ReviewsModel as ConfigboxModelReviews;
use Rovexo\CbxCore\Store\Views\Admin\ReviewView as ConfigboxViewAdminreview;

#[LegacyName('ConfigboxViewAdminreview')]
class ReviewView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminreview';

	public $component = 'com_configbox';
	public $controllerName = 'adminreviews';

	/**
	 * @return ConfigboxModelReviews
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelReviews');
	}

	function getPageTitle() {
		return KText::_('Review');
	}

}
