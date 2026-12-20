<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     ConfigboxModelShopData::getPropertyDefinitions()
 * Table:      #__configbox_shopdata
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * ConfigboxModelShopData, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__configbox_shopdata record, as returned by
 * ConfigboxModelShopData::getRecord() and ::getRecords().
 *
 * getRecord() and getRecords() HYDRATE into this class (KenedoModel::hydrateRecord()); it
 * extends stdClass so dynamic properties stay allowed and consumers keep their loose ways.
 * It holds shape only - no methods, no logic, ever (see the type-generation docs).
 * Numeric columns arrive as real ints and floats - KenedoModel::castRecordValues() converts
 * them on read. Everything else is a string; the column type each field maps to is noted.
 *
 * THIS IS THE IN-PROCESS SHAPE, NOT THE API RESPONSE. The API projects a record before
 * answering (ConfigboxApiRecord::project): translatables become a language map and lose the
 * flat <field>_<languageTag> keys below, and writeOnly fields are dropped. What a client
 * receives is generated/schemas/read/store.json.
 *
 * @property ?int    $country_id            Country — Select the country from where sales in this store are made. This is used for VAT calculations. [int unsigned NULL; form-required; references country]
 * @property int     $id                    Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $refundpolicy          Refund policy — The refund policy, per language - its own page in the shop, which the checkout links to. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $refundpolicy_de_DE    derived; de-DE text of `refundpolicy`
 * @property string  $refundpolicy_en_US    derived; en-US text of `refundpolicy`
 * @property string  $shopaddress1          Address 1 — Street and number of the store's address, printed on quotes, invoices and e-mails. [varchar(255) NOT NULL]
 * @property string  $shopaddress2          Address 2 — Additional line of the store's address. [varchar(255) NOT NULL]
 * @property string  $shopbankaccount       Bank account number — The national bank account number, printed on invoices where IBAN is not used. [varchar(255) NOT NULL]
 * @property string  $shopbankaccountholder Bank Account Holder — The holder of the store's bank account, printed on invoices. [varchar(255) NOT NULL]
 * @property string  $shopbankcode          Bank code — The national bank code (sort code, routing number), printed on invoices where BIC is not used. [varchar(255) NOT NULL]
 * @property string  $shopbankname          Bank name — The name of the store's bank, printed on invoices for bank transfer. [varchar(255) NOT NULL]
 * @property string  $shopbic               BIC — The BIC (SWIFT code) of the store's bank, printed on invoices. [varchar(255) NOT NULL]
 * @property string  $shopcity              City — City of the store's address. [varchar(255) NOT NULL]
 * @property string  $shopcomreg            Commercial Register ID — The commercial register number, printed in the legal notice of documents. [varchar(255) NOT NULL]
 * @property string  $shopdesc              Shop Description — A short description of the store, per language. ConfigBox shows it nowhere itself; templates and integrations can read it. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $shopdesc_de_DE        derived; de-DE text of `shopdesc`
 * @property string  $shopdesc_en_US        derived; en-US text of `shopdesc`
 * @property string  $shopemailsales        Email Sales — The sales e-mail address: shown to customers and used as the sender of the store's e-mails. [varchar(255) NOT NULL]
 * @property string  $shopemailsupport      Email Support — The support e-mail address shown to customers. [varchar(255) NOT NULL]
 * @property string  $shopfax               Fax — The fax number, printed on documents when set. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL]
 * @property string  $shopiban              IBAN — The IBAN of the store's bank account, printed on invoices. [varchar(255) NOT NULL]
 * @property ?string $shoplegalvenue        Legal Venue — The place of jurisdiction, printed in the legal notice of documents. [varchar(255) NULL]
 * @property string  $shoplogo              Logo — The store's logo image, used on documents and e-mails. The file name; `shoplogo_href` is its URL. [varchar(255) NOT NULL]
 * @property string  $shoplogo_href         derived; URL of `shoplogo`, '' when unset
 * @property string  $shoplogo_path         derived; filesystem path of `shoplogo`, '' when unset
 * @property string  $shopname              Shop Name — The shop name appears in various places like invoices, email and PDF footers, sender name of emails etc. [varchar(255) NOT NULL; form-required]
 * @property ?string $shopowner             Company Owner — The name of the person who owns or represents the company, as printed in the legal notice of documents. [varchar(255) NULL]
 * @property string  $shopphonesales        Phone Sales — The sales phone number shown to customers. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL]
 * @property string  $shopphonesupport      Phone Support — The support phone number shown to customers. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL]
 * @property string  $shopuid               VAT IN — The store's VAT identification number, printed on invoices. [varchar(255) NOT NULL]
 * @property ?string $shopwebsite           Shop Website — The URL will be displayed in email and PDF footers. The scheme (http or https) is optional. [varchar(255) NULL]
 * @property string  $shopzipcode           ZIP Code — Postal code of the store's address. [varchar(255) NOT NULL]
 * @property ?int    $state_id              State — Select the state from where sales in this store are made. This is used for VAT calculations. [int unsigned NULL; references state]
 * @property string  $tac                   Terms and Conditions — The terms and conditions, per language - their own page in the shop, which the checkout links to for the customer to accept. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $tac_de_DE             derived; de-DE text of `tac`
 * @property string  $tac_en_US             derived; en-US text of `tac`
 * @property string  $shopcountry           augmented by getRecord(); Legacy: the display name of the country `country_id` points at, kept for old templates and invoice placeholders. Write `country_id`, never this.
 */
class ConfigboxRecordStore extends stdClass {}
