<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use CbSettings;
use ConfigboxLicense;
use ConfigboxLicenseExport;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Store\Views\Admin\LicenseView as ConfigboxViewAdminLicense;

/**
 * The licence screen (spec §5 "Licence screen"): the key (its ending only), the state, the term, the
 * domain's role, each add-on with its source and end, previews, the last check and Check now, links
 * to the client portal, the 90-day data download of an add-on that ended. The key form stays.
 */
#[LegacyName('ConfigboxViewAdminLicense')]
class LicenseView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminlicense';

	public $component = 'com_configbox';
	public $controllerName = 'adminlicense';

	/**
	 * @var string Currently stored license key
	 */
	public $licenseKey;

	/** @var string */
	public $state;

	/** @var string */
	public $stateLabel;

	/** @var string Bootstrap text-bg-* class of the state badge */
	public $stateBadge;

	/** @var array|null The verified entitlement */
	public $entitlement;

	/** @var array[] */
	public $notices = array();

	/** @var array[] One row per add-on */
	public $addons = array();

	/** @var string */
	public $domainRole;

	/** @var string */
	public $domainRoleLabel;

	/** @var string */
	public $lastCheck;

	/** @var string */
	public $lastError;

	/** @var string */
	public $portalUrl;

	/** @var string */
	public $urlCheckNow;

	/** @var bool */
	public $isEnforced;

	/** @var string The add-on whose "not in your licence" card the card layout shows */
	public $cardAddon = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return string
	 */
	function getPageTitle() {
		return KText::_('LICENCE_SCREEN_TITLE', 'Licence and add-ons');
	}

    /**
     * @inheritDoc
     */
	function getJsInitCallsOnce() {
        $calls =  parent::getJsInitCallsOnce();
        $calls[] = 'configbox/adminLicense::initLicenseViewOnce';
        return $calls;
    }

    function prepareTemplateVars() {

		$this->licenseKey = (string) CbSettings::getInstance()->get('product_key');
		$this->isEnforced = ConfigboxLicense::isEnforced();
		$this->state = ConfigboxLicense::getState();
		$this->stateLabel = self::getStateLabel($this->state);
		$this->stateBadge = self::getStateBadge($this->state);
		$this->entitlement = ConfigboxLicense::getEntitlement();
		$this->notices = ConfigboxLicense::getNotices('licence');
		$this->domainRole = ConfigboxLicense::getDomainRole();
		$this->domainRoleLabel = self::getDomainRoleLabel($this->domainRole);
		$this->portalUrl = ConfigboxLicense::getOrderUrl('', 'portal');
		$this->urlCheckNow = KLink::getRoute('index.php?option=com_configbox&controller=adminlicense&task=checkNow&output_mode=view_only', false);

		$lastSuccess = (int) ConfigboxLicense::getVar(ConfigboxLicense::VAR_LAST_SUCCESS);
		$this->lastCheck = ($lastSuccess > 0) ? KenedoTimeHelper::getFormatted($lastSuccess) : KText::_('LICENCE_NEVER_CHECKED', 'Not yet');
		$this->lastError = (string) ConfigboxLicense::getVar(ConfigboxLicense::VAR_LAST_ERROR);

		$ended = ConfigboxLicense::getEndedAddons();
		$this->addons = array();

		foreach (ConfigboxLicense::ADDONS as $addon) {

			$item = ConfigboxLicense::getListedAddon($addon);
			$licensed = ConfigboxLicense::has($addon);

			$row = array(
				'id' => $addon,
				'name' => ConfigboxLicense::getAddonName($addon),
				'licensed' => $licensed,
				'source' => ($item !== null) ? $item['source'] : '',
				'sourceLabel' => ($item !== null && $licensed) ? self::getSourceLabel($item['source']) : '',
				'until' => ($item !== null && $item['endsAt'] !== '' && $licensed) ? ConfigboxLicense::formatDate($item['endsAt']) : '',
				'daysLeft' => ($item !== null && $licensed && $item['source'] === 'preview') ? $item['daysLeft'] : null,
				'ended' => isset($ended[$addon]) ? KenedoTimeHelper::getFormatted((int) $ended[$addon]['at'], 'date') : '',
				'canExport' => ConfigboxLicense::isEnforced() && !$licensed && ConfigboxLicense::mayExport($addon) && ConfigboxLicenseExport::mayDownload($addon),
				'exportUrl' => KLink::getRoute('index.php?option=com_configbox&controller=adminlicense&task=exportAddonData&output_mode=view_only&addon='.$addon, false),
				'orderUrl' => ConfigboxLicense::getOrderUrl($addon, 'order'),
				'previewUrl' => (!$licensed && ConfigboxLicense::canPreview($addon)) ? ConfigboxLicense::getOrderUrl($addon, 'preview') : '',
			);

			$this->addons[] = $row;
		}
	}

	/**
	 * @param string $state
	 * @return string
	 */
	public static function getStateLabel($state) {
		switch ($state) {
			case 'not_live': return KText::_('LICENCE_STATE_NOT_LIVE', 'Not checked - every add-on is available');
			case 'unchecked': return KText::_('LICENCE_STATE_UNCHECKED', 'Not checked yet');
			case 'active': return KText::_('LICENCE_STATE_ACTIVE', 'Active');
			case 'expiring': return KText::_('LICENCE_STATE_EXPIRING', 'Active - ends soon');
			case 'expired_grace': return KText::_('LICENCE_STATE_EXPIRED_GRACE', 'Expired - add-ons still on');
			case 'expired': return KText::_('LICENCE_STATE_EXPIRED', 'Expired');
			case 'suspended': return KText::_('LICENCE_STATE_SUSPENDED', 'Suspended');
			case 'check_failing': return KText::_('LICENCE_STATE_CHECK_FAILING', 'Could not be checked');
			case 'domain_not_licensed': return KText::_('LICENCE_STATE_DOMAIN', 'Address not in the licence');
			case 'key_unknown': return KText::_('LICENCE_STATE_KEY_UNKNOWN', 'Key not recognised');
			case 'key_not_for_cb4': return KText::_('LICENCE_STATE_KEY_NOT_FOR_CB4', 'Key for CBX 2/3');
			case 'denied': return KText::_('LICENCE_STATE_DENIED', 'Refused by the licence server');
		}
		return $state;
	}

	/**
	 * @param string $state
	 * @return string
	 */
	public static function getStateBadge($state) {
		switch ($state) {
			case 'active': return 'text-bg-success';
			case 'expiring':
			case 'expired_grace':
			case 'check_failing': return 'text-bg-warning';
			case 'expired':
			case 'suspended':
			case 'domain_not_licensed':
			case 'key_unknown':
			case 'key_not_for_cb4':
			case 'denied': return 'text-bg-danger';
		}
		return 'text-bg-secondary';
	}

	/**
	 * @param string $role
	 * @return string
	 */
	public static function getDomainRoleLabel($role) {
		switch ($role) {
			case 'primary': return KText::_('LICENCE_ROLE_PRIMARY', 'Live site');
			case 'test':
			case 'internal': return KText::_('LICENCE_BADGE_TEST_SITE', 'Test site');
			case 'development': return KText::_('LICENCE_BADGE_DEVELOPMENT_SITE', 'Development site');
		}
		return KText::_('LICENCE_ROLE_UNKNOWN', 'Not known yet');
	}

	/**
	 * @param string $source
	 * @return string
	 */
	public static function getSourceLabel($source) {
		switch ($source) {
			case 'preview': return KText::_('LICENCE_SOURCE_PREVIEW', 'Free preview');
			case 'complimentary': return KText::_('LICENCE_SOURCE_COMPLIMENTARY', 'Included free of charge');
		}
		return KText::_('LICENCE_SOURCE_ORDERED', 'Ordered');
	}

}
