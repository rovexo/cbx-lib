<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2customer
 *
 * "AI agents": what an assistant can do for this customer, where their account stands, the request
 * where the store enables accounts on request, how to connect one, the connections with their
 * optional limits. The same content as the partner area's tab (view agentaccess holds it).
 */
$agentView = KenedoView::getView('ConfigboxViewAgentaccess');
$agentView->embedded = true;
$agentView->prepareTemplateVars();
$agentView->renderView('content');
