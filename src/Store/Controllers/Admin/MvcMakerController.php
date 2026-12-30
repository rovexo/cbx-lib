<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use ConfigboxApiResponse;
use Exception;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Store\Controllers\Admin\MvcMakerController as ConfigboxControllerAdminmvcmaker;

use function strtolower;

#[LegacyName('ConfigboxControllerAdminmvcmaker')]
class MvcMakerController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminmvcmaker';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultView() {
		return NULL;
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

	/**
	 * Takes in component_name, name_singular, name_plural from REQUEST and creates MVC file stubs.
	 *
	 * component_name string Like 'com_configbox'
	 * name_singular string Like 'admintestitem'
	 * name_plural string Like 'admintestitems'
	 *
	 * @throws Exception
	 */
	public function createMvcCode() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		// Get input
		$componentName = KRequest::getKeyword('component_name');
		$nameSingular = KRequest::getKeyword('name_singular');
		$namePlural = KRequest::getKeyword('name_plural');

		// Validate input
		if (empty($componentName)) {
			KLog::log("Component name is not specified.", 'custom_code_creator');
			ConfigboxApiResponse::badRequest('NO_COMPONENT_NAME', "Component name is not specified.")->send();
			return;
		}

		if (empty($nameSingular)) {
			KLog::log("Singular name is not specified.", 'custom_code_creator');
			ConfigboxApiResponse::badRequest('NO_NAME_SINGULAR', "name_singular is empty.")->send();
			return;
		}

		if (empty($namePlural)) {
			KLog::log("Plural name is not specified.", 'custom_code_creator');
			ConfigboxApiResponse::badRequest('NO_NAME_PLURAL', "Parameter name_plural is empty.")->send();
			return;
		}

		// Prepare the table name and
		$tableName = strtolower('configbox_external_' . $namePlural);
		$model = KenedoModel::getModel('ConfigboxModelMvcMaker');

		// Make all files
		$model->createControllerFile($componentName, $nameSingular, $namePlural);
		$model->createModelFile($componentName, $namePlural, $tableName);
		$model->createViewFiles($componentName, $nameSingular, $namePlural, 'form');
		$model->createViewFiles($componentName, $nameSingular, $namePlural, 'list');

		ConfigboxApiResponse::ok(array('generated' => true))->addMeta('feedback', 'All done')->send();

	}

}
