<?php

namespace Rovexo\CbxCore\Customer\Views\Admin;

use ConfigboxUserHelper;
use Rovexo\CbxCore\Customer\Models\UserFieldsModel as ConfigboxModelUserFields;
use Rovexo\CbxCore\Customer\Views\Admin\UserFieldsView as ConfigboxViewAdminuserfields;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function strcmp;
use function usort;

#[LegacyName('ConfigboxViewAdminuserfields')]
class UserFieldsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminuserfields';

	public $component = 'com_configbox';
	public $controllerName = 'adminuserfields';

	/**
	 * @var object[] Holds the settings for each user field, keys are the field names
	 */
	public $userFields;

	/**
	 * @var string[] Holds the localized titles of each field, keys are the field names
	 */
	public $userFieldTranslations;

    /**
     * @inheritDoc
     */
	function getJsInitCallsEach() {
        $calls = parent::getJsInitCallsEach();
        $calls[] = 'configbox/adminUserFields::initUserFieldsEach';
        return $calls;
    }

    /**
	 * @return ConfigboxModelUserFields
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelUserFields');
	}

	function getPageTitle() {
		return KText::_('Customer Fields');
	}

	function prepareTemplateVars() {
				
		$model = KenedoModel::getModel('ConfigboxModelUserFields');

		$this->pageTitle = $this->getPageTitle();
		$this->pageTasks = $this->filterPageTasks($model->getDetailsTasks());

		$userFields = ConfigboxUserHelper::getUserFields();
		$userFieldTranslations = ConfigboxUserHelper::getUserFieldTranslations();
		
		foreach ($userFields as $key=>$userField) {
			$userField->title = $userFieldTranslations[$key];
		}
		
		usort($userFields, array('ConfigboxViewAdminuserfields', 'sortUserFields'));

		$this->userFields = $userFields;
		$this->userFieldTranslations = $userFieldTranslations;

		$this->addViewCssClasses();

	}
	
	static function sortUserFields($a, $b) {
		return strcmp($a->title, $b->title);
	}
	
}
