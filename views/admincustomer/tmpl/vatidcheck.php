<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What VIES said about the customer's VAT ID, with Check the VAT ID again. The panel itself is
 * ConfigboxViewAdminvatidcheck (override templates/adminvatidcheck/default.php to change it everywhere).
 *
 * Uses $this->vatIdCheckHtml.
 *
 * @var $this ConfigboxViewAdmincustomer
 */
echo $this->vatIdCheckHtml;
