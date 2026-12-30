<?php

namespace Rovexo\CbxCore\Customer\Views;

use CbSettings;
use ConfigboxCommerce2Territory;
use ConfigboxFormTokenHelper;
use ConfigboxGeolocation;
use ConfigboxLocationHelper;
use ConfigboxPartnerLocator;
use ConfigboxPrivacyLinks;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Views\PartnerLocatorView as ConfigboxViewPartnerlocator;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function asort;
use function mb_substr;
use function strtoupper;
use function substr;
use function trim;

/**
 * ConfigboxViewPartnerlocator — the dealer locator page (ConfigboxPartnerLocator).
 *
 * Server-rendered: the search form, the list of every listed partner (each with its details and the
 * contact form, ready without a script), and the map's frame. assets/javascript/partnerLocator.js
 * then draws the map, sorts the list by distance after a search, and sends the messages.
 *
 * The page carries the public projection of the partners (getPublicPartners()) and nothing else.
 */
#[LegacyName('ConfigboxViewPartnerlocator')]
class PartnerLocatorView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'partnerlocator';

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	public $component = 'com_configbox';
	public $controllerName = 'partnerlocator';

	/** @var array[] ConfigboxPartnerLocator::getPublicPartners() */
	public $partners = array();

	/** @var string[] country code => name: every country of the store, for the search */
	public $countries = array();

	/** @var string[] country code => name: the countries with listed partners */
	public $partnerCountries = array();

	/** @var string The country the search starts with ('' for none): from the visitor's IP address, if the store looks it up */
	public $presetCountry = '';

	/** @var string The postal code the search starts with */
	public $presetPostal = '';

	/** @var bool Whether the script searches for the two at once, without a click */
	public $searchAtOnce = false;

	/** @var bool */
	public $contactEnabled = true;

	/** @var string own | google */
	public $mapProvider = ConfigboxPartnerLocator::MAP_OWN;

	/** @var bool Google Maps waits for the visitor's consent (setting consent_required): template part map_consent */
	public $mapWaitsForConsent = false;

	/** @var string The store's privacy policy (ConfigboxPrivacyLinks), linked from part map_consent; '' for none */
	public $privacyPolicyUrl = '';

	/** @var array What the script needs: partners, urls, map, texts */
	public $config = array();

	function getDefaultModel() {
		return null;
	}

	function getPageTitle() {
		return KText::_('LOCATOR_PAGE_TITLE', 'Find a dealer near you');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/partner-locator.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/partnerLocator::initEach';
		return $calls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cb-locator-view';
		$classes[] = 'cb-locator-map-'.$this->mapProvider;
		return $classes;
	}

	function prepareTemplateVars() {

		$this->partners = ConfigboxPartnerLocator::getPublicPartners(true);
		$this->countries = ConfigboxCommerce2Territory::getCountries();
		$this->contactEnabled = ConfigboxPartnerLocator::contactEnabled();
		$this->mapProvider = ConfigboxPartnerLocator::getMapProvider();
		$this->mapWaitsForConsent = ($this->mapProvider === ConfigboxPartnerLocator::MAP_GOOGLE && CbSettings::getInstance()->get('consent_required') == '1');
		$this->privacyPolicyUrl = $this->mapWaitsForConsent ? ConfigboxPrivacyLinks::getPrivacyPolicyUrl() : '';

		foreach ($this->partners as $partner) {
			if ($partner['country'] !== '') {
				$this->partnerCountries[$partner['country']] = $partner['countryName'];
			}
		}
		asort($this->partnerCountries);

		// Where the visitor is, by their IP address - never sent to a service unless the store switched that on.
		try {
			$code = ConfigboxGeolocation::isAllowed() ? strtoupper((string) ConfigboxLocationHelper::getCountryCodeByIp()) : '';
			$this->presetCountry = isset($this->countries[$code]) ? $code : '';
		}
		catch (Throwable $e) {
			$this->presetCountry = '';
		}

		// The search was sent before the page's script was ready: the script runs it once it is there.
		$sentCountry = strtoupper(KRequest::getKeyword('country', ''));
		$this->presetPostal = mb_substr(trim(KRequest::getString('postal', '')), 0, 16);
		$this->searchAtOnce = ($this->presetPostal !== '' || isset($this->countries[$sentCountry]));
		if ($this->searchAtOnce) {
			$this->presetCountry = isset($this->countries[$sentCountry]) ? $sentCountry : '';
		}

		$platform = KenedoPlatform::p();
		$assets = $platform->getUrlAssets();

		$this->config = array(
			'partners' => $this->partners,
			'map' => array(
				'provider' => $this->mapProvider,
				'googleKey' => ($this->mapProvider === ConfigboxPartnerLocator::MAP_GOOGLE) ? ConfigboxPartnerLocator::getGoogleKey() : '',
				'language' => substr((string) KText::getLanguageTag(), 0, 2),
				'urlWorld' => $assets.'/geo/world.json',
				'urlRegions' => $assets.'/geo/regions/__CODE__.json',
			),
			'urls' => array(
				'locate' => $platform->getEndpointUrl('partnerlocator', 'locate'),
				'reverse' => $platform->getEndpointUrl('partnerlocator', 'reverse'),
				'send' => $platform->getEndpointUrl('partnerlocator', 'sendMessage'),
			),
			'geocoder' => ConfigboxPartnerLocator::getGeocoder(),
			'tokenHeader' => ConfigboxFormTokenHelper::HEADER_NAME,
			'texts' => array(
				'km' => KText::_('LOCATOR_KM', '%s km'),
				'mi' => KText::_('LOCATOR_MI', '%s mi'),
				'resultsNear' => KText::_('LOCATOR_RESULTS_NEAR', 'Sales partners nearest to %s'),
				'resultsCountry' => KText::_('LOCATOR_RESULTS_COUNTRY', 'Sales partners for %s'),
				'resultsYou' => KText::_('LOCATOR_RESULTS_YOU', 'Sales partners nearest to you'),
				'resultsAll' => KText::_('LOCATOR_RESULTS_ALL', 'All sales partners'),
				'notFound' => KText::_('LOCATOR_POSTAL_NOT_FOUND', 'We couldn\'t find that postal code, so the partners are sorted by how closely their postal codes match.'),
				'noneInCountry' => KText::_('LOCATOR_NONE_IN_COUNTRY', 'No sales partner is based in %s – these are the nearest.'),
				'searchFailed' => KText::_('LOCATOR_SEARCH_FAILED', 'The search didn\'t work. Please try again.'),
				'chooseCountry' => KText::_('LOCATOR_CHOOSE_COUNTRY_FIRST', 'Choose a country, or enter a postal code.'),
				'locating' => KText::_('LOCATOR_LOCATING', 'Finding your location…'),
				'locateDenied' => KText::_('LOCATOR_LOCATE_DENIED', 'Your browser didn\'t share your location. You can search by country and postal code instead.'),
				'locateUnavailable' => KText::_('LOCATOR_LOCATE_UNAVAILABLE', 'Your location couldn\'t be found. You can search by country and postal code instead.'),
				'yourLocation' => KText::_('LOCATOR_YOUR_LOCATION', 'Your location'),
				'servesCountry' => KText::_('LOCATOR_SERVES_COUNTRY', 'Sells in %s'),
				'showOnMap' => KText::_('LOCATOR_SHOW_ON_MAP', 'Show on the map'),
				'details' => KText::_('LOCATOR_DETAILS', 'Details'),
				'back' => KText::_('LOCATOR_BACK_TO_LIST', 'Back to the list'),
				'noLocation' => KText::_('LOCATOR_NO_PIN', 'Not on the map yet'),
				'mapFailed' => KText::_('LOCATOR_MAP_FAILED', 'The map couldn\'t be loaded. The list below has every sales partner.'),
				'partnersHere' => KText::_('LOCATOR_PARTNERS_HERE', '%s sales partners here – zoom in to tell them apart'),
				'sendFailed' => KText::_('LOCATOR_CONTACT_SEND_FAILED', 'Your message couldn\'t be sent. Please try again later, or call the sales partner.'),
				'nameMissing' => KText::_('LOCATOR_CONTACT_NAME_MISSING', 'Enter your name.'),
				'emailInvalid' => KText::_('LOCATOR_CONTACT_EMAIL_INVALID', 'Enter a valid email address, so the sales partner can answer you.'),
				'messageShort' => KText::_('LOCATOR_CONTACT_MESSAGE_SHORT', 'Write a few words about what you are looking for.'),
				'directions' => KText::_('LOCATOR_DIRECTIONS', 'Directions'),
				'countResults' => KText::_('LOCATOR_COUNT', '%s sales partners'),
				'countResult' => KText::_('LOCATOR_COUNT_ONE', '1 sales partner'),
			),
		);

		$this->addViewCssClasses();
	}

	/**
	 * One line of the address: postal code and city, or the city alone.
	 *
	 * @param array $partner
	 * @return string
	 */
	public function getPlaceLine(array $partner) {
		return trim($partner['postal'].' '.$partner['city']);
	}

}
