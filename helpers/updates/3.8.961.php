<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.961 - where the back office has users of its own (Magento), the people named for requests are those
 * (Rovexo\CbxCore\Sales\Approvals\Recipients\CustomersToStaff).
 *
 * A customer named so far becomes the administration user with the same e-mail address. One without such a user is no
 * longer named: the log and a notice on the dashboard say who. A list that would name nobody after that goes to those
 * whose role lets them decide it.
 *
 * Does nothing on the other hosts. Can run again: it converts once.
 */

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Sales\Approvals\Recipients\CustomersToStaff;

if (ConfigboxUpdateHelper::tableExists('#__cbx_commerce2_sysvar')) {
	ConfigboxCommerce2Settings::flushCache();
	Cbx::get(CustomersToStaff::class)->convert();
}
