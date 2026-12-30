<?php

namespace Rovexo\CbxCore\Assistant\Controllers\Admin;

use CbSettings;
use ConfigboxApiResponse;
use ConfigboxBackOfficeAccounts;
use ConfigboxBackOfficePermissions;
use ConfigboxFormTokenHelper;
use ConfigboxGroupAssignment;
use ConfigboxLegalTextVersions;
use ConfigboxPrivateFolders;
use ConfigboxPunchoutHelper;
use ConfigboxSampleDataHelper;
use ConfigboxSetupAssistant;
use ConfigboxSetupGroups;
use ConfigboxSetupLegalTexts;
use ConfigboxSetupMenu;
use ConfigboxSetupStepRegistry;
use ConfigboxStoreHelper;
use ConfigboxUserHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Access\Staff\Invitations\InvitationForm;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitations;
use Rovexo\CbxCore\Assistant\Controllers\Admin\SetupAssistantController as ConfigboxControllerAdminsetupassistant;
use Rovexo\CbxCore\Assistant\Views\Admin\SetupAssistantView as ConfigboxViewAdminsetupassistant;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function array_keys;
use function array_merge;
use function array_search;
use function count;
use function end;
use function filter_var;
use function implode;
use function in_array;
use function is_array;
use function is_numeric;
use function mb_strlen;
use function mb_substr;
use function method_exists;
use function property_exists;
use function sprintf;
use function str_replace;
use function strlen;
use function strpos;
use function strtoupper;
use function trim;

/**
 * The setup assistant (ConfigboxSetupAssistant): one step per page, `step=<key>`. The tasks answer
 * JSON (ConfigboxApiResponse) and take POST only, with the session's form token, from somebody who
 * may change the settings - the same rules as the dashboard's setup checklist tasks.
 *
 * @see ConfigboxSetupAssistant
 * @see ConfigboxViewAdminsetupassistant
 */
