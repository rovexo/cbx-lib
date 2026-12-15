<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     ConfigboxModelShippingMethods::getPropertyDefinitions()
 * Table:      #__configbox_shipping_methods
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * ConfigboxModelShippingMethods, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__configbox_shipping_methods record, as returned by
 * ConfigboxModelShippingMethods::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/shipping-method.json.
 *
 * @property ?int    $deliverytime              Delivery time — Lead time shown to customers, as free text. Display only. [int unsigned NULL]
 * @property string  $external_id               External id — Identifier used by a fulfilment system for this option. [varchar(100) NOT NULL]
 * @property int     $id                        ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property float   $maxweight                 Maximum weight — Heaviest configuration this option is offered for. [decimal(20,4) unsigned NOT NULL; form-required]
 * @property float   $minweight                 Minimum weight — Lightest configuration this option is offered for. [decimal(20,4) unsigned NOT NULL; form-required]
 * @property int     $ordering                  Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property float   $price                     Price — Charge for this option, before tax. [decimal(20,4) NOT NULL]
 * @property string  $published                 Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean]
 * @property int     $shipper_id                Carrier — The carrier providing this option. [int unsigned NOT NULL; form-required; references shipper]
 * @property ?string $shipper_id_display_value  derived; display value of the referenced record, NULL when unset
 * @property ?string $shipper_title             derived; selected by the `shipper_id` property, uncast, NULL when its join finds nothing
 * @property ?int    $taxclass_id               Tax class — Tax class applied to the delivery charge. [int unsigned NULL; references tax-class]
 * @property ?string $taxclass_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $title                     Name — The delivery option as customers read it at checkout. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_de_DE               derived; de-DE text of `title`
 * @property string  $title_en_US               derived; en-US text of `title`
 * @property int     $zone_id                   Zone — Geographic zone this option is offered in. Others do not see it. [int unsigned NOT NULL; form-required; references zone]
 * @property ?string $zone_id_display_value     derived; display value of the referenced record, NULL when unset
 * @property ?string $zone_label                derived; selected by the `zone_id` property, uncast, NULL when its join finds nothing
 */
class ConfigboxRecordShippingMethod extends stdClass {}
