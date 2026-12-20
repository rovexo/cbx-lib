<?php

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\Router\RouterInterface;
use Joomla\CMS\Menu\AbstractMenu;

class ConfigboxRouter implements RouterInterface {

	/** @var SiteApplication */
	protected $app;

	/** @var AbstractMenu */
	protected $menu;

	/**
	 * Joomla 4/5 boots com_configbox as a legacy component and instantiates this router via
	 * LegacyComponent::createRouter($app, $menu) (see libraries/src/Extension/LegacyComponent.php).
	 * The two arguments used to be silently discarded (no constructor); we now keep them so the
	 * router can use the injected application/menu instead of reaching for JFactory/globals.
	 *
	 * @param SiteApplication $app  The site application object
	 * @param AbstractMenu    $menu The menu object to work with
	 */
	public function __construct($app = null, $menu = null) {
		$this->app = $app;
		$this->menu = $menu;
	}

	public function build(&$query) {
		return ConfigboxBuildRoute($query);
	}

	public function parse(&$segments) {
		return ConfigboxParseRoute($segments);
	}

	public function preprocess($query) {
		// In Joomla 4, the Itemid isn't there in build, so we gotta add it for our building to work
		$copy = $query;
		ConfigboxBuildRoute($copy);
		if (!empty($copy['Itemid'])) {
			$query['Itemid'] = $copy['Itemid'];
		}
		return $query;
	}
}

/**
 * @param string[] $query
 * @return string[] $urlSegments
 */
function ConfigboxBuildRoute(&$query) {

	// In case the application files are somehow messed up, let things be to avoid breaking the whole site
	if (!is_file(dirname(__FILE__).'/external/kenedo/helpers/init.php')) {
		return array();
	}

	// Init Kenedo
	require_once(dirname(__FILE__).'/external/kenedo/helpers/init.php');
	initKenedo('com_configbox');

	// A step's page linked by its controller alone (controller=commerce2exit&cart_id=12, as links did before the
	// steps had addresses) is the same as its view's link
	if (!isset($query['view']) && empty($query['task']) && !empty($query['controller']) && in_array(strtolower((string) $query['controller']), ConfigboxStepAddresses::VIEWS, true)) {
		$query['view'] = strtolower((string) $query['controller']);
		unset($query['controller']);
	}

	// Nothing goes without a view name
	if (!isset($query['view'])) {
		return array();
	}

	// Carefully get controller and view name
	$controllerName = (!empty($query['controller'])) ? $query['controller'] : '';
	$viewName 		= (!empty($query['view'])) ? $query['view'] : '';

	// Figure out the class of the controller in charge
	$controllerClass = KenedoController::getControllerClass('com_configbox', $controllerName, $viewName);

	// In case there is no such controller, log a warning and let things be
	if (KenedoController::controllerExists($controllerClass) == false) {
		KLog::log('Got a call for buildRoute for unknown controller "'.$controllerClass.'". Query parameters were '.var_export($query, true), 'warning');
		return array();
	}

	// Let the right controller return URL segments for that query (in case you wonder - the customview controller will let the real controller do the work)
	return KenedoController::getController($controllerClass)->getUrlSegments($query);

}

/**
 * @param string[] $segments
 * @return string[] $query
 * @throws Exception
 */
