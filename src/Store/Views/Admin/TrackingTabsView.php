<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Views\Admin\TrackingTabsView as ConfigboxViewAdmintrackingtabs;

/**
 * The tabs of "Conversion tracking" (Events, Google set-up), on top of each of its screens.
 *
 * Event: onConfigboxTrackingTabs(&$tabs)   controller => title; a store adds a screen of its own
 */
#[LegacyName('ConfigboxViewAdmintrackingtabs')]
class TrackingTabsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admintrackingtabs';

	public $component = 'com_configbox';
	public $controllerName = 'admintrackingevents';

	/** @var array[] title, url, current */
	public $tabs = array();

	function getDefaultModel() {
		return null;
	}

	/**
	 * @param string $currentController
	 * @return string HTML
	 */
	public static function render($currentController) {

		$tabs = array(
			'admintrackingevents' => KText::_('TRACKING_TAB_EVENTS', 'Events'),
			'admingooglesetup'    => KText::_('TRACKING_TAB_GOOGLE', 'Google set-up'),
		);
		KenedoObserver::triggerEvent('onConfigboxTrackingTabs', array(&$tabs));

		$view = KenedoView::getView('ConfigboxViewAdmintrackingtabs');
		$view->tabs = array();
		foreach ($tabs as $controller => $title) {
			$view->tabs[] = array(
				'title' => $title,
				'url' => KLink::getRoute('index.php?option=com_configbox&controller='.$controller, false),
				'current' => ($controller === $currentController),
			);
		}
		return $view->getViewOutput();
	}

}
