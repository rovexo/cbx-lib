<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The authoring assistant panel in the admin shell.
 *
 * A subview of ConfigboxViewAdmin, rendered on every back-office screen so a conversation survives
 * moving around the admin - which it has to, because the assistant's own navigation moves the admin
 * around while it works. Its stylesheet and init call are declared on the chrome view, the same way
 * the help drawer's are: the panel lives OUTSIDE `.configbox-ajax-target`, so it is never re-rendered
 * by a screen change and never gets a second chance to load its assets.
 *
 * Nothing is rendered at all when the assistant is switched off or has no API key - no markup, no
 * toggle, no endpoint anybody could poke at from a screen that never offered it.
 *
 * @see ConfigboxAdminAssistantHelper
 * @see ConfigboxViewAdmin  the chrome that renders this and carries its assets
 */
class ConfigboxViewAdminassistant extends KenedoView {

	/** @var string The admin screen the panel is sitting on - the request's controller. */
	public $screen = '';

	/** @var bool Whether navigation the assistant asks for is applied without the admin clicking. */
	public $followAlong = true;

	/** @var string What the assistant is allowed to change, for the disclosure in the header. */
	public $reachLabel = '';

	function prepareTemplateVars() {

		$this->screen = KRequest::getKeyword('controller', 'admindashboard');

		$settings = ConfigboxAdminAssistantHelper::getSettings();

		$this->followAlong = !empty($settings['followAlong']);

		$labels = array(
			'catalog'    => KText::_('products and their questions'),
			'store'      => KText::_('products and store settings'),
			'everything' => KText::_('everything in the back office'),
		);

		$this->reachLabel = isset($labels[$settings['reach']]) ? $labels[$settings['reach']] : $labels['catalog'];

	}

}
