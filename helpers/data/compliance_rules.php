<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The country rules behind the setup assistant's "Your country and the law", the Settings section "Legal and tax"
 * and the help pages (ConfigboxComplianceRules). Our best effort from careful research on the date in lastChecked -
 * not legal or tax advice; the wording carries the disclaimer (COMPLIANCE_DISCLAIMER_*).
 *
 * A STORE CHANGES OR EXTENDS IT in its customization folder: <customization>/compliance/country_rules.php returns an
 * array of the same shape, merged over this one key by key (array_replace_recursive) - a new country under profiles,
 * another level or text for one feature of a shipped country. The event onConfigboxGetComplianceRules (&$rules) comes
 * last. @see docs/customization/com_configbox_compliance.md
 *
 * SHAPE
 *
 *   lastChecked   Y-m-d, shown on the help pages and the switches screen
 *   profiles      key => profile. The key is an ISO 3166 alpha-2 code, or EU (an EU member state without a profile
 *                 of its own) or default (no rules on file). A profile:
 *     extends       another profile's key: its rules are the base, this profile's replace them feature by feature
 *     noRules       true: "We have no rules on file for this country" is shown with the list
 *     delivery      the labels of "Where do you deliver?": home, region ('' = not asked), world - %s is the country
 *     rules         feature key (ConfigboxComplianceRules::getFeatures()) => rule
 *
 *   A rule:  level    required | recommended | choice | not_needed | not_for_country | builtin
 *            why      one line: why, for this country (KText)
 *            badge    optional: the badge's own text instead of the level's ("Required past EUR 10,000")
 *            preset   optional 0|1: the switch's value for a new store; default: on for required and recommended,
 *                     off for not_needed and not_for_country, the feature's default for choice
 *            businessesOnly / consumersOnly   a rule of the same shape that replaces it when the store sells to
 *                     businesses only / consumers only ("Who buys from you?")
 *            homeOnly a rule that replaces it when the store delivers only at home ("Where do you deliver?")
 *            law      optional, for a required rule: the law that requires it ("EU law") - the dialog for turning it off
 *                     says "For a store in Germany that sells to consumers, EU law has required this since ...";
 *                     without it the dialog says the law requires it, with the why
 *            since    optional, with law: Y-m-d from when the law requires it
 *            audience optional, with law: consumers (default) | businesses | all - who the store sells to in that sentence
 *
 *   A profile may also say how long orders are kept:
 *     retention     years (the preset of "Keep orders for ... years" in the setup assistant) and note (one line,
 *                   KText, shown under that field). The figures of the note are values here, with their source, put
 *                   into the text as placeholders - a language file holds the words, never the figures.
 *
 *   And the consumer's right of withdrawal, where the law of the country sets it:
 *     withdrawal    periodDays (the least withdrawal period the law gives), returnDays (within how many days the
 *                   consumer sends the goods back), refundDays (within how many days the store refunds), goodsStart
 *                   (when the period for goods starts: 'receipt' - the day the consumer receives them), source (the
 *                   law). ConfigboxComplianceRules::getWithdrawalTerms() reads it; the withdrawal policy template, the
 *                   text after a withdrawal and the period's help put these figures in. A country without it gets
 *                   those texts without figures - never one we do not know.
 *
 * FIGURES. Periods, dates, amounts and rates are values in this file (or the code), never words of a text: a text takes
 * them through sprintf placeholders, so every language says what the data says.
 *
 * A feature a profile does not name is not listed for that country (second_tax shows for Canada only).
 */

$euDelivery = array(
	'home' => KText::_('COMPLIANCE_DELIVERY_HOME_COUNTRY', 'Within your country (%s)'),
	'region' => KText::_('COMPLIANCE_DELIVERY_EU', 'To other EU countries'),
	'world' => KText::_('COMPLIANCE_DELIVERY_OUTSIDE_EU', 'Outside the EU'),
);