function ConfigboxParseRoute(&$segments) {

	// In case the application files are somehow fucked up, let things be to avoid breaking the whole site
	if (!is_file(dirname(__FILE__).'/external/kenedo/helpers/init.php')) {
		return array();
	}

	// Init Kenedo
	require_once(dirname(__FILE__).'/external/kenedo/helpers/init.php');
	initKenedo('com_configbox');

	// Take in the currently active Joomla Itemid
	$activeItemId = KenedoPlatform::p()->getActiveMenuItemId();

	// Get the data from the active Joomla menu item
	$activeItem = KenedoRouterHelper::getJoomlaMenuItemData($activeItemId);

	// Get the number of segments we're dealing with
	$segmentCount = count($segments);

	// Prepare the vars array we are supposed to send back
	$vars = array();

	// Prepare the view name from the currently active menu item (CAREFUL: That is not the view name from the route we gonna build)
	$activeViewName = (!empty($activeItem->query['view'])) ? $activeItem->query['view'] : '';

	$segmentMatching = array();
	$segmentParsing = array();
	$viewName = '';

	// Post-payment outcome URLs (payments docs §15): the outcome vocabulary is GLOBAL — recognised
	// no matter which menu item the route anchored to, so the funnel paths stay stable. The word is
	// presentation only; the result view derives the real outcome and canonical-redirects a liar.
	if ($segmentCount >= 1 && in_array($segments[0], ConfigboxAddressWords::PAYMENT_OUTCOME_WORDS, true)) {
		$vars['view'] = 'paymentresult';
		$vars['outcome'] = $segments[0];
		if (isset($segments[1])) {
			$vars['order_id'] = (int) $segments[1];
		}
		$segments = array();
		return $vars;
	}

	// The sales partner pages without a menu item of their own: one word, the same wherever the route
	// anchored (ConfigboxControllerCommerce2Partner::getUrlSegments() writes it). The word is the
	// language's own or the English one - ConfigboxCommerce2Partner::PATH_WORDS is the one map.
	// All words an address can start with are in ConfigboxAddressWords, so that no list gets one of them.
	$firstSegment = ($segmentCount >= 1) ? (string) reset($segments) : '';
	$firstWord = ConfigboxAddressWords::getPathKey($firstSegment);

	// The dealer locator without a menu item of its own (ConfigboxControllerPartnerlocator::getUrlSegments()).
	// Whether it is switched on is the controller's to say - it answers 404 when it is not.
	if ($segmentCount == 1 && $firstSegment === ConfigboxPartnerLocator::PATH_WORD) {
		$vars['view'] = ConfigboxPartnerLocator::VIEW;
		$segments = array();
		return $vars;
	}

	if ($segmentCount == 1 && $firstWord === 'request') {
		$vars['view'] = 'commerce2partnerrequest';
		$segments = array();
		return $vars;
	}

	// An invitation's link: the word, then the token (.../invitation/<token>) - see
	// ConfigboxControllerInvitation::getUrlSegments(). The word alone is the page a form posts to.
	if ($segmentCount >= 1 && $segmentCount <= 2 && $firstWord === ConfigboxInvitationHelper::PATH_KEY) {
		$words = array_values($segments);
		$vars['view'] = 'invitation';
		if (isset($words[1])) {
			$vars['token'] = preg_replace('/[^a-f0-9]/', '', strtolower((string) $words[1]));
		}
		$segments = array();
		return $vars;
	}

	// The partner area's own pages follow its word (.../partner-area/quotes/12/pdf): the area's
	// controller says which request parameter each of them is - the same reading as with a menu item,
	// where the default case below asks it.
	if ($segmentCount >= 1 && $segmentCount <= 4 && $firstWord === 'area') {

		$rest = array_slice(array_values($segments), 1);
		$controller = KenedoController::getController(KenedoController::getControllerClass('com_configbox', '', 'commerce2partner'));
		$parsing = $controller->getSegmentParsing('commerce2partner', $rest);

		foreach ($controller->getSegmentMatching('commerce2partner', $rest) as $number => $parameterName) {
			$vars[$parameterName] = isset($parsing[$number]) ? call_user_func($parsing[$number], $rest[$number]) : $rest[$number];
		}

		$vars['view'] = 'commerce2partner';
		$segments = array();
		return $vars;
	}

	// The customer area and the page a company account is asked for on, the same way
	// (ConfigboxControllerCommerce2customer::getUrlSegments() writes their words).
	if ($segmentCount == 1 && $firstWord === 'company-request') {
		$vars['view'] = 'commerce2customerrequest';
		$segments = array();
		return $vars;
	}

	if ($segmentCount >= 1 && $segmentCount <= 4 && $firstWord === 'customer-area') {

		$rest = array_slice(array_values($segments), 1);
		$controller = KenedoController::getController(KenedoController::getControllerClass('com_configbox', '', 'commerce2customer'));
		$parsing = $controller->getSegmentParsing('commerce2customer', $rest);

		foreach ($controller->getSegmentMatching('commerce2customer', $rest) as $number => $parameterName) {
			$vars[$parameterName] = isset($parsing[$number]) ? call_user_func($parsing[$number], $rest[$number]) : $rest[$number];
		}

		$vars['view'] = 'commerce2customer';
		$segments = array();
		return $vars;
	}

	// The steps between the cart and the order: .../cart/checkout-or-quote, .../checkout/payment/12 and the rest
	// (ConfigboxStepAddresses::getUrlSegments() writes them). Read only behind the cart's or the checkout's menu
	// item, or behind the component without one - never where a product's or a list's word could stand.
	$stepVars = ConfigboxStepAddresses::parseSegments($activeViewName, $segments);
	if ($stepVars !== null) {
		$segments = array();
		return $stepVars;
	}

	// Now we check the active view name and the number of segments and deduce what view we use.
	// And we figure out what segment stands for which query parameter.
	// For the latter we make a segment matching array (keys are the segment numbers, values are the parameter names)

	if ($activeViewName) {

		switch ($activeViewName) {

			case 'user':

				// For view user there can be segments like /orders/[order_id]
				if ($segmentCount == 2) {
					if ($segments[0] == 'orders') {
						$viewName = 'userorder';
						$segmentMatching = array('', 'order_id');
					}

				}
				elseif($segmentCount == 1) {
					if ($segments[0] == 'edit') {
						$viewName = 'user';
						$vars['layout'] = 'editprofile';
						unset($segments[0]);
						$segmentMatching = array();
					}
				}
				else {
					$viewName = 'user';
					$segmentMatching = array();
				}

				break;

			case 'productlist':

				// One word is a product's or another product list's (/products/workshop)
				if ($segmentCount == 1 && ($listId = KenedoRouterHelper::getListIdForAddress($firstSegment))) {
					return ConfigboxParseListAddress($listId, $segments);
				}

				if ($segmentCount == 1) {
					$viewName = 'product';
					$segmentMatching = array('prod_id');
				}
				elseif ($segmentCount == 2) {
					$viewName = 'configuratorpage';
					$segmentMatching = array('prod_id', 'page_id');
				}
				else {
					$viewName = 'productlist';
					$segmentMatching = array();
				}
				break;

			case 'product':

				if ($segmentCount == 1) {
					$viewName = 'configuratorpage';
					// We are cheeky and sneak in the prod_id from the active menu item
					$vars['prod_id'] = $activeItem->query['prod_id'];
					$segmentMatching = array('page_id');
				}
				else {
					$viewName = 'product';
					$segmentMatching = array();
				}
				break;

			case 'configuratorpage':

				$viewName = 'configuratorpage';

				$segmentMatching = array();

				// If we got no prod_id from the menu item, we assume that the first segment stands for the prod_id
				if (empty($activeItem->query['prod_id'])) {
					$segmentMatching[] = 'prod_id';
				}
				// Ok, so the menu item provided a prod_id, take it and move on
				else {
					$vars['prod_id'] = $activeItem->query['prod_id'];
				}

				// If we got no page_id from the menu item, we assume that the next segment stands for the page_id (see above about the prod_id)
				if (empty($activeItem->query['page_id'])) {
					$segmentMatching[] = 'page_id';
				}
				// Otherwise, take the page id from the active menu item
				else {
					$vars['page_id'] = $activeItem->query['page_id'];
				}
				break;

			case 'cart':

				$viewName = 'cart';
				// /cart/<cart_id> addresses one specific cart (a saved one, or the one an assistant
				// pointed the customer at). Ownership is still checked by the view - the id in the URL
				// grants nothing on its own. Without a segment this is the current cart, as before.
				$segmentMatching = ($segmentCount == 1) ? array(0 => 'cart_id') : array();
				break;

			// Basically the same as the 'default' case. Just setting the actual view name
			case 'customview':

				$activeViewName = $activeItem->query['viewname'];

				$controllerClass = KenedoController::getControllerClass('com_configbox', '', $activeViewName);
				$controller = KenedoController::getController($controllerClass);

				$viewName = $controller->getViewNameFromUrlSegments($segments);
				$segmentMatching = $controller->getSegmentMatching($viewName, $segments);
				$segmentParsing = $controller->getSegmentParsing($viewName, $segments);

				break;

			default:

				$controllerClass = KenedoController::getControllerClass('com_configbox', '', $activeViewName);
				$controller = KenedoController::getController($controllerClass);

				$viewName = $controller->getViewNameFromUrlSegments($segments);
				$segmentMatching = $controller->getSegmentMatching($viewName, $segments);
				$segmentParsing = $controller->getSegmentParsing($viewName, $segments);

				break;

		}

	}
	else {

		// In that case we got no active view name, that would come from a URL like /component/configbox/bla/bla
		// Given the number of segments we can still deduce what view we got and what the segments mean.
		switch (count($segments)) {

			case 1:

				// A few controllers add their view name as segment value if there is no specific menu item for them
				if (in_array($segments[0], ConfigboxAddressWords::PAGE_WORDS)) {
					$viewName = $segments[0];
					unset($segments[0]);
					$segmentMatching = array();
				}
				// A product list's URL segment, where the site has no product list page in its menu
				elseif ($listId = KenedoRouterHelper::getListIdForAddress($firstSegment)) {
					return ConfigboxParseListAddress($listId, $segments);
				}
				// If it's not about those, then we must be dealing with a product (e.g. /component/configbox/car)
				else {
					$viewName = 'product';
					$segmentMatching = array('prod_id');
				}

				break;

			case 2:

				// In this case we must be dealing with a configurator page (e.g. /component/configbox/car/exteror)
				$viewName = 'configuratorpage';
				$segmentMatching = array('prod_id', 'page_id');
				break;

			case 3:

				// If the first segment is 'ipn' then we must be dealing with an IPN call
				if ($segments[0] == 'ipn') {
					$viewName = '';
					$segmentMatching = array('controller', 'task', 'connector_name');
				}

				break;

			default:

				// No matching view, contemplate about going to panic
				$viewName = NULL;
				$segmentMatching = array();
				break;
		}

	}

	// Now we know the view name and all our segment matchings, let's fill those vars
	switch ($viewName) {

		// For products we use labels in segments for SEO, we translate the label into a product ID
		case 'product':

			foreach ($segmentMatching as $segmentNumber => $queryParameterName) {

				// Since the segment value is a label, we get the right page ID now
				if ($queryParameterName == 'prod_id') {

					$vars[$queryParameterName] = KenedoRouterHelper::getProdId($segments[$segmentNumber]);

					// Store the used label, we may need it to recover from an outdated URL
					// See ConfigboxModelProduct::fixLabels()
					$GLOBALS['productLabel'] = $segments[$segmentNumber];

					unset($segments[$segmentNumber]);
					continue;
				}

			}
			break;

		// For configurator pages we also got labels, here we translate both into product and page IDs
		case 'configuratorpage':

			foreach ($segmentMatching as $segmentNumber => $queryParameterName) {

				// Since the segment value is a label, we get the right product ID now
				if ($queryParameterName == 'prod_id') {

					$vars[$queryParameterName] = KenedoRouterHelper::getProdId($segments[$segmentNumber]);

					// Store the used label, we may need it to recover from an outdated URL
					// See ConfigboxModelProduct::fixLabels()
					$GLOBALS['productLabel'] = $segments[$segmentNumber];
					unset($segments[$segmentNumber]);

				}

				// Since the segment value is a label, we get the right page ID now
				if ($queryParameterName == 'page_id') {

					$vars[$queryParameterName] = KenedoRouterHelper::getPageId($vars['prod_id'], $segments[$segmentNumber]);

					// Store the used label, we may need it to recover from an outdated URL
					// See ConfigboxModelProduct::fixLabels()
					$GLOBALS['pageLabel'] = $segments[$segmentNumber];

					unset($segments[$segmentNumber]);
				}

			}

			break;

		// Here is our default for any other view (including custom views)
		default:

			$segmentsToRemove = [];

			foreach ($segmentMatching as $segmentNumber => $queryParameterName) {

				// A parameter name can be empty, which means the segment value can be ignored
				if (empty($queryParameterName)) {
					$segmentsToRemove[] = $segmentNumber;
					continue;
				}

				// A controller can specify a callable that that translates the segment value to a parameter value
				if (!empty($segmentParsing[$segmentNumber])) {

					if (is_callable($segmentParsing[$segmentNumber]) == false) {
						KLog::log('The controller for view "'.$viewName.'" specified a segmentParser "'.$segmentParsing[$segmentNumber].'", but it is not callable (either does not exist, is private or other reasons). Check the settings', 'error');
						throw new Exception('There is problem with controller for view "'.$viewName.'". Segment parsing seems misconfigured, check error log file for more info.');
					}

					$vars[$queryParameterName] = call_user_func($segmentParsing[$segmentNumber], $segments[$segmentNumber]);
					unset($segments[$segmentNumber]);
				}
				else {
					$vars[$queryParameterName] = $segments[$segmentNumber];
					unset($segments[$segmentNumber]);
				}

			}

			foreach ($segmentsToRemove as $segmentNumber) {
				unset($segments[$segmentNumber]);
			}

			break;

	}

	// Last but not least, add the view name
	$vars['view'] = $viewName;

	return $vars;

}

/**
 * The request of a product list that was named by its URL segment.
 *
 * @param int $listId
 * @param string[] $segments
 * @return array
 */
function ConfigboxParseListAddress($listId, &$segments) {
	$segments = array();
	KenedoRouterHelper::$listReachedBySegment = true;
	return array('view' => 'productlist', 'list_id' => (int) $listId);
}
