<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Pricing\Models\TaxExemptionsModel::getPropertyDefinitions()
 * Table:      #__cbx_tax_exemption
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Pricing\Models\TaxExemptionsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_tax_exemption record, as returned by
 * Rovexo\CbxCore\Pricing\Models\TaxExemptionsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/tax-exemption.json.
 *
 * @property string  $certificate_number        Certificate number — The number of the exemption certificate; documents print it. [varchar(255) NOT NULL; form-required]
 * @property ?string $created_at                Created — When the exemption was entered (UTC). [datetime NULL]
 * @property ?int    $customer_id               Customer — The customer (customer id) the exemption belongs to; null for an exemption of a customer group. [int unsigned NULL; references customer]
 * @property ?string $customer_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $customer_company          derived; selected by the `customer_id` property, uncast, NULL when its join finds nothing
 * @property ?string $customer_email            derived; selected by the `customer_id` property, uncast, NULL when its join finds nothing
 * @property string  $exemption_type            Kind — Why the customer is exempt: `resale`, `government`, `nonprofit`, `diplomatic`, `manufacturing`, `agricultural`, `other` - or a kind a store adds (event onConfigboxGetTaxExemptionTypes). [varchar(50) NOT NULL; form-required; logical: enum]
 * @property ?string $expires_on                Expires on — The last day (Y-m-d) it counts; null for no end. [date NULL]
 * @property ?int    $group_id                  Customer group — The customer group whose customers are exempt; null for an exemption of one customer. [int unsigned NULL; references customer-group]
 * @property ?string $group_id_display_value    derived; display value of the referenced record, NULL when unset
 * @property int     $id                        ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $issuing_region            Issued by — The state or province (or authority) that issued the certificate. [varchar(255) NOT NULL]
 * @property ?string $note                      Internal note — For the store only; never printed. [varchar(255) NOT NULL]
 * @property string  $published                 Active — Whether the exemption counts at all. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $reason                    Reason — The legal reason, free text. [varchar(255) NOT NULL]
 * @property ?string $scope_countries           Countries — ISO country codes, comma-separated, of the deliveries it covers; empty for all. [varchar(255) NOT NULL]
 * @property ?string $scope_states              States or provinces — ISO 3166-2 subdivision codes, comma-separated (US-TX, CA-BC); empty for every state of the countries. [varchar(255) NOT NULL]
 * @property string  $scope_taxes               Exempt from — `all` - no tax at all; `secondary` - only the second tax of a rate (PST, QST ...), the first is charged. [varchar(50) NOT NULL; form-required; logical: enum]
 * @property ?string $updated_at                Changed — When it was last changed (UTC). [datetime NULL]
 * @property ?string $valid_from                Valid from — The first day (Y-m-d) it counts; null for no start. [date NULL]
 */
class ConfigboxRecordTaxExemption extends stdClass {}
