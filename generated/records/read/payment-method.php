<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Payment\Models\PaymentMethodsModel::getPropertyDefinitions()
 * Table:      #__cbx_payment_methods
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Payment\Models\PaymentMethodsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_payment_methods record, as returned by
 * Rovexo\CbxCore\Payment\Models\PaymentMethodsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/payment-method.json.
 *
 * @property ?string $connector_name            Legacy connector — Choose from one of the installed payment classes. After saving you will see additional specific settings at the bottom of the form. [varchar(100) NULL; applies when provider in []]
 * @property int[]   $country_ids               Available for these countries — Select the countries in which this payment method shall be available for. The system compares this with the billing address country of the customer. The customer group filter applies in addition to this filter. [derived array of assigned ids, from the xref table; references country]
 * @property int[]   $customer_group_ids        Available for these customer groups — Select for which customer groups this payment method shall be available for. Mind that the country list below filters on top of this. [derived array of assigned ids, from the xref table; references customer-group]
 * @property ?string $desc                      Description — Explanatory text shown with the option at checkout. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $desc_de_DE                derived; de-DE text of `desc`
 * @property string  $desc_en_GB                derived; en-GB text of `desc`
 * @property int     $id                        ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int     $ordering                  Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property ?string $params                    Payment service provider settings — The settings of a payment method that runs on a legacy payment connector (merchant ids, keys and the like). Methods on a payment provider keep theirs on the provider. [text NULL; applies when provider in []; sensitive - on this server-side record, but stripped from every API read]
 * @property float   $percentage                Percentage surcharge — Fee as a percentage of the order total, added to the flat fee. [decimal(20,4) NOT NULL]
 * @property float   $price                     Fixed surcharge — Flat fee added when this option is chosen, before tax. [decimal(20,4) NOT NULL]
 * @property float   $price_max                 Maximum order total — Largest order total this option is offered for. [decimal(20,4) NOT NULL]
 * @property float   $price_min                 Minimum order total — Smallest order total this option is offered for. [decimal(20,4) NOT NULL]
 * @property string  $provider                  Payment provider — Registry key of the new-style payment provider this method is bound to (the discovered providers, e.g. stripe or demopay), or empty for legacy connector methods. A method must not carry both a provider and a connector_name. [varchar(50) NOT NULL; logical: enum]
 * @property string  $published                 Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean]
 * @property ?int    $taxclass_id               Tax class — Tax class applied to the payment surcharge, if any. [int unsigned NULL; references tax-class]
 * @property ?string $taxclass_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $title                     Name — The payment option as customers read it at checkout. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_de_DE               derived; de-DE text of `title`
 * @property string  $title_en_GB               derived; en-GB text of `title`
 */
class ConfigboxRecordPaymentMethod extends stdClass {}
