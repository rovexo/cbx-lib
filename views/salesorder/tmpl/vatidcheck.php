<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The VAT ID check the order was taxed with: VIES's answer, consultation number and date, "not verified", and
 * Check the VAT ID again. The panel itself is ConfigboxViewAdminvatidcheck (override templates/adminvatidcheck/default.php
 * to change it everywhere, or this part to change it here only).
 *
 * Uses $this->vatIdCheckHtml.
 *
 * @var $this ConfigboxViewSalesOrder
 */
echo $this->vatIdCheckHtml;
