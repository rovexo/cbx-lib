<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2SettingsFields — what the Settings screen's "Quotes" and "Sales partners"
 * fields read and write.
 *
 * Those settings are kept in the Commerce 2 key/value store (ConfigboxCommerce2Settings) and
 * nowhere else. The fields in ConfigboxModelConfig are therefore no columns: their definitions name
 * the two methods here as 'loadValue' / 'storeValue' (@see KenedoProperty::usesValueCallbacks), and
 * a field's name IS its key in the store.
 *
 * Reading goes through the same readers the rest of the code uses, so the form shows what is in
 * effect (a key that was never written shows its default). Writing applies the rules the two
 * retired screens applied, and writes only what differs from what is in effect - saving the
 * Settings screen untouched writes nothing.
 */
class ConfigboxCommerce2SettingsFields {

	/**
	 * The value in effect for one field.
	 *
	 * @param KenedoProperty $property
	 * @param object|null $record Unused - the settings are the store's, not the record's
	 * @return string|int|float
	 */
	public static function load($property, $record = null) {

		switch ($property->propertyName) {

			case 'quote_pricing_mode':
				return Commerce2QuoteService::getStorePricingMode();

			case 'quote_validity_days':
				return Commerce2QuoteService::getValidityDays();

			case 'partners_enabled':
				return (ConfigboxCommerce2Settings::get('partners_enabled', '1') !== '0') ? '1' : '0';

			case 'customers_enabled':
				return ConfigboxCommerce2CustomerArea::isEnabled() ? '1' : '0';

			case 'customer_area_shop_orders':
				return (ConfigboxCommerce2Settings::get('customer_area_shop_orders', '1') !== '0') ? '1' : '0';

			case 'partner_commission_percent':
				$rates = Commerce2CommissionService::getStoreRates();
				return $rates['commissionPercent'];

			case 'partner_overage_percent':
				$rates = Commerce2CommissionService::getStoreRates();
				return $rates['overagePercent'];

			case 'partner_refund_deduction':
				return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Commission\RefundDeductions::class)->isOn() ? '1' : '0';

			case 'partner_customer_disclosure':
				return ConfigboxCommerce2Partner::getStoreCustomerDisclosure();

			case 'partner_territories_enabled':
				return ConfigboxCommerce2Territory::isEnabled() ? '1' : '0';

			case 'partner_locator_enabled':
				return ConfigboxPartnerLocator::isSwitchedOn() ? '1' : '0';

			case 'partner_locator_map':
				return ((string) ConfigboxCommerce2Settings::get('partner_locator_map', '') === ConfigboxPartnerLocator::MAP_GOOGLE) ? ConfigboxPartnerLocator::MAP_GOOGLE : ConfigboxPartnerLocator::MAP_OWN;

			case 'partner_locator_geocoder':
				$geocoder = (string) ConfigboxCommerce2Settings::get('partner_locator_geocoder', '');
				return array_key_exists($geocoder, ConfigboxGeocoder::getServices()) ? $geocoder : ConfigboxGeocoder::SERVICE_OSM;

			case 'partner_locator_contact':
				return ConfigboxPartnerLocator::contactEnabled() ? '1' : '0';

			// The e-mail lists of before 3.8.162: the addresses of their row of the approval recipients.
			case 'partner_notify_emails':
			case 'company_request_notify_emails':
			case 'agent_notify_emails':
				return ConfigboxApprovalRecipients::getLegacyList($property->propertyName);

			case 'company_accounts_mode':
				return ConfigboxCommerce2CustomerArea::getCompanyAccountMode();

			case 'partner_welcome_auto':
				return ConfigboxCommerce2PartnerMail::welcomeIsAutomatic() ? '1' : '0';

			case 'partner_area_list_id':
				return ConfigboxCommerce2Partner::getAreaProductListId();

			case 'invitation_validity_days':
				return ConfigboxInvitationHelper::getValidityDays();

			case 'selections_shown_limit':
				return ConfigboxSelectionList::getLimit();

			case 'agent_access_personal':
				return ConfigboxAgentAccess::getModeFor(ConfigboxAgentAccess::KIND_PERSONAL);

			case 'agent_access_company':
				return ConfigboxAgentAccess::getModeFor(ConfigboxAgentAccess::KIND_COMPANY);

			case 'agent_access_partners':
				return ConfigboxAgentAccess::getModeFor(ConfigboxAgentAccess::KIND_PARTNER);

			case 'agent_request_approver':
				return ConfigboxAgentAccess::getApprover();

			case 'agent_order_approval':
				return ConfigboxAgentAccess::holdsAgentOrders() ? ConfigboxAgentAccess::ORDERS_HOLD : ConfigboxAgentAccess::ORDERS_AUTO;

			case 'quote_pricers_mode':
				return ConfigboxQuotePricing::getMode();

			case 'customer_webhooks':
				return ConfigboxCustomerWebhooks::isEnabled() ? '1' : '0';

			case 'customer_webhooks_max':
				return (string) ConfigboxCustomerWebhooks::getMax();

			case 'quote_own_line_prices':
				return ConfigboxLinePrices::staffMaySetPrices() ? '1' : '0';

			case 'partner_line_prices':
				return ConfigboxLinePrices::storeLetsPartnersChangePrices() ? '1' : '0';

			case 'partner_employee_visibility':
				return ConfigboxCommerce2PartnerTeam::getStoreVisibility();

			case 'partner_colleague_approval':
				return ConfigboxCommerce2PartnerTeam::invitesNeedApproval() ? '1' : '0';

			case 'acp_enabled':
			case 'ucp_enabled':
			case 'ap2_enabled':
				return ((string) ConfigboxCommerce2Settings::get($property->propertyName, '0') === '1') ? '1' : '0';

			case 'agent_invoice_for':
				return ConfigboxAgentCommerce::getInvoiceAudience();

			case 'agent_payment_terms':
				return ConfigboxAgentCommerce::getPaymentTerms();

			case 'agent_signatures':
				return ConfigboxAgentSignature::getMode();

			case 'agent_card_payments':
				return ConfigboxAgentPaymentHandlers::isEnabled() ? '1' : '0';

			case 'agent_network_tokens':
				return ConfigboxAgentPaymentHandlers::acceptsNetworkTokens() ? '1' : '0';

			case 'website_group_partners':
			case 'website_group_customers':
			case 'website_group_approvers':
			case 'website_group_store_approvers':
			case 'website_group_pricers':
				$groupId = ConfigboxSetupGroups::getStoredGroupId(substr($property->propertyName, strlen('website_group_')));
				return $groupId ? (string) $groupId : '';

		}

