<?php
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.200 - Payment secrets off the orders.
 *
 *   1. The credentials of the classic payment methods (`#__configbox_payment_methods.params`) are encrypted
 *      where they were still stored in plain text - the settings each connector declares in
 *      `<connector>_get_secret_setting_keys()`.
 *   2. Every order's frozen copy of the payment methods it was offered
 *      (`#__cbcheckout_order_payment_methods.params`) loses its credentials. Connectors read them from the
 *      live method at payment time now (ConfigboxPaymentSecrets).
 *
 * Both steps are idempotent (an encrypted value is never encrypted again; a stripped blob comes back
 * unchanged, byte for byte). Step 2 works per distinct blob in one transaction. Unpaid orders whose payment
 * method was deleted or moved to another connector cannot be charged online any more - the count is logged
 * and the setup checklist lists them.
 *
 * @see ConfigboxPaymentSecrets, docs/technical/com_configbox_payment_secrets.md
 */

$encrypted = ConfigboxPaymentSecrets::encryptStoredMethodSecrets();
KLog::log('3.8.200: payment methods whose credentials were encrypted: '.$encrypted, 'info');

$stripped = ConfigboxPaymentSecrets::stripFrozenOrderSecrets();
KLog::log('3.8.200: credentials removed from '.$stripped['rows'].' order payment-method rows ('.$stripped['blobs'].' distinct settings).'
	.($stripped['undeclared'] ? ' Connectors without a declaration (stripped by name pattern): '.implode(', ', $stripped['undeclared']).'.' : '')
	.' Unpaid orders whose payment method is gone: '.$stripped['unpayable'].'.', 'info');
