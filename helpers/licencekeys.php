<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The public keys the licence server signs entitlements with (Ed25519, base64url, 32 bytes).
 *
 * `kid` => key. A new key is added here one release before the server starts signing with it; the
 * old one stays two releases (spec com_configbox_licensing_addons_spec.md §7.4). The private keys
 * live only on the licence server - never in any repository.
 *
 * Kept in step with the encoded engine's ConfigboxAddonHelper::ENTITLEMENT_KEYS (configbox-protected-files,
 * both CB4 sets) - the engine verifies the token itself, so a key missing there refuses every token.
 *
 * The TEST key pair of the development mock (build/licence-mock/) is deliberately NOT here: it is
 * read from build/, which no release package contains, and only on a development host with the
 * development mode switched on (ConfigboxLicenseVerifier::getTestKey()).
 */
class ConfigboxLicenceKeys {

	/** @var string[] kid => base64url public key */
	const KEYS = array(
		// Production, licenses.cbx-configurator.com (since 2026-12)
		'2026-12' => 'u7CEQzkE2QlhGr7wJ_WJvLa5l4FKhGqXMkFbFmTVJ6E',
	);

}