$euOnly = array('level' => 'not_for_country', 'why' => KText::_('COMPLIANCE_WHY_EU_ONLY', 'EU rules only.'));
$aiConsent = array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_AI_CONSENT', 'Visitors always see that they talk to an AI. An extra “I agree” click is optional.'));
$privacyTools = array('level' => 'builtin', 'why' => KText::_('COMPLIANCE_WHY_PRIVACY_TOOLS', 'Download or anonymise a customer\'s data when they ask. Nothing happens by itself.'));
$accessibility = array('level' => 'builtin', 'why' => KText::_('COMPLIANCE_WHY_ACCESSIBILITY', 'Skip link, visible focus and a clear error summary on the storefront.'));
$proofOnly = array('level' => 'recommended', 'why' => KText::_('COMPLIANCE_WHY_LEGAL_PROOF', 'Not required by law, but keeps proof of the terms each customer accepted.'));
$invoicesRecommended = array('level' => 'recommended', 'why' => KText::_('COMPLIANCE_WHY_INVOICES', 'Make the invoice in CBX when an order is paid. Off if your accounting software makes them.'));
$staffAudit = array('level' => 'recommended', 'why' => KText::_('COMPLIANCE_WHY_STAFF_AUDIT', 'Shows who in your team looked at or downloaded a customer\'s data – helps you prove you protect it.'));
$exemptionsChoice = array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_EXEMPTIONS_CHOICE', 'Customers who buy without tax, with a certificate. Mostly used in the US and Canada.'));
$einvoiceB2cOnly = array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_EINVOICE_B2C', 'Only for invoices to businesses.'));
$day = function ($ymd) { return ConfigboxComplianceRules::formatDay($ymd); };

// The consumer's right of withdrawal in the EU - Directive 2011/83/EU: 14 days to withdraw (Art. 9(1)), the store refunds
// within 14 days of learning of it (Art. 13(1)), the consumer sends the goods back within 14 days (Art. 14(1)). The button
// (Art. 11a, added by Directive (EU) 2023/2673) applies from 19 June 2026 (Art. 2 of that directive).
// For goods the period starts on the day the consumer (or a person they name) takes possession of them (Art. 9(2)(b)),
// for services on the day the contract is concluded (Art. 9(2)(a)): goodsStart 'receipt'.
$euWithdrawal = array('periodDays' => 14, 'returnDays' => 14, 'refundDays' => 14, 'goodsStart' => 'receipt', 'source' => 'Directive 2011/83/EU, Art. 9(1), 9(2), 13(1), 14(1)');
$euWithdrawalButtonSince = '2026-06-19';
// The UK - Consumer Contracts (Information, Cancellation and Additional Charges) Regulations 2013: 14 days to cancel
// (reg. 30, 31), the trader refunds within 14 days (reg. 34), the consumer sends the goods back within 14 days (reg. 35).
// For goods the period ends 14 days after the day the goods come into the consumer's physical possession (reg. 30(3)).
$gbWithdrawal = array('periodDays' => 14, 'returnDays' => 14, 'refundDays' => 14, 'goodsStart' => 'receipt', 'source' => 'Consumer Contracts Regulations 2013, reg. 30, 31, 34, 35');

// E-invoices between businesses. Germany: § 27 Abs. 38 UStG (Wachstumschancengesetz) - from 1 January 2027 for businesses
// with more than EUR 800,000 turnover in the year before, from 1 January 2028 for all. Belgium: Peppol between businesses
// since 1 January 2026 (law of 6 February 2024). France: loi n° 2023-1322 (loi de finances pour 2024), art. 91 - every
// business receives from 1 September 2026; large and mid-size businesses send from then, small ones from 1 September 2027.
$deEinvoice = array('largeFrom' => '2027-01-01', 'turnover' => 800000, 'allFrom' => '2028-01-01');
$beEinvoiceSince = '2026-01-01';
$frEinvoice = array('receiveFrom' => '2026-09-01', 'smallSendFrom' => '2027-09-01');

// How long books and invoices are kept - the preset of "Keep orders for" (years) and the line under it.
// EU: 5 to 10 years across the member states. DE: invoices 8 years (§ 14b UStG, since 1 January 2025), books 10 years
// (§ 147 AO). AT: 7 years (§ 132 BAO). CH: 10 years (Art. 958f OR). GB: 6 years for VAT records (VAT Notice 700/21).
// CA: 6 years from the end of the tax year (Income Tax Act s. 230(4), Excise Tax Act s. 286(3)). US: 3 to 7 years
// depending on the tax (IRS, "How long should I keep records?").
$euRetention = array('from' => 5, 'to' => 10);
$deRetention = array('invoices' => 8, 'books' => 10);
$atRetention = 7;
$chRetention = 10;
$gbRetention = 6;
$caRetention = 6;
$usRetention = array('from' => 3, 'to' => 7);

