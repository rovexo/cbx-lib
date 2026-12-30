<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.321 - AI providers other than Anthropic (ConfigboxAiModels, ConfigboxAiGateway).
 *
 * One API key per provider, next to the Anthropic key (`ai_api_key`) in the AI settings' own table.
 * Stored encrypted (the secret property type), so wider than a key itself: an encrypted value is the
 * key in base64 plus a prefix and nonce. Nullable - a store without an account at a provider has none.
 *
 * The model settings (ai_model, ai_analysis_model, ai_admin_model) keep their values: an Anthropic
 * model's choice is its bare id, as before.
 *
 * One ALTER for every missing column. Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

$columns = array(
	'ai_key_openai',
	'ai_key_google',
	'ai_key_xai',
	'ai_key_mistral',
	'ai_key_deepseek',
	'ai_key_moonshot',
	'ai_key_minimax',
	'ai_key_qwen',
);

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_ai')) {

	$additions = array();

	foreach ($columns as $column) {
		if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', $column) == false) {
			$additions[] = "ADD `".$column."` VARCHAR(1024) CHARACTER SET ".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE ".ConfigboxUpdateHelper::TARGET_COLLATION." NULL DEFAULT NULL";
		}
	}

	if (count($additions)) {
		$db->setQuery("ALTER TABLE `#__configbox_config_ai` ".implode(', ', $additions));
		$db->query();
	}

}
