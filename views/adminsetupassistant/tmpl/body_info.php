<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminsetupassistant */
if ($this->step['part'] !== '') {
	$this->renderView($this->step['part']);
}
