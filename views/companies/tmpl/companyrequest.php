<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Account requests: what the request of somebody who asks for a company account to buy with opens to. The same as the other kind
 * of account (accountrequest.php); a file of its own, so that one kind can be overridden alone.
 *
 * @var $this ConfigboxViewCompanies
 */
$this->renderView('accountrequest');