#[LegacyName('ConfigboxControllerAdminsetupassistant')]
class SetupAssistantController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminsetupassistant';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Skipping a step is stored.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'skipStep' => KenedoController::GUARD_FORM,
			'remindLater' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdminsetupassistant
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminsetupassistant');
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
	 * @return bool Whether the request may change the store; answered with a 403 otherwise.
	 */
	protected function mayChangeSetup() {

		$this->isAuthorized() or $this->abortUnauthorized();

		if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST') {
			ConfigboxApiResponse::forbidden('POST_REQUIRED', KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.'))->send();
			return false;
		}

		if (ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			ConfigboxApiResponse::forbidden('INVALID_TOKEN', ConfigboxFormTokenHelper::getRefusalMessage())->send();
			return false;
		}

		if (ConfigboxBackOfficePermissions::canEditSettings() == false) {
			ConfigboxApiResponse::forbidden('NOT_PERMITTED', KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.'))->send();
			return false;
		}

		return true;
	}

	/**
	 * @param string $stepKey
	 * @return array|null The step of this store's steps, or null (answered with a 404)
	 */
	protected function getRequestedStep($stepKey) {

		$steps = ConfigboxSetupAssistant::getStepsForStore();
		$stepKey = ConfigboxSetupAssistant::resolveKey($stepKey);

		if (!isset($steps[$stepKey])) {
			ConfigboxApiResponse::notFound('STEP_NOT_FOUND', KText::_('SETUP_ASSISTANT_STEP_NOT_FOUND', 'This step is not part of your store\'s setup.'))->send();
			return null;
		}

		return $steps[$stepKey];
	}

	/**
	 * @param string $stepKey
	 * @return string The page of the step after it (the end for the last)
	 */
	protected function getNextUrl($stepKey) {

		$keys = array_keys(ConfigboxSetupAssistant::getStepsForStore());
		$position = array_search(ConfigboxSetupAssistant::resolveKey($stepKey), $keys, true);
		$next = ($position === false || !isset($keys[$position + 1])) ? end($keys) : $keys[$position + 1];

		return ConfigboxViewAdminsetupassistant::getStepUrl($next);
	}

	/**
	 * Stores what the store will use and switches on what that needs. Parameter: features[].
	 */
	function storeFeatures() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		try {
			$features = ConfigboxSetupAssistant::chooseFeatures((array) KRequest::getArray('features', array()));
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'SETUP_STEP_FAILED', KText::_('This step could not be completed.'));
			return;
		}

		ConfigboxSetupAssistant::markDone('features');

		ConfigboxApiResponse::ok(array('features' => $features, 'nextUrl' => $this->getNextUrl('features')))->send();
	}

	/**
	 * Stores a step's settings through the Settings screen's pipeline. Parameters: step, and the step's
	 * fields as the Settings form posts them.
	 */
	function storeStep() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$stepKey = KRequest::getKeyword('step', '');
		$step = $this->getRequestedStep($stepKey);

		if ($step === null) {
			return;
		}

		if ($step['type'] !== 'fields' && $step['type'] !== 'custom') {
			ConfigboxApiResponse::conflict('STEP_HAS_NO_FIELDS', KText::_('This step could not be completed.'))->send();
			return;
		}

		$stepKey = $step['key'];

		$roles = array('later' => false);

		try {
			/*
			 * Before anything of the step is stored: a store's handler may check the posted values (KRequest) and
			 * refuse with a KenedoValidationException naming the field, or change them (KRequest::setVar()).
			 * Arguments: the step's key, the step (its definition as this store goes through it).
			 */
			KenedoObserver::triggerEvent('onConfigboxSetupStepBeforeStore', array($stepKey, $step));

			// A step of its own class checks the posted values first (Your business: the VAT ID with VIES).
			$stepObject = ConfigboxSetupStepRegistry::getStep($stepKey);
			if ($stepObject) {
				$stepObject->validate();
			}

			// A step of its own class stores itself.
			if ($step['type'] === 'custom') {
				$stepObject = ConfigboxSetupStepRegistry::getStep($stepKey);
				if ($stepObject) {
					$stepObject->store();
				}
			}

			// The fields the store cannot sell without (neededFields): said under the field, before anything is stored.
			$this->checkNeededFields($step);

			// Asked before the save: whether the evaluation of the conversations moves with the chat's model.
			$analysisMoves = ($stepKey === 'assistant' && ConfigboxSetupAssistant::getSeparateAnalysisModel() === '');

			if ($step['type'] === 'fields' && $step['fields']) {
				$fields = $step['fields'];
				foreach ($step['sections'] as $section) {
					$fields = array_merge($fields, (array) $section['fields']);
				}
				ConfigboxSetupAssistant::storeFields($step['model'], $step['recordId'], $fields);
			}
			if ($analysisMoves) {
				ConfigboxSetupAssistant::moveAnalysisToChatModel();
			}
			// The people for the step's roles (roles[<role>__<row>]): an account, keep, same or later.
			if ($step['roles']) {
				$posted = (array) KRequest::getArray('roles', array());
				$postedOther = (array) KRequest::getArray('roles_other', array());
				foreach ($posted as $field => $choice) {
					if ($choice === 'other') {
						$posted[$field] = isset($postedOther[$field]) ? (string) $postedOther[$field] : '';
					}
				}
				$roles = ConfigboxSetupAssistant::storeRoles($step['roles'], $posted);
			}
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'SETUP_STEP_FAILED', KText::_('This step could not be completed.'));
			return;
		}

		// "Decide later" is a choice: what was saved stays saved, but the step counts as skipped - its
		// checklist items stay on the dashboard, marked so.
		if ($roles['later']) {
			ConfigboxSetupAssistant::markSkipped($stepKey);
		}
		else {
			ConfigboxSetupAssistant::markDone($stepKey);
		}

		// What the step says besides "Saved" (Your business: VIES could not be reached)
		$notice = ($stepObject && method_exists($stepObject, 'getNotice')) ? (string) $stepObject->getNotice() : '';

		$this->sendStepAnswer($stepKey, $notice);
	}

	/**
	 * The country step "Your country and the law" (ConfigboxSetupAssistant::storeCompliance()). Parameters: country_id,
	 * buyer_types, delivery_areas[], compliance_switches[<setting>] (0|1), compliance_disclaimer (1 = ticked),
	 * compliance_acknowledged (features turned off although required - ConfigboxModelConfig::store() logs them).
	 */
	function storeCompliance() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$stepKey = 'country';

		if ($this->getRequestedStep($stepKey) === null) {
			return;
		}

		try {
			ConfigboxSetupAssistant::storeCompliance(
				KRequest::getInt('country_id', 0),
				KRequest::getKeyword('buyer_types', ''),
				(array) KRequest::getArray('delivery_areas', array()),
				(array) KRequest::getArray('compliance_switches', array()),
				KRequest::getInt('compliance_disclaimer', 0) === 1
			);
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'SETUP_STEP_FAILED', KText::_('This step could not be completed.'));
			return;
		}

		ConfigboxSetupAssistant::markDone($stepKey);

		$this->sendStepAnswer($stepKey);
	}

	/**
	 * The owner confirms a step without fields (they looked at the links, ran the action, added the
	 * jobs). Parameter: step.
	 */
	function confirmStep() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$step = $this->getRequestedStep(KRequest::getKeyword('step', ''));

		if ($step === null) {
			return;
		}

		$stepKey = $step['key'];
		ConfigboxSetupAssistant::markDone($stepKey);

		$this->sendStepAnswer($stepKey);
	}

	/**
	 * The owner skips a step; its checklist items stay on the dashboard. Parameter: step.
	 */
	function skipStep() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$stepKey = KRequest::getKeyword('step', '');

		$step = $this->getRequestedStep($stepKey);

		if ($step === null) {
			return;
		}

		if ($step['required']) {
			ConfigboxApiResponse::conflict('STEP_REQUIRED', KText::_('SETUP_STEP_IS_REQUIRED', 'Your store cannot sell without this step, so it cannot be set up later.'))->send();
			return;
		}

		$stepKey = $step['key'];
		ConfigboxSetupAssistant::markSkipped($stepKey);

		$this->sendStepAnswer($stepKey);
	}

	/**
	 * The owner reached the end.
	 */
	function finish() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		ConfigboxSetupAssistant::markFinished();

		ConfigboxApiResponse::ok(array('nextUrl' => KLink::getRoute('index.php?option=com_configbox&controller=admindashboard', false)))->send();
	}

	/**
	 * Where a step stands now - the "Check again" of a step. Parameter: step. GET is fine: it changes nothing.
	 */
	function getStepState() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$stepKey = KRequest::getKeyword('step', '');

		if ($this->getRequestedStep($stepKey) === null) {
			return;
		}

		ConfigboxApiResponse::ok(array('step' => $stepKey) + $this->getStateForClient($stepKey))->send();
	}

	/**
	 * The groups step's shortcut: puts accounts left in no group into a website group of the store, and
	 * optionally a customer group - the rules of the lists' bulk tool (ConfigboxGroupAssignment).
	 * Parameters: ids (website account ids, comma-separated), website_group_id, customer_group_id
	 * (optional, '' or 0 keeps theirs).
	 *
	 * Answers what it did (message, skipped, notes), the accounts that are now placed (placed: ids) and
	 * where the step stands.
	 */
	function assignAccounts() {

		if ($this->mayChangeSetup() == false || $this->getRequestedStep('accounts') === null) {
			return;
		}

		$ids = ConfigboxGroupAssignment::cleanIds(KRequest::getString('ids', ''));
		$websiteGroupId = trim(KRequest::getString('website_group_id', ''));
		$customerGroupId = KRequest::getInt('customer_group_id', 0);

		$response = ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', KText::_('SETUP_ASSIGN_CHECK', 'Please check the choices.'));
		$hasIssues = false;

		if (!$ids) {
			$response->addIssue('ids', 'REQUIRED', KText::_('SETUP_ASSIGN_NONE_SELECTED', 'Tick at least one account.'));
			$hasIssues = true;
		}

		if ($websiteGroupId === '') {
			$response->addIssue('website_group_id', 'REQUIRED', KText::_('SETUP_ASSIGN_CHOOSE_GROUP', 'Choose the group to put them in.'));
			$hasIssues = true;
		}

		if ($customerGroupId && !ConfigboxUserHelper::getGroupData($customerGroupId)) {
			$response->addIssue('customer_group_id', 'NOT_FOUND', KText::_('SETUP_ASSIGN_CUSTOMER_GROUP_GONE', 'This customer group is not there any more - choose another.'));
			$hasIssues = true;
		}

		if ($hasIssues) {
			$response->send();
			return;
		}

		try {
			$result = ConfigboxSetupAssistant::assignUnplacedAccounts($ids, $websiteGroupId, $customerGroupId);
		}
		catch (Throwable $e) {
			// Whatever broke, the owner reads what happened beside the ticked accounts, not an unreadable answer.
			KLog::log('Setup assistant: putting accounts into a group failed: '.$e->getMessage()."\n".$e->getTraceAsString(), 'error');
			$failed = KText::_('SETUP_ASSIGN_FAILED', 'The accounts could not be put into the group. Reload the page to see where they are now, then try again.');
			ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', $failed)->addIssue('ids', 'ASSIGN_FAILED', $failed)->send();
			return;
		}

		if ($result === null) {
			ConfigboxApiResponse::conflict('NOTHING_TO_ASSIGN', KText::_('SETUP_ASSIGN_NOT_LISTED', 'These accounts are in a group already - reload the page to see the list as it is now.'))->send();
			return;
		}

		if (!$result['success']) {
			ConfigboxApiResponse::badRequest('ASSIGN_REFUSED', $result['message'])->send();
			return;
		}

		ConfigboxApiResponse::ok(array('step' => 'accounts') + $result + $this->getStateForClient('accounts'))->send();
	}

	/**
	 * The customer groups, for the groups step's list after the customer groups were changed in the
	 * dialog. GET is fine: it changes nothing.
	 */
	function getCustomerGroups() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$groups = array();
		foreach (ConfigboxGroupAssignment::getCustomerGroupChoices() as $id => $title) {
			$groups[] = array('id' => (int) $id, 'title' => (string) $title);
		}

		ConfigboxApiResponse::ok(array('groups' => $groups))->send();
	}

	/**
	 * The sales partners step's one-click fix: lets the quotes of the flagged partners be calculated
	 * right away (ConfigboxSetupAssistant::fixPartnerPricing()). Parameter: ids (the partners the
	 * confirm listed, comma-separated).
	 */
	function fixPartnerPricing() {

		if ($this->mayChangeSetup() == false || $this->getRequestedStep('partners') === null) {
			return;
		}

		$ids = ConfigboxGroupAssignment::cleanIds(KRequest::getString('ids', ''));

		if (!$ids) {
			ConfigboxApiResponse::badRequest('NOTHING_SELECTED', KText::_('SETUP_PARTNER_FIX_NONE', 'There is no sales partner to change.'))->send();
			return;
		}

		$result = ConfigboxSetupAssistant::fixPartnerPricing($ids);

		ConfigboxApiResponse::ok(array(
			'step' => 'partners',
			'changed' => $result['changed'],
			'skipped' => $result['skipped'],
			'message' => sprintf(KText::_('SETUP_PARTNER_FIX_DONE', 'Changed to automatic pricing: %d.'), count($result['changed'])),
			'plan' => ConfigboxSetupAssistant::getPartnerPricingFixPlan(),
		) + $this->getStateForClient('partners'))->send();
	}

	/**
	 * "Remind me later" on an upgrader's welcome: the dashboard asks again in a few days.
	 */
	function remindLater() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		ConfigboxSetupAssistant::remindLater();

		ConfigboxApiResponse::ok(array('nextUrl' => KLink::getRoute('index.php?option=com_configbox&controller=admindashboard', false)))->send();
	}

	/**
	 * "Start from a sample product" on the end screen: imports the shipped sample product
	 * (ConfigboxSampleDataHelper::importSampleProduct()) - only while the catalog is empty, so it never adds a second
	 * one - and puts it into the store's product list (ConfigboxSetupMenu::ensureProductList(), which makes "Products"
	 * where there is none). Answers productId and editUrl (the product's edit page).
	 */
	function addSampleProduct() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_products`");
		if ((int) $db->loadResult() > 0) {
			ConfigboxApiResponse::conflict('CATALOG_NOT_EMPTY', KText::_('SETUP_SAMPLE_NOT_EMPTY', 'Your store has products already, so no sample is added.'))->send();
			return;
		}

		try {
			$productId = ConfigboxSampleDataHelper::importSampleProduct();
			// In the product list the menu leads to (made where the store has none) - the step Menu items links it
			ConfigboxSetupMenu::ensureProductList(array((int) $productId));
		}
		catch (Exception $e) {
			KLog::log('Adding the sample product failed: '.$e->getMessage(), 'error');
			ConfigboxApiResponse::serverError('SAMPLE_FAILED', KText::_('SETUP_SAMPLE_FAILED', 'The sample product could not be added. Please try again, or start empty.'))->send();
			return;
		}

		ConfigboxApiResponse::ok(array(
			'productId' => $productId,
			'editUrl' => KLink::getRoute('index.php?option=com_configbox&controller=adminproducts&task=edit&id='.$productId, false),
			'message' => KText::_('SETUP_SAMPLE_ADDED', 'The sample product is in your catalog.'),
		))->send();
	}

	/**
	 * A dialog of a step with its own class (a store's own step included): the step's storeDialog() stores what the
	 * dialog posted. Parameters: step, dialog (the dialog's name, as the step knows it) and the dialog's fields. Its
	 * answer's data is what storeDialog() returns, and travels on to the event cbx:setup-dialog-done. A refusal names
	 * its field (fieldError()).
	 */
	function storeStepDialog() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$step = $this->getRequestedStep(KRequest::getKeyword('step', ''));
		if ($step === null) {
			return;
		}

		$stepObject = ConfigboxSetupStepRegistry::getStep($step['key']);
		if (!$stepObject) {
			ConfigboxApiResponse::conflict('STEP_HAS_NO_DIALOG', KText::_('This step could not be completed.'))->send();
			return;
		}

		try {
			$data = $stepObject->storeDialog(KRequest::getKeyword('dialog', ''));
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'SETUP_STEP_FAILED', KText::_('This step could not be completed.'));
			return;
		}

		$data = is_array($data) ? $data : array();
		if (!isset($data['message'])) {
			$data['message'] = KText::_('SETUP_SAVED', 'Saved');
		}
		ConfigboxApiResponse::ok($data)->send();
	}

	/**
	 * "Your address and VAT ID" (dialog business_address_dialog, the invoices step's "Add them"): stores the street,
	 * postcode, city and VAT ID where "Your business" keeps them, the VAT ID checked with VIES like there. A refusal
	 * names its field (validationIssues).
	 */
	function storeBusinessAddress() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$business = ConfigboxSetupStepRegistry::getStep('business');
		$definition = $business ? $business->getDefinition() : array('model' => 'ConfigboxModelShopData', 'recordId' => 1);

		try {
			if ($business) {
				$business->validate();
			}
			ConfigboxSetupAssistant::storeFields($definition['model'], $definition['recordId'], array('shopaddress1', 'shopzipcode', 'shopcity', 'shopuid'));
			ConfigboxStoreHelper::forgetStoreRecords();
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'SETUP_STEP_FAILED', KText::_('This step could not be completed.'));
			return;
		}

		$notice = ($business && method_exists($business, 'getNotice')) ? (string) $business->getNotice() : '';

		ConfigboxApiResponse::ok(array(
			'message' => ($notice !== '') ? $notice : KText::_('SETUP_ADDRESS_SAVED', 'Your address and VAT ID are saved'),
		))->send();
	}

	/**
	 * The accounts step's dialog "Create the website groups": makes the missing groups under the names the owner gave
	 * them (titles[<role>], ConfigboxSetupGroups::createMissing()). Only a Super User may: the groups are made in the
	 * website's user groups.
	 */
	function createWebsiteGroups() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		if (KenedoPlatform::p()->getBackOfficeAccessLevel(KenedoPlatform::p()->getBackOfficeUserId()) !== 'full') {
			ConfigboxApiResponse::forbidden('NOT_PERMITTED', KText::_('SETUP_CHECK_GROUPS_SUPER_USER', 'Only a Super User can create user groups.'))->send();
			return;
		}

		$titles = array();
		$issues = array();
		foreach ((array) KRequest::getArray('titles', array()) as $role => $title) {
			$role = (string) $role;
			if (!in_array($role, ConfigboxSetupGroups::getMissingRoles(), true)) {
				continue;
			}
			$title = trim((string) $title);
			if ($title === '') {
				$issues[] = array('field' => 'title-'.$role, 'label' => ConfigboxSetupGroups::getKindLabel($role), 'message' => KText::_('SETUP_GROUPS_NAME_EMPTY', 'Give the group a name – the suggested one is fine.'));
				continue;
			}
			if (mb_strlen($title) > 100) {
				$issues[] = array('field' => 'title-'.$role, 'label' => ConfigboxSetupGroups::getKindLabel($role), 'message' => KText::_('SETUP_GROUPS_NAME_LONG', 'The name is too long – at most 100 characters.'));
				continue;
			}
			$titles[$role] = $title;
		}

		if ($issues) {
			$this->sendValidationFailure(new KenedoValidationException('', $issues));
			return;
		}

		$result = ConfigboxSetupGroups::createMissing($titles);

		if ($result['failed']) {
			ConfigboxApiResponse::serverError('GROUPS_NOT_CREATED', sprintf(KText::_('SETUP_CHECK_GROUPS_FAILED', 'These groups could not be created: %s'), implode(', ', $result['failed'])))->send();
			return;
		}

		ConfigboxApiResponse::ok(array(
			'created' => $result['created'],
			'message' => sprintf(KText::_('SETUP_GROUPS_CREATED', 'Made: %s'), implode(', ', $result['created'])),
		))->send();
	}

	/**
	 * The dialog "Invite somebody" of the step Your staff: the same invitation as under Permissions. Only for whoever
	 * may add people to the website.
	 */
	function inviteStaff() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		if (Cbx::get(StaffInvitations::class)->mayInvite() == false) {
			ConfigboxApiResponse::forbidden('NOT_PERMITTED', KText::_('SETUP_STAFF_MAY_NOT_INVITE', 'Only somebody who may add users to your website can invite people.'))->send();
			return;
		}

		try {
			$message = Cbx::get(InvitationForm::class)->send();
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'STAFF_NOT_INVITED', KText::_('SETUP_STAFF_NOT_INVITED', 'The person could not be invited.'));
			return;
		}

		ConfigboxApiResponse::ok(array('message' => $message))->send();
	}

	/**
	 * The accounts step's dialog "New customer group": a customer group with a name and, if the owner chose "With a
	 * discount", a percentage off every order (the group's first discount level, from 0). Request: title, prices
	 * (everybody|discount), discount. Answers the new group's id and title, which the accounts bar then chooses.
	 */
	function addCustomerGroup() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$title = trim(KRequest::getString('title', ''));
		$withDiscount = (KRequest::getString('prices', 'everybody') === 'discount');
		$discount = str_replace(',', '.', trim(KRequest::getString('discount', '')));

		$issues = array();
		if ($title === '') {
			$issues[] = array('field' => 'title', 'label' => KText::_('SETUP_CUSTOMER_GROUP_NAME', 'Name'), 'message' => KText::_('SETUP_CUSTOMER_GROUP_NAME_EMPTY', 'Give the group a name, for example “Trade customers”.'));
		}
		if ($withDiscount && (!is_numeric($discount) || (float) $discount <= 0 || (float) $discount > 100)) {
			$issues[] = array('field' => 'discount', 'label' => KText::_('SETUP_CUSTOMER_GROUP_DISCOUNT', 'Discount'), 'message' => KText::_('SETUP_CUSTOMER_GROUP_DISCOUNT_RANGE', 'Enter a percentage between 0 and 100, for example 12.'));
		}
		if ($issues) {
			$this->sendValidationFailure(new KenedoValidationException('', $issues));
			return;
		}

		$model = KenedoModel::getModel('ConfigboxModelCustomergroups');
		$data = $model->initData();
		$data->title = $title;
		// Its customers sign in like direct customers: the website group of that kind (where the host has groups),
		// else the default customer group's
		if (property_exists($data, 'joomla_user_group_id') && empty($data->joomla_user_group_id)) {
			$websiteGroup = ConfigboxSetupGroups::getGroupId('customers');
			if (!$websiteGroup) {
				$defaultGroup = KenedoModel::getModel('ConfigboxModelCustomergroups')->getRecord((int) CbSettings::getInstance()->get('default_customer_group_id'));
				$websiteGroup = $defaultGroup ? $defaultGroup->joomla_user_group_id : 0;
			}
			$data->joomla_user_group_id = $websiteGroup;
		}
		if ($withDiscount) {
			$data->discount_start_1 = 0;
			$data->discount_type_1 = 'percentage';
			$data->discount_factor_1 = (float) $discount;
		}

		try {
			$model->validateData($data);
			$model->store($data);
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'SETUP_STEP_FAILED', KText::_('This step could not be completed.'));
			return;
		}

		ConfigboxApiResponse::ok(array(
			'id' => (int) $data->id,
			'title' => $title,
			'message' => sprintf(KText::_('SETUP_CUSTOMER_GROUP_ADDED', 'The customer group “%s” is added.'), $title),
		))->send();
	}

	/**
	 * The procurement step's dialog "Connect a purchasing system": a PunchOut account for a buyer's company account
	 * (ConfigboxPunchoutHelper::createAccount()), with the secret the dialog showed. Request: title, protocol, identity,
	 * cb_user_id, secret. The secret is never answered back.
	 */
	function connectPurchasingSystem() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$secret = trim(KRequest::getString('secret', ''));
		if (strlen($secret) < 16) {
			$secret = '';
		}

		try {
			$account = ConfigboxPunchoutHelper::createAccount(
				KRequest::getString('title', ''),
				KRequest::getKeyword('protocol', ''),
				KRequest::getString('identity', ''),
				KRequest::getInt('cb_user_id', 0),
				$secret
			);
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}

		KLog::log('Back-office user '.ConfigboxBackOfficeAccounts::getCurrentUserId().' set up PunchOut account '.(int) $account['id'].' ('.$account['protocol'].', '.$account['identity'].') in the setup assistant.', 'info');

		ConfigboxApiResponse::ok(array(
			'id' => (int) $account['id'],
			'message' => KText::_('SETUP_PUNCHOUT_CONNECTED', 'The purchasing system is connected.'),
		))->send();
	}

	/**
	 * "Check again" on the privacy step: asks whether the private folders can be opened from the web (fresh, not the
	 * kept result) and answers the part privacy_folders again (html) with the state.
	 */
	function checkPrivateFolders() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		/** @var ConfigboxViewAdminsetupassistant $view */
		$view = KenedoView::getView('ConfigboxViewAdminsetupassistant');
		$view->privateFolders = ConfigboxViewAdminsetupassistant::getPrivateFoldersData(ConfigboxPrivateFolders::getStatus(true));

		ConfigboxApiResponse::ok(array(
			'state' => $view->privateFolders['state'],
			'html' => $view->getViewOutput('privacy_folders'),
		))->send();
	}

	/**
	 * The legal step's editor dialog opens: the text in every language, the template to start from and what can be
	 * inserted (ConfigboxSetupLegalTexts::getEditor()). Request: key.
	 */
	function getLegalText() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$view = KenedoView::getView('ConfigboxViewAdminsetupassistant');
		$editor = ConfigboxSetupLegalTexts::getEditor(KRequest::getKeyword('key', ''), $view);

		if ($editor === null) {
			ConfigboxApiResponse::notFound('NO_SUCH_TEXT', KText::_('SETUP_LEGAL_NO_SUCH_TEXT', 'There is no such legal text.'))->send();
			return;
		}

		ConfigboxApiResponse::ok($editor)->send();
	}

	/**
	 * "Save the text" in the legal step's editor dialog: request key and text_<language tag> for each language
	 * (HTML, filtered like Store information's editor fields). Answers the step's table of texts again (rowsHtml), and
	 * gaps / gapsWarning when the text still has the template's places to fill in (the dialog then stays open), and
	 * versions (language tag => the version saved now, 0 for none).
	 */
	function storeLegalText() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$key = KRequest::getKeyword('key', '');
		$rows = ConfigboxSetupLegalTexts::getRows();

		if (!isset($rows[$key]) || !isset(ConfigboxLegalTextVersions::TEXTS[$key])) {
			ConfigboxApiResponse::notFound('NO_SUCH_TEXT', KText::_('SETUP_LEGAL_NO_SUCH_TEXT', 'There is no such legal text.'))->send();
			return;
		}

		$texts = array();
		foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {
			$field = 'text_'.str_replace('-', '_', $language->tag);
			if (KRequest::getVar($field, null) !== null) {
				$texts[$language->tag] = trim((string) KRequest::getHtml($field, ''));
			}
		}

		try {
			ConfigboxSetupLegalTexts::store($key, $texts);
		}
		catch (Exception $e) {
			KLog::log('Saving the legal text '.$key.' failed: '.$e->getMessage(), 'error');
			ConfigboxApiResponse::serverError('NOT_SAVED', KText::_('SETUP_LEGAL_NOT_SAVED', 'The text could not be saved. Please try again.'))->send();
			return;
		}

		/** @var ConfigboxViewAdminsetupassistant $view */
		$view = KenedoView::getView('ConfigboxViewAdminsetupassistant');
		$view->legalTexts = ConfigboxSetupLegalTexts::getRows();
		$view->mayAct = true;

		// Saved as the template came: the places to fill in are still there, and customers would read them
		$gaps = ConfigboxSetupLegalTexts::getGapCount($key);

		// The version each language is at now (0: none), so the dialog that stays open says what was saved
		$versions = array();
		foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {
			$latest = ConfigboxLegalTextVersions::getLatest(ConfigboxStoreHelper::getStoreId(), $key, $language->tag);
			$versions[$language->tag] = $latest ? (int) $latest->version_number : 0;
		}

		ConfigboxApiResponse::ok(array(
			'rowsHtml' => $view->getViewOutput('legaltexts_rows'),
			'message' => sprintf(KText::_('SETUP_SAVED_TOAST', '%s is saved'), $rows[$key]['label']),
			'gaps' => $gaps,
			'versions' => $versions,
			'gapsWarning' => ($gaps > 0) ? sprintf(KText::_('SETUP_LEGAL_GAPS_WARNING', 'Saved, but %s: the places marked [fill in] are still in the text, and customers would read them. Fill them in, then save again.'), ConfigboxSetupLegalTexts::describeGaps($gaps)) : '',
		))->send();
	}

	/**
	 * A step's needed fields (neededFields) must not be empty - the Settings screen lets them be, the assistant does
	 * not: the store cannot sell without them. The e-mail address must be one.
	 *
	 * @param array $step
	 * @throws KenedoValidationException
	 */
	protected function checkNeededFields(array $step) {

		if (!$step['neededFields']) {
			return;
		}

		$properties = KenedoModel::getModel($step['model'])->getProperties();
		$issues = array();

		foreach ($step['neededFields'] as $field) {
			$value = trim((string) KRequest::getVar($field, '', 'METHOD', 'raw'));
			$label = isset($properties[$field]) ? (string) $properties[$field]->getPropertyDefinition('label') : $field;
			if ($value === '' || $value === '0') {
				$issues[] = array('field' => $field, 'label' => $label, 'message' => KText::_('SETUP_FIELD_NEEDED_FILL', 'This is empty – your store cannot sell without it. Fill it in.'));
			}
			elseif (strpos($field, 'email') !== false && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
				$issues[] = array('field' => $field, 'label' => $label, 'message' => sprintf(KText::_('SETUP_FIELD_EMAIL_LIKE', '“%s” is not an e-mail address. It looks like name@example.com.'), mb_substr($value, 0, 60)));
			}
		}

		if ($issues) {
			throw new KenedoValidationException('', $issues);
		}
	}

	/**
	 * @param string $stepKey
	 * @param string $notice What the toast says instead of "Saved" ('' = the usual)
	 */
	protected function sendStepAnswer($stepKey, $notice = '') {
		ConfigboxApiResponse::ok(array('step' => $stepKey, 'nextUrl' => $this->getNextUrl($stepKey), 'notice' => $notice) + $this->getStateForClient($stepKey))->send();
	}

	/**
	 * @param string $stepKey
	 * @return array state, stateLabel, items, jobs
	 */
	protected function getStateForClient($stepKey) {
		$state = ConfigboxSetupAssistant::getStepState($stepKey);
		$state['stateLabel'] = $state['badge'];
		// The sales partners step lists its partners from the fix's plan (each opens in a dialog).
		if ($stepKey === 'partners') {
			$state['plan'] = ConfigboxSetupAssistant::getPartnerPricingFixPlan();
		}
		return $state;
	}

}
