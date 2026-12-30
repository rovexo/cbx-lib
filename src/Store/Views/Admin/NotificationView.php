<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\NotificationsModel as ConfigboxModelNotifications;
use Rovexo\CbxCore\Store\Views\Admin\NotificationView as ConfigboxViewAdminnotification;

#[LegacyName('ConfigboxViewAdminnotification')]
class NotificationView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminnotification';

	public $component = 'com_configbox';
	public $controllerName = 'adminnotifications';

	/**
	 * @var string[] Names of user record fields suitable as notification text placeholders.
	 * @see ConfigboxModelNotifications::getUserInfoKeys
	 */
	public $userKeys;

	/**
	 * @var string[] Names of the order record fields suitable as notification text placeholders.
	 * @see ConfigboxModelNotifications::getOrderInfoKeys
	 */
	public $orderKeys;

	/**
	 * @var string[] Names of the store info record fields suitable as notification text placeholders.
	 * @see ConfigboxModelNotifications::getStoreInfoKeys, ConfigboxModelShopData::getPropertyDefinitions
	 */
	public $storeKeys;

	/**
	 * @return ConfigboxModelNotifications
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelNotifications');
	}

	function prepareTemplateVars() {
				
		$model = $this->getDefaultModel();

		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&output_mode=view_only', false);

		$this->userKeys = $model->getUserInfoKeys();
		$this->orderKeys = $model->getOrderInfoKeys();
		$this->storeKeys = $model->getStoreInfoKeys();

		parent::prepareTemplateVars();
	}

	function getPageTitle() {
		return KText::_('Notification');
	}
	
}
