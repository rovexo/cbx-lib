<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The step's body, by its type: body_<type> (features, compliance, info, fields, action, links, jobs, summary), and
 * for a step of its own class the part the class names (ConfigboxSetupStep::getPart(), step_<key> by default).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$type = $this->step['type'];

if ($this->stepObject && $type === 'custom') {
	$this->renderView($this->stepObject->getPart());
}
elseif (in_array($type, array('features', 'compliance', 'info', 'fields', 'action', 'links', 'jobs', 'summary'), true)) {
	$this->renderView('body_'.$type);
}

// Parts every step may name: under the body (partsEnd) - the legal step's accessibility statement, the accounts
// step's website groups.
foreach ($this->step['partsEnd'] as $part) {
	$this->renderView($part);
}