return array(

	'lastChecked' => '2026-12-21',

	'profiles' => array(

		// An EU member state without a profile of its own - and the base of DE, AT, BE and FR
		'EU' => array(
			'delivery' => $euDelivery,
			'retention' => array('years' => 10, 'note' => sprintf(KText::_('COMPLIANCE_RETENTION_EU_YEARS', 'Usually %1$s to %2$s years for invoices and books, depending on the country – ask your accountant.'), $euRetention['from'], $euRetention['to'])),
			'withdrawal' => $euWithdrawal,
			'rules' => array(
				'legal_checkout' => array(
					'level' => 'required',
					'why' => KText::_('COMPLIANCE_WHY_EU_LEGAL', 'Consumers in the EU must see your terms, the withdrawal policy and the total before they order, and get them by e-mail.'),
					'law' => KText::_('COMPLIANCE_LAW_EU', 'EU law'), 'since' => '2014-06-13',
					'businessesOnly' => array('level' => 'recommended', 'why' => KText::_('COMPLIANCE_WHY_LEGAL_B2B', 'Not required for business buyers, but keeps proof of the terms each customer accepted.')),
				),
				'withdrawal' => array(
					'level' => 'required',
					'why' => sprintf(KText::_('COMPLIANCE_WHY_EU_WITHDRAWAL_SINCE', 'EU law: since %s consumers can withdraw from an online order with a button.'), $day($euWithdrawalButtonSince)),
					'law' => KText::_('COMPLIANCE_LAW_EU', 'EU law'), 'since' => $euWithdrawalButtonSince,
					'businessesOnly' => array('level' => 'not_needed', 'why' => KText::_('COMPLIANCE_WHY_WITHDRAWAL_B2B', 'Business buyers have no right of withdrawal.')),
				),
				'eu_b2b_exemption' => array(
					'level' => 'recommended',
					'why' => KText::_('COMPLIANCE_WHY_EU_B2B', 'With a VAT ID that the EU\'s VIES service confirms, an EU business pays no VAT. Without the check, VAT is charged to them.'),
					'consumersOnly' => array('level' => 'not_needed', 'why' => KText::_('COMPLIANCE_WHY_EU_B2B_B2C', 'Only for sales to businesses in other EU countries.')),
					'homeOnly' => array('level' => 'not_needed', 'why' => KText::_('COMPLIANCE_WHY_EU_B2B_HOME', 'Only for deliveries to businesses in other EU countries.')),
				),
				'oss' => array(
					'level' => 'required',
					'badge' => sprintf(KText::_('COMPLIANCE_BADGE_OSS_AMOUNT', 'Required past %s'), ConfigboxOss::getThresholdLabel()),
					'why' => sprintf(KText::_('COMPLIANCE_WHY_EU_OSS_AMOUNT', 'Needed once your sales to consumers in other EU countries pass %s a year: then their country\'s VAT applies.'), ConfigboxOss::getThresholdLabel()),
					'businessesOnly' => array('level' => 'not_needed', 'why' => KText::_('COMPLIANCE_WHY_OSS_B2B', 'Only for sales to consumers in other EU countries.')),
					'homeOnly' => array('level' => 'not_needed', 'why' => KText::_('COMPLIANCE_WHY_OSS_HOME', 'Only for deliveries to consumers in other EU countries.')),
				),
				'tax_exemptions' => $exemptionsChoice,
				'invoices' => $invoicesRecommended,
				'einvoices' => array(
					'level' => 'choice',
					'why' => KText::_('COMPLIANCE_WHY_EU_EINVOICE_PLAIN', 'Required or coming between businesses in some EU countries, such as Belgium and France; elsewhere mostly asked for by public-sector buyers.'),
					'consumersOnly' => $einvoiceB2cOnly,
				),
				'cookie_consent' => array('level' => 'required', 'why' => KText::_('COMPLIANCE_WHY_EU_COOKIES', 'Google Analytics, maps and videos from other sites need the visitor\'s yes in the EU first.'),
					'law' => KText::_('COMPLIANCE_LAW_EU', 'EU law'), 'audience' => 'all'),
				'staff_audit' => $staffAudit,
				'ai_chat_consent' => $aiConsent,
				'privacy_tools' => $privacyTools,
				'accessibility' => $accessibility,
			),
		),

		'DE' => array(
			'extends' => 'EU',
			'retention' => array('years' => $deRetention['books'], 'note' => sprintf(KText::_('COMPLIANCE_RETENTION_DE_YEARS', 'Germany: %1$s years for invoices, %2$s years for books – ask your accountant.'), $deRetention['invoices'], $deRetention['books'])),
			'rules' => array(
				'einvoices' => array(
					'level' => 'recommended',
					'why' => sprintf(KText::_('COMPLIANCE_WHY_DE_EINVOICE_DATES', 'German businesses must send e-invoices from %1$s (over %2$s turnover) or %3$s (everyone).'), $day($deEinvoice['largeFrom']), ConfigboxOss::formatEuro($deEinvoice['turnover']), $day($deEinvoice['allFrom'])),
					'consumersOnly' => $einvoiceB2cOnly,
				),
			),
		),

		'AT' => array(
			'extends' => 'EU',
			'retention' => array('years' => $atRetention, 'note' => sprintf(KText::_('COMPLIANCE_RETENTION_AT_YEARS', 'Austria: %s years for books and invoices – ask your accountant.'), $atRetention)),
			'rules' => array(
				'einvoices' => array(
					'level' => 'choice',
					'why' => KText::_('COMPLIANCE_WHY_AT_EINVOICE', 'Your choice: Austrian federal authorities need them (Peppol).'),
				),
			),
		),

		'BE' => array(
			'extends' => 'EU',
			'rules' => array(
				'einvoices' => array(
					'level' => 'required',
					'why' => sprintf(KText::_('COMPLIANCE_WHY_BE_EINVOICE_SINCE', 'Belgium: invoices between businesses must be e-invoices through Peppol since %s.'), $day($beEinvoiceSince)),
					'law' => KText::_('COMPLIANCE_LAW_BE', 'Belgian law'), 'since' => $beEinvoiceSince, 'audience' => 'businesses',
					'consumersOnly' => $einvoiceB2cOnly,
				),
			),
		),

		'FR' => array(
			'extends' => 'EU',
			'rules' => array(
				'einvoices' => array(
					'level' => 'recommended',
					'why' => sprintf(KText::_('COMPLIANCE_WHY_FR_EINVOICE_DATES', 'France: businesses receive e-invoices from %1$s and send them from %1$s or %2$s, depending on their size.'), $day($frEinvoice['receiveFrom']), $day($frEinvoice['smallSendFrom'])),
					'consumersOnly' => $einvoiceB2cOnly,
				),
			),
		),

		'CH' => array(
			'retention' => array('years' => $chRetention, 'note' => sprintf(KText::_('COMPLIANCE_RETENTION_CH_YEARS', 'Switzerland: %s years for books and invoices – ask your accountant.'), $chRetention)),
			'delivery' => array(
				'home' => KText::_('COMPLIANCE_DELIVERY_HOME_COUNTRY', 'Within your country (%s)'),
				'region' => '',
				'world' => KText::_('COMPLIANCE_DELIVERY_ABROAD', 'To other countries'),
			),
			'rules' => array(
				'legal_checkout' => $proofOnly,
				'withdrawal' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_CH_WITHDRAWAL', 'Swiss law gives no general right of withdrawal for online orders.'), 'preset' => 0),
				'eu_b2b_exemption' => $euOnly,
				'oss' => $euOnly,
				'tax_exemptions' => $exemptionsChoice,
				'invoices' => $invoicesRecommended,
				'einvoices' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_CH_EINVOICE', 'No general duty to send e-invoices in Switzerland.')),
				// Swiss law (FADP; Telecommunications Act art. 45c) asks to inform visitors about cookies and let them refuse - no
				// prior yes. EU visitors' prior consent comes from EU law, hence on by default.
				'cookie_consent' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_CH_COOKIES_INFORM', 'Swiss law asks that visitors are told about cookies and can refuse them. Visitors from the EU must say yes first: keep it on if you have visitors from the EU.'), 'preset' => 1,
					'law' => KText::_('COMPLIANCE_LAW_CH_DATA', 'Swiss data protection law'), 'since' => '2023-09-01', 'audience' => 'all'),
				'staff_audit' => $staffAudit,
				'ai_chat_consent' => $aiConsent,
				'privacy_tools' => $privacyTools,
				'accessibility' => $accessibility,
			),
		),

		'GB' => array(
			'retention' => array('years' => $gbRetention, 'note' => sprintf(KText::_('COMPLIANCE_RETENTION_GB_YEARS', 'United Kingdom: %s years for VAT records – ask your accountant.'), $gbRetention)),
			'withdrawal' => $gbWithdrawal,
			'delivery' => array(
				'home' => KText::_('COMPLIANCE_DELIVERY_HOME_COUNTRY', 'Within your country (%s)'),
				'region' => '',
				'world' => KText::_('COMPLIANCE_DELIVERY_ABROAD', 'To other countries'),
			),
			'rules' => array(
				'legal_checkout' => array(
					'level' => 'required',
					'why' => KText::_('COMPLIANCE_WHY_GB_LEGAL', 'UK consumer law: customers must get your terms, their cancellation rights and the total before they order.'),
					'law' => KText::_('COMPLIANCE_LAW_GB_CONSUMER', 'UK consumer law'), 'since' => '2014-06-13',
					'businessesOnly' => array('level' => 'recommended', 'why' => KText::_('COMPLIANCE_WHY_LEGAL_B2B', 'Not required for business buyers, but keeps proof of the terms each customer accepted.')),
				),
				'withdrawal' => array('level' => 'choice', 'why' => sprintf(KText::_('COMPLIANCE_WHY_GB_WITHDRAWAL_DAYS', 'UK consumers can cancel within %s days, but no withdrawal button is required.'), $gbWithdrawal['periodDays']), 'preset' => 0),
				'eu_b2b_exemption' => $euOnly,
				'oss' => $euOnly,
				'tax_exemptions' => $exemptionsChoice,
				'invoices' => $invoicesRecommended,
				'einvoices' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_GB_EINVOICE', 'No duty to send e-invoices in the UK.')),
				'cookie_consent' => array('level' => 'required', 'why' => KText::_('COMPLIANCE_WHY_GB_COOKIES', 'UK law needs the visitor\'s yes before analytics, maps or videos from other sites load.'),
					'law' => KText::_('COMPLIANCE_LAW_GB', 'UK law'), 'audience' => 'all'),
				'staff_audit' => $staffAudit,
				'ai_chat_consent' => $aiConsent,
				'privacy_tools' => $privacyTools,
				'accessibility' => $accessibility,
			),
		),

		'CA' => array(
			'retention' => array('years' => $caRetention, 'note' => sprintf(KText::_('COMPLIANCE_RETENTION_CA_YEARS', 'Canada: %s years from the end of the year they belong to – ask your accountant.'), $caRetention)),
			'delivery' => array(
				'home' => KText::_('COMPLIANCE_DELIVERY_PROVINCE', 'Within your province'),
				'region' => KText::_('COMPLIANCE_DELIVERY_PROVINCES', 'Other provinces'),
				'world' => KText::_('COMPLIANCE_DELIVERY_OUTSIDE_COUNTRY', 'Outside your country (%s)'),
			),
			'rules' => array(
				'legal_checkout' => array('level' => 'recommended', 'why' => KText::_('COMPLIANCE_WHY_CA_LEGAL', 'Keeps proof of the terms each customer accepted; Québec and Ontario ask for clear disclosure before an online sale.')),
				'withdrawal' => array('level' => 'not_for_country', 'why' => KText::_('COMPLIANCE_WHY_CA_WITHDRAWAL', 'No general right of withdrawal for online orders in Canada.')),
				'eu_b2b_exemption' => $euOnly,
				'oss' => $euOnly,
				'tax_exemptions' => array('level' => 'recommended', 'why' => KText::_('COMPLIANCE_WHY_CA_PST_EXEMPTIONS', 'PST exemptions for resellers and businesses that buy without PST, with their PST number or a certificate.')),
				'second_tax' => array('level' => 'builtin', 'why' => KText::_('COMPLIANCE_WHY_CA_SECOND_TAX', 'GST with PST or QST, shown as two lines – set per province with the tax rates.')),
				'invoices' => $invoicesRecommended,
				'einvoices' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_CA_EINVOICE', 'No duty to send e-invoices in Canada.'), 'preset' => 0),
				'cookie_consent' => array('level' => 'recommended', 'why' => KText::_('COMPLIANCE_WHY_CA_COOKIES', 'Recommended for customers in Québec (Law 25).')),
				'staff_audit' => $staffAudit,
				'ai_chat_consent' => $aiConsent,
				'privacy_tools' => $privacyTools,
				'accessibility' => $accessibility,
			),
		),

		'US' => array(
			'retention' => array('years' => $usRetention['to'], 'note' => sprintf(KText::_('COMPLIANCE_RETENTION_US_YEARS', 'United States: usually %1$s to %2$s years, depending on the state and the tax – ask your accountant.'), $usRetention['from'], $usRetention['to'])),
			'delivery' => array(
				'home' => KText::_('COMPLIANCE_DELIVERY_STATE', 'Within your state'),
				'region' => KText::_('COMPLIANCE_DELIVERY_STATES', 'Other states'),
				'world' => KText::_('COMPLIANCE_DELIVERY_OUTSIDE_COUNTRY', 'Outside your country (%s)'),
			),
			'rules' => array(
				'legal_checkout' => $proofOnly,
				'withdrawal' => array('level' => 'not_for_country', 'why' => KText::_('COMPLIANCE_WHY_US_WITHDRAWAL', 'No general right of withdrawal for online orders in the US.')),
				'eu_b2b_exemption' => $euOnly,
				'oss' => $euOnly,
				'tax_exemptions' => array('level' => 'recommended', 'why' => KText::_('COMPLIANCE_WHY_US_EXEMPTIONS', 'Resellers and non-profits buy tax-free with an exemption certificate; it ends on its expiry date.')),
				'invoices' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_US_INVOICES', 'Not required in the US; useful for business customers.'), 'preset' => 1),
				'einvoices' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_US_EINVOICE', 'No duty to send e-invoices in the US.'), 'preset' => 0),
				'cookie_consent' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_US_COOKIES', 'Not required in the US. Turn it on if you sell to Europe as well.'), 'preset' => 0),
				'staff_audit' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_US_STAFF_AUDIT', 'Good practice for proving you protect customer data; no general duty.')),
				'ai_chat_consent' => $aiConsent,
				'privacy_tools' => array('level' => 'builtin', 'why' => KText::_('COMPLIANCE_WHY_US_PRIVACY_TOOLS', 'Several US states give customers the right to see and delete their data.')),
				'accessibility' => $accessibility,
			),
		),

		// No rules on file: everything is the store's choice
		'default' => array(
			'noRules' => true,
			// No figures on file: the preset is the usual upper end, the line names no number
			'retention' => array('years' => 10, 'note' => KText::_('COMPLIANCE_RETENTION_DEFAULT_PLAIN', 'How long invoices and books are kept depends on your country\'s tax law – ask your accountant.')),
			'delivery' => array(
				'home' => KText::_('COMPLIANCE_DELIVERY_HOME_COUNTRY', 'Within your country (%s)'),
				'region' => '',
				'world' => KText::_('COMPLIANCE_DELIVERY_ABROAD', 'To other countries'),
			),
			'rules' => array(
				'legal_checkout' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_DEFAULT_LEGAL', 'Keeps proof of the terms each customer accepted.')),
				'withdrawal' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_DEFAULT_WITHDRAWAL', 'Consumers withdraw from an order online during the withdrawal period.'), 'preset' => 0),
				'eu_b2b_exemption' => $euOnly,
				'oss' => $euOnly,
				'tax_exemptions' => $exemptionsChoice,
				'invoices' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_DEFAULT_INVOICES', 'Make the invoice in CBX when an order is paid.')),
				'einvoices' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_DEFAULT_EINVOICE', 'An e-invoice file next to each invoice.'), 'preset' => 0),
				'cookie_consent' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_DEFAULT_COOKIES', 'Analytics, maps and videos load after the visitor\'s yes.')),
				'staff_audit' => array('level' => 'choice', 'why' => KText::_('COMPLIANCE_WHY_DEFAULT_STAFF_AUDIT', 'Shows who in your team looked at or downloaded a customer\'s data.')),
				'ai_chat_consent' => $aiConsent,
				'privacy_tools' => $privacyTools,
				'accessibility' => $accessibility,
			),
		),
	),
);
