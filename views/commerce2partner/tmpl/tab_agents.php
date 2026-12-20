<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The AI agents tab: the content of the view agentaccess, inside this area's frame.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
// The same content as the page of its own (view agentaccess), inside this area's frame.
$agentView = KenedoView::getView('ConfigboxViewAgentaccess');
$agentView->embedded = true;
$agentView->prepareTemplateVars();
$agentView->renderView('content');
