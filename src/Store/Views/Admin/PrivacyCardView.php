<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use CbSettings;
use ConfigboxPrivacy;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\Admin\PrivacyController as ConfigboxControllerAdminprivacy;
use Rovexo\CbxCore\Store\Views\Admin\PrivacyCardView as ConfigboxViewAdminprivacycard;

/**
 * The "Data protection" card on a customer screen: what the store keeps about the person, the data protection
 * requests carried out so far, and the two actions - download all data, anonymise on a deletion request.
 *
 * Shown on the classic customer screen (views/admincustomer, part `privacy`) and on the Commerce customer screen
 * (property type `privacyactions` on ConfigboxModelParty). Both set the subject and render this view, which prints
 * its own wrapper so that its script (configbox/adminPrivacy) starts wherever it stands.
 *
 * Parts, each overridable alone in the customization folder (templates/adminprivacycard/<part>.php):
 *   default    the card around the parts
 *   inventory  the table "What the store keeps"
 *   requests   the requests carried out so far
 *   download   the download button
 *   anonymise  the deletion request form
 *   done       in place of the above once the person was anonymised: when, by whom, what was kept
 *
 * @see ConfigboxControllerAdminprivacy the actions
 * @see ConfigboxPrivacy
 */
#[LegacyName('ConfigboxViewAdminprivacycard')]
class PrivacyCardView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminprivacycard';

	public $component = 'com_configbox';
	public $controllerName = 'adminprivacy';

	/** @var array|null The subject (ConfigboxPrivacy::getSubjectFor*()) */
	public $subject = null;

	/** @var string 'customer_id' or 'party_id' - how the actions name the subject */
	public $subjectParam = 'customer_id';

	/** @var int */
	public $subjectId = 0;

	/** @var array[] area key => label, count */
	public $inventory = array();

	/** @var object[] The requests carried out so far, newest first */
	public $requests = array();

	/** @var string[] kind => label */
	public $requestKindLabels = array();

	/** @var string */
	public $urlDownload = '';

	/** @var string */
	public $urlAnonymise = '';

	/** @var string base64 URL of the screen the card is on */
	public $returnUrlEncoded = '';

	/** @var int The setting order_retention_years */
	public $retentionYears = 10;

	/** @var bool Whether the wrapper is printed: the parts go into it */
	protected $isInWrapper = false;

	function getDefaultModel() {
		return NULL;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminPrivacy::initEach';
		return $calls;
	}

	/**
	 * @param string $param 'customer_id' or 'party_id'
	 * @param int    $id
	 * @return $this
	 */
	function setSubjectBy($param, $id) {
		$this->subjectParam = ($param === 'party_id') ? 'party_id' : 'customer_id';
		$this->subjectId = (int) $id;
		return $this;
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$this->subject = ($this->subjectParam === 'party_id') ? ConfigboxPrivacy::getSubjectForParty($this->subjectId) : ConfigboxPrivacy::getSubjectForCustomer($this->subjectId);

		if (!$this->subject) {
			return;
		}

		$this->inventory = ConfigboxPrivacy::getInventory($this->subject);
		$this->requests = ConfigboxPrivacy::getRequests($this->subject);
		$this->requestKindLabels = array(
			ConfigboxPrivacy::KIND_EXPORT  => KText::_('PRIVACY_REQUEST_KIND_EXPORT', 'Data downloaded'),
			ConfigboxPrivacy::KIND_ERASURE => KText::_('PRIVACY_REQUEST_KIND_ERASURE', 'Anonymised on a deletion request'),
		);
		$this->urlDownload = KLink::getRoute('index.php?option=com_configbox&controller=adminprivacy&task=downloadData&output_mode=view_only', false);
		$this->urlAnonymise = KLink::getRoute('index.php?option=com_configbox&controller=adminprivacy&task=anonymise', false);
		$this->returnUrlEncoded = KLink::base64UrlEncode(KLink::getRoute($this->subjectParam === 'party_id'
			? 'index.php?option=com_configbox&controller=parties&task=edit&id='.$this->subjectId
			: 'index.php?option=com_configbox&controller=admincustomers&task=edit&id='.$this->subjectId, false));
		$this->retentionYears = (int) CbSettings::getInstance()->get('order_retention_years', 10);
	}

	/**
	 * @return bool Whether the person was anonymised already
	 */
	function isAnonymised() {
		return ($this->getErasure() !== null);
	}

	/**
	 * @return object|null The latest anonymisation carried out for the person (a row of the requests, newest first)
	 */
	function getErasure() {
		foreach ($this->requests as $request) {
			if ($request->kind === ConfigboxPrivacy::KIND_ERASURE) {
				return $request;
			}
		}
		return null;
	}

	/**
	 * @return int The orders still kept about the person (inventory areas orders and classic_orders): after an
	 *             anonymisation those inside the retention period with their addresses, older ones without
	 */
	function getKeptOrderCount() {
		$count = 0;
		foreach (array('orders', 'classic_orders') as $key) {
			$count += isset($this->inventory[$key]) ? (int) $this->inventory[$key]['count'] : 0;
		}
		return $count;
	}

	/**
	 * The template inside a wrapper of its own, so the card's script runs on whatever screen shows it.
	 *
	 * @param string|null $template
	 */
	function renderView($template = NULL) {

		if ($this->isInWrapper) {
			parent::renderView($template);
			return;
		}

		$this->isInWrapper = true;
		echo '<div '.$this->getViewAttributes().'>';
		parent::renderView($template === NULL ? 'default' : $template);
		echo '</div>';
		$this->isInWrapper = false;

	}

}
