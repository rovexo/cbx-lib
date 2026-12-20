<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Signed in as <name>" with Log out, at the end of the Account tab of the customer area and the partner area
 * (default.php of both; at the end of every tab where the platform has no Account tab). Hidden while the tab row is
 * one button, as on a phone: its menu has Log out as the last entry then (commerce2partner/tabs.php).
 *
 * @var $this ConfigboxViewCommerce2customer|ConfigboxViewCommerce2partner
 */
?>
<div class="c2p-area-signed-in"><?php echo ConfigboxUserHelper::getSignedInBarHtml('cb-btn cb-btn-outline cb-btn-sm');?></div>
