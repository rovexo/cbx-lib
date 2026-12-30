<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.920 - products, configurator pages and product lists get a web address in every active language.
 *
 * Until now a record saved before a language was added had none there, and could not be opened in it. The address is made
 * from the title in that language, else from the title in the store's default language, as when a record is saved. One that
 * is there is never changed.
 *
 * Does nothing on Magento, where the addresses are Magento's. Can run again, also after a stop halfway: it makes what is missing.
 */

$made = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Catalog\Translation\WebAddresses::class)->complete();

if ($made > 0) {
	KLog::log($made.' web addresses made for languages that had none.', 'upgrade');
}