		// Sign-in security: the policy per kind of account (ConfigboxAccountSecurity).
		if (strpos($property->propertyName, 'signin_second_step_') === 0) {
			return ConfigboxAccountSecurity::getPolicy(substr($property->propertyName, strlen('signin_second_step_')));
		}

		// What regional sales managers may do: on unless the store switched it off.
		if (strpos($property->propertyName, 'manager_may_') === 0) {
			return ConfigboxCommerce2ManagerScope::isSwitchedOn(substr($property->propertyName, strlen('manager_may_'))) ? '1' : '0';
		}

		return (string) ConfigboxCommerce2Settings::get($property->propertyName, '');
	}

	/**
	 * Stores one field's submitted value. The property's own check() has run by now (a choice is one
	 * of the choices, a number is within its range); what is left is bringing the value into the
	 * form the store keeps.
	 *
	 * @param mixed $value
	 * @param KenedoProperty $property
	 * @param object|null $data The whole record being stored (unused)
	 * @return void
	 * @throws KenedoValidationException if the value cannot be stored as it is
	 */
	/**
	 * What the form submitted for another setting - for a field that only applies while that one is on.
	 *
	 * Not $data alone: a setting stored through these callbacks is unset from $data once stored
	 * (KenedoProperty::store()), so a switch positioned before the field is already gone from it.
	 *
	 * @param object|null $data
	 * @param string      $key
	 * @return string|null null when it was not submitted
	 */
	protected static function submitted($data, $key) {
		if (is_object($data) && isset($data->{$key})) {
			return (string) $data->{$key};
		}
		$value = KRequest::getVar($key, null, 'METHOD', 'raw');
		return ($value === null) ? null : (string) $value;
	}

	/**
	 * Who decides something is chosen only by somebody who has that right (Access\Staff\NamingRights).
	 *
	 * @param mixed          $value
	 * @param KenedoProperty $property
	 * @param string         $permission
	 * @throws KenedoValidationException
	 */
	protected static function assertMayName($value, $property, $permission) {
		if ((string) $value !== (string) self::load($property)) {
			\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Access\Staff\NamingRights::class)->assertMayName(array($permission));
		}
	}

	public static function store($value, $property, $data = null) {

		$key = $property->propertyName;

		if (self::isDormantPartnerSetting($key) || self::isDormantCustomerSetting($key)) {
			return;
		}

		// What regional sales managers may do: Yes or No, and nothing for a request that does not say.
		if (strpos($key, 'manager_may_') === 0) {

			if ($value === null || (string) $value === '' || !in_array(substr($key, strlen('manager_may_')), ConfigboxCommerce2ManagerScope::SWITCHES, true)) {
				return;
			}

			$value = ((string) $value === '1') ? '1' : '0';
		}

		// The website groups: kept where ConfigboxSetupGroups keeps them, any group of the site.
		if (strpos($key, 'website_group_') === 0) {
			$role = substr($key, strlen('website_group_'));
			if ($value === null || !in_array($role, array('partners', 'customers', 'approvers', 'store_approvers', 'pricers'), true)
				|| ((string) $value !== '' && !array_key_exists((string) $value, ConfigboxApprovalRecipients::getGroupChoices()))) {
				return;
			}
			if ((string) $value !== (string) self::load($property)) {
				ConfigboxSystemVars::setVar(ConfigboxSetupGroups::VAR_PREFIX.$role, (string) $value);
				ConfigboxSetupGroups::flushCache();
				// The people listed for approvals or pricing go into the new group, and the access level of
				// the Approvals / pricing page follows it (the old group keeps its members).
				if (in_array($role, array('store_approvers', 'pricers'), true) && (string) $value !== '') {
					ConfigboxApprovalRecipients::placeAllInGroup($role);
					ConfigboxSetupGroups::ensureAccessLevels();
				}
			}
			return;
		}

		switch ($key) {

			case 'quote_pricing_mode':
				if (!ConfigboxCommerceEnums::isValid('quotePricingMode', $value)) {
					return;
				}
				break;

			case 'quote_pricers_mode':
				if (!array_key_exists((string) $value, ConfigboxQuotePricing::getModeChoices())) {
					return;
				}
				self::assertMayName($value, $property, 'quotes:price');
				break;

			case 'partner_customer_disclosure':
				if (!ConfigboxCommerceEnums::isValid('customerDisclosure', $value)) {
					return;
				}
				break;

			case 'quote_validity_days':
				$value = max(1, min(3650, (int) $value));
				break;

			case 'invitation_validity_days':
				$value = max(1, min(90, (int) $value));
				break;

			case 'selections_shown_limit':
				$value = ConfigboxSelectionList::normalizeLimit($value);
				break;

			case 'partner_area_list_id':
				// A list that is not there (any more) is no list.
				$value = max(0, (int) $value);
				if ($value && !KenedoModel::getModel('ConfigboxModelLists')->getRecord($value)) {
					$value = 0;
				}
				break;

			case 'partners_enabled':
			case 'customers_enabled':
			case 'partner_territories_enabled':
			case 'partner_welcome_auto':
			case 'partner_line_prices':
			case 'partner_colleague_approval':
			case 'partner_refund_deduction':
				$value = ((string) $value === '1') ? '1' : '0';
				break;

			case 'partner_employee_visibility':
				if (!isset(ConfigboxCommerce2PartnerTeam::getVisibilityChoices()[(string) $value])) {
					return;
				}
				break;

			case 'quote_own_line_prices':
				// Nothing posted (a client that does not send it) changes nothing.
				if ($value === null || (string) $value === '') {
					return;
				}
				$value = ((string) $value === '1') ? '1' : '0';
				break;

			case 'partner_commission_percent':
			case 'partner_overage_percent':
				$value = Commerce2CommissionService::percent($value);
				break;

			case 'company_accounts_mode':
				if (!isset(ConfigboxCommerce2CustomerArea::getModes()[$value])) {
					return;
				}
				break;

			case 'company_request_notify_emails':

				// The field hides while company accounts are open, and a hidden field arrives empty:
				// the recipients are kept for when the store switches back.
				if (trim((string) $value) === '' && KRequest::getString('company_accounts_mode', '') !== ConfigboxCommerce2CustomerArea::MODE_REQUEST) {
					return;
				}

				self::storeLegacyList($value, $property);
				return;

			case 'agent_access_personal':
			case 'agent_access_company':
			case 'agent_access_partners':
				if (!array_key_exists((string) $value, ConfigboxAgentAccess::getModes())) {
					return;
				}
				break;

			case 'agent_request_approver':
				if (!array_key_exists((string) $value, ConfigboxAgentAccess::getApprovers())) {
					return;
				}
				self::assertMayName($value, $property, 'customers:approve');
				break;

			case 'agent_order_approval':
				if (!array_key_exists((string) $value, ConfigboxAgentAccess::getOrderApprovalModes())) {
					return;
				}
				break;

			case 'agent_host_orders':
			case 'punchout_host_orders':
			case 'customer_area_shop_orders':
			case 'customer_webhooks':
				$value = ((string) $value === '1') ? '1' : '0';
				break;

			case 'customer_webhooks_max':
				// Hidden while customer webhooks are off, and then posted empty: the number is kept.
				if (trim((string) $value) === '') {
					return;
				}
				$value = (string) max(1, min(ConfigboxCustomerWebhooks::MAX_MAX, (int) $value));
				break;

			case 'agent_host_payment_method':
			case 'agent_host_shipping_method':
			case 'punchout_host_payment_method':
			case 'punchout_host_shipping_method':

				$switch = (strpos($key, 'agent_') === 0) ? 'agent_host_orders' : 'punchout_host_orders';

				// Hidden while no shop orders are placed that way, and a hidden field arrives empty: the
				// method is kept for when the store switches it on again.
				if (trim((string) $value) === '' && KRequest::getString($switch, '') !== '1') {
					return;
				}

				$getter = (substr($key, -15) === '_payment_method') ? 'getHostAgentPaymentMethods' : 'getHostAgentShippingMethods';
				$offered = method_exists(KenedoPlatform::p(), $getter) ? KenedoPlatform::p()->$getter() : array();

				if ((string) $value !== '' && !array_key_exists((string) $value, $offered)) {
					return;
				}
				break;

			case 'acp_enabled':
			case 'ucp_enabled':
			case 'ap2_enabled':
				// A hidden field is posted empty (kenedo.js): AP2 keeps its choice while UCP is off.
				if ($key === 'ap2_enabled' && self::submitted($data, 'ucp_enabled') !== null && self::submitted($data, 'ucp_enabled') !== '1') {
					return;
				}
				$value = ((string) $value === '1') ? '1' : '0';
				break;

			case 'agent_invoice_for':
				if (!array_key_exists((string) $value, ConfigboxAgentCommerce::getInvoiceAudiences())) {
					return;
				}
				break;

			case 'agent_payment_terms':
				if (!array_key_exists((string) $value, ConfigboxAgentCommerce::getPaymentTermChoices())) {
					return;
				}
				break;

			case 'agent_signatures':
				if (!array_key_exists((string) $value, ConfigboxAgentSignature::getModes())) {
					return;
				}
				break;

			case 'agent_card_payments':
				$value = ((string) $value === '1') ? '1' : '0';
				break;

			case 'agent_network_tokens':
				// Hidden while agents may not pay, and then posted empty: the choice is kept.
				if (self::submitted($data, 'agent_card_payments') !== null && self::submitted($data, 'agent_card_payments') !== '1') {
					return;
				}
				$value = ((string) $value === '1') ? '1' : '0';
				break;

			case 'google_pay_merchant_id':
				if (self::submitted($data, 'agent_card_payments') !== null && self::submitted($data, 'agent_card_payments') !== '1') {
					return;
				}
				$value = preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) $value));
				break;

			case 'agent_key_directories':
				// Hidden while signatures are not checked, and then posted empty: the list is kept.
				if (self::submitted($data, 'agent_signatures') === ConfigboxAgentSignature::MODE_OFF) {
					return;
				}
				$lines = array();
				foreach (preg_split('/\r\n|\r|\n/', (string) $value) as $line) {
					$line = trim($line);
					if ($line === '') {
						continue;
					}
					if (!preg_match('#^https://[^\s/]+#i', $line) || filter_var(str_replace(array('{keyid}', '{keyId}'), 'k', $line), FILTER_VALIDATE_URL) === false) {
						throw KenedoValidationException::forProperty($property, sprintf(KText::_('AGENTCOM_SETTING_DIRECTORIES_INVALID', 'Not an https address: %s'), $line));
					}
					$lines[] = $line;
				}
				$value = implode("\n", array_values(array_unique($lines)));
				break;

			case 'agent_notify_emails':
			case 'partner_notify_emails':
				self::storeLegacyList($value, $property);
				return;

			// The dealer locator: its fields hide (and post empty) while it is switched off, and the key
			// while the built-in map is chosen - what is stored then stays for when they show again.
			case 'partner_locator_enabled':
			case 'partner_locator_contact':
				if ($value === null || (string) $value === '') {
					return;
				}
				$value = ((string) $value === '1') ? '1' : '0';
				break;

			case 'partner_locator_map':
				if (!array_key_exists((string) $value, ConfigboxPartnerLocator::getMapChoices())) {
					return;
				}
				break;

			case 'partner_locator_geocoder':
				if (!array_key_exists((string) $value, ConfigboxGeocoder::getServices())) {
					return;
				}
				break;

			case 'partner_locator_google_key':
				$value = trim((string) $value);
				// Hidden (built-in map chosen, or the locator off): posted empty - the key is kept.
				if ($value === '' && self::submitted($data, 'partner_locator_map') !== ConfigboxPartnerLocator::MAP_GOOGLE) {
					return;
				}
				if ($value !== '' && !preg_match('/^[A-Za-z0-9_-]{20,200}$/', $value)) {
					throw KenedoValidationException::forProperty($property, KText::_('LOCATOR_SETTINGS_GOOGLE_KEY_INVALID', 'That does not look like a Google API key. Copy the key from the Google Cloud console - letters, digits, dashes and underscores.'));
				}
				break;

		}

		// Sign-in security: one of the three policies, or nothing is written (an invisible field arrives empty).
		if (strpos($key, 'signin_second_step_') === 0 && !array_key_exists((string) $value, ConfigboxAccountSecurity::getPolicies())) {
			return;
		}

		// Nothing changed: nothing is written. A key that was never set stays unset, and keeps
		// following its default.
		if ((string) $value === (string) self::load($property)) {
			return;
		}

		ConfigboxCommerce2Settings::set($key, (string) $value);

		// Whether the store works with sales partners decides what the partner lookups answer.
		if ($key === 'partners_enabled') {
			ConfigboxCommerce2Partner::flushCache();
		}

		// The dealer locator switched on or off: its menu items follow (ConfigboxPartnerLocator::syncMenuItems).
		if ($key === 'partner_locator_enabled') {
			ConfigboxPartnerLocator::syncMenuItems();
		}

	}

	/**
	 * One of the e-mail lists of before 3.8.162 (now hidden in the form, still in the settings API):
	 * written into its row of the approval recipients. Not when the form's recipients picker came with
	 * the same request - the picker is what the person edited, the hidden list only echoes the old state.
	 *
	 * @param mixed $value
	 * @param KenedoProperty $property
	 * @throws KenedoValidationException
	 */
	protected static function storeLegacyList($value, $property) {

		if ($value === null || KRequest::getVar(ConfigboxApprovalRecipients::SETTING_KEY, null) !== null) {
			return;
		}

		$invalid = ConfigboxCommerce2PartnerMail::invalidAddresses($value);

		if ($invalid) {
			throw KenedoValidationException::forProperty($property, sprintf(KText::_('COMMERCE2_PARTNER_SETTINGS_NOT_ADDRESSES', 'These are not e-mail addresses: %s'), implode(', ', $invalid)));
		}

		$value = implode("\n", ConfigboxCommerce2PartnerMail::parseAddresses($value));

		if ($value === self::load($property)) {
			return;
		}

		// Only accounts decide and are told (3.8.285): an address of nobody is refused, not dropped.
		$unknown = array();
		foreach (ConfigboxCommerce2PartnerMail::parseAddresses($value) as $email) {
			if (!ConfigboxBackOfficeAccounts::findAccountIdByEmail($email)) {
				$unknown[] = $email;
			}
		}

		if ($unknown) {
			throw KenedoValidationException::forProperty($property, sprintf(KText::_('APPROVALS_RECIPIENTS_NO_ACCOUNT', 'No account of your website has these addresses: %s. Only user accounts can decide approvals.'), implode(', ', $unknown)));
		}

		ConfigboxApprovalRecipients::setLegacyList($property->propertyName, $value);
	}

	/**
	 * Whether a key is one of the sales partner settings that are left alone right now, because the
	 * store does not work with sales partners.
	 *
	 * Switched off, the form hides those fields - and a Kenedo form empties a field it hides
	 * (kenedo.js, setPropertyVisibility). What it then posts is not what the store chose, so none
	 * of it is stored: the terms, texts and recipients are kept and are back when sales partners are
	 * switched on again. That was the rule of the screen these settings came from.
	 *
	 * `partners_enabled` itself is stored first (its position in the form is the lowest of the
	 * group), so within one save this already answers for the switch as it was just set.
	 *
	 * @param string $key
	 * @return bool
	 */
	public static function isDormantPartnerSetting($key) {

		// The sales partner settings, what regional sales managers may do for their partners, and the
		// three partner fields in other groups that hide with them (ConfigboxModelConfig::addScreenLayout).
		$otherGroups = array('website_group_partners', 'signin_second_step_partner', 'agent_access_partners');

		if ($key === 'partners_enabled' || (strpos($key, 'partner_') !== 0 && strpos($key, 'manager_may_') !== 0 && !in_array($key, $otherGroups, true))) {
			return false;
		}

		// The switch as this very request sets it, when it sets it - so the rule does not hang on the
		// form's order (those three groups come after Sales partners today, but a move would silently
		// break it), and it holds for a write that does not come from the form.
		$submitted = self::submitted(null, 'partners_enabled');
		if ($submitted !== null && $submitted !== '') {
			return ($submitted !== '1');
		}

		return (ConfigboxCommerce2Settings::get('partners_enabled', '1') === '0');

	}

	/**
	 * Whether a key is one of the direct-customer settings that are left alone right now, because the
	 * store sells to no direct customers - the same rule as isDormantPartnerSetting(): the form hides
	 * them and posts them empty, so nothing of them is stored, and the store's choices are back when
	 * direct customers are switched on again. `customers_enabled` keeps the lowest position of its
	 * group, so within one save this already answers for the switch as it was just set.
	 *
	 * @param string $key
	 * @return bool
	 */
	public static function isDormantCustomerSetting($key) {

		if (!in_array($key, array('company_accounts_mode', 'company_request_notify_emails', 'customer_area_shop_orders'), true)) {
			return false;
		}

		return (ConfigboxCommerce2CustomerArea::isEnabled() == false);

	}

	/**
	 * The link that opens the Settings screen with one of its groups unfolded.
	 *
	 * @param string $group The group's property name: 'quotes_start' or 'sales_partners_start'
	 * @param string $extraQuery Further query string, e.g. '&in_modal=1&tmpl=component'
	 * @return string
	 * @see KenedoPropertyGroupstart::isOpenedByRequest()
	 */
	public static function getSettingsLink($group, $extraQuery = '') {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminconfig&open='.$group.$extraQuery, false);
	}

}
