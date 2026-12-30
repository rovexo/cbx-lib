<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The data of one add-on as a ZIP of JSON files (spec §6.1, decision D5): offered on the licence
 * screen while the add-on runs and for 90 days after it ended. The REST API is itself the `ai`
 * add-on, so this download is the export path of a store without it.
 *
 * Never a secret: columns whose name says they hold one (secrets, token hashes, passwords, keys,
 * encrypted values) are left out, and API keys travel with their names and scopes only.
 */
class ConfigboxLicenseExport {

	/** Columns that never leave the store this way. */
	const SECRET_COLUMNS = '/(secret|token_hash|password|passphrase|_enc$|encrypted|credential|private_key|api_key|apikey|signing_key|auth_code)/i';

	/**
	 * What one add-on's download holds: file name => [table, where].
	 *
	 * @param string $addon
	 * @return array[]
	 */
	public static function getParts($addon) {

		switch ($addon) {

			case ConfigboxLicense::ADDON_PORTAL:
				return array(
					'sales-partners.json'          => array('#__cbx_party', '`id` IN (SELECT DISTINCT `owner_agent_party_id` FROM `#__cbx_party` WHERE `owner_agent_party_id` IS NOT NULL)'),
					'partner-customers.json'       => array('#__cbx_party', '`owner_agent_party_id` IS NOT NULL'),
					'party-relationships.json'     => array('#__cbx_party_relationship', ''),
					'regional-sales-managers.json' => array('#__cbx_regional_sales_manager', ''),
					'sales-territories.json'       => array('#__cbx_sales_partner_territory', ''),
					'partner-product-rates.json'   => array('#__cbx_sales_partner_product', ''),
					'customer-group-rates.json'    => array('#__cbx_product_group_rate', ''),
				);

			case ConfigboxLicense::ADDON_AI:
				return array(
					'conversations.json'          => array('#__cbx_chat_conversations', ''),
					'conversation-turns.json'     => array('#__cbx_chat_turns', ''),
					'recommendations.json'        => array('#__cbx_chat_recommendations', ''),
					'recommendation-evidence.json' => array('#__cbx_chat_recommendation_evidence', ''),
					'agent-requests.json'         => array('#__cbx_agent_request', ''),
					'agent-connections.json'      => array('#__cbx_agent_connection', ''),
					'api-keys.json'               => array('#__cbx_api_tokens', ''),
					'webhooks.json'               => array('#__cbx_webhooks', ''),
					'system-accesses.json'        => array('#__cbx_machine_access', ''),
					'punchout-accounts.json'      => array('#__cbx_punchout_account', ''),
					'agent-activity.json'         => array('#__cbx_agent_log', ''),
				);

			case ConfigboxLicense::ADDON_BOM:
				return array(
					'parts.json'                  => array('#__cbx_bom_parts', ''),
					'part-sources.json'           => array('#__cbx_part_sources', ''),
					'materials-groups.json'       => array('#__cbx_bom_groups', ''),
					'materials-rows.json'         => array('#__cbx_bom_items', ''),
					'materials-row-attributes.json' => array('#__cbx_bom_item_attributes', ''),
					'materials-row-choices.json'  => array('#__cbx_bom_item_choices', ''),
					'kits.json'                   => array('#__cbx_bom_kits', ''),
					'kit-items.json'              => array('#__cbx_bom_kit_items', ''),
					'reference-configurations.json' => array('#__cbx_bom_reference_configs', ''),
					'order-materials.json'        => array('#__cbx_classic_order_bom_lines', ''),
					'order-materials-commerce.json' => array('#__cbx_order_line_bom', ''),
				);
		}

		return array();
	}

	/**
	 * What somebody needs to download an add-on's data: every permission named, because the ZIP holds whole tables.
	 *
	 * @param string $addon
	 * @return string[]
	 */
	public static function getPermissions($addon) {

		switch ($addon) {
			case ConfigboxLicense::ADDON_PORTAL: return array('customers:view');
			case ConfigboxLicense::ADDON_AI: return array('conversations:view', 'connections:view', 'customers:view', 'orders:view');
			case ConfigboxLicense::ADDON_BOM: return array('materials:view', 'orders:view');
		}

		return array();
	}

	/**
	 * @param string $addon
	 * @return bool Whether whoever is signed in may download an add-on's data
	 */
	public static function mayDownload($addon) {

		$access = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Access\AccessCheck::class);
		$permissions = self::getPermissions($addon);

		if (!$permissions) {
			return $access->isUnlimited();
		}

		foreach ($permissions as $permission) {
			if (!$access->may($permission)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Builds the ZIP in the temp directory.
	 *
	 * @param string $addon
	 * @return string Its path, or '' when it could not be made
	 */
	public static function buildZip($addon) {

		if (!class_exists('ZipArchive')) {
			KLog::log('Licence export: the PHP zip extension is missing.', 'error');
			return '';
		}

		$dir = rtrim((string) KenedoPlatform::p()->getTmpPath(), '/');
		if ($dir === '' || !is_dir($dir) || !is_writable($dir)) {
			$dir = rtrim(sys_get_temp_dir(), '/');
		}

		$path = $dir.'/cbx-'.$addon.'-export-'.bin2hex(random_bytes(6)).'.zip';
		$zip = new ZipArchive();

		if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
			return '';
		}

		$manifest = array(
			'addon' => $addon,
			'name' => ConfigboxLicense::getAddonName($addon),
			'site' => ConfigboxLicense::getSiteUrl(),
			'exportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
			'files' => array(),
			'note' => 'The data of this add-on as it is stored. Secrets (keys, passwords, signing secrets) are never part of it.',
		);

		foreach (self::getParts($addon) as $file => $part) {
			$rows = self::readTable($part[0], $part[1]);
			if ($rows === null) {
				continue;
			}
			$zip->addFromString($file, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
			$manifest['files'][$file] = count($rows);
		}

		$zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		$zip->close();

		return is_file($path) ? $path : '';
	}

	/**
	 * @param string $table
	 * @param string $where
	 * @return array[]|null null when the table is not there (a host without it)
	 */
	protected static function readTable($table, $where) {

		$db = KenedoPlatform::getDb();

		try {
			$db->setQuery("SELECT * FROM `".$table."`".($where !== '' ? ' WHERE '.$where : ''));
			$rows = $db->loadAssocList() ?: array();
		}
		catch (Throwable $e) {
			return null;
		}

		foreach ($rows as $i => $row) {
			foreach (array_keys($row) as $column) {
				if (preg_match(self::SECRET_COLUMNS, (string) $column) === 1) {
					unset($rows[$i][$column]);
				}
			}
		}

		return array_values($rows);
	}

}
