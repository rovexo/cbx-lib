<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\BomGroupsModel::getPropertyDefinitions()
 * Table:      #__cbx_bom_groups
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\BomGroupsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_bom_groups record, as returned by
 * Rovexo\CbxCore\Catalog\Models\BomGroupsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/materials-group.json.
 *
 * @property string  $expect                   Expectation — What the group promises about its rows for any configuration: empty (nothing), `exactly_one` or `at_least_one`. A configuration that breaks the promise is reported, never silently accepted. [varchar(20) NOT NULL; logical: enum]
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int     $ordering                 Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property ?int    $product_id               Product — The product whose materials list this group belongs to. A group cannot move between products. [int unsigned NULL; form-required; references product]
 * @property ?string $product_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $product_title            derived; selected by the `product_id` property, uncast, NULL when its join finds nothing
 * @property string  $published                Active — An inactive group and its rows are ignored by the resolver. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $rules                    Condition — Condition over the configuration deciding whether this group's rows are considered. Empty means always. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available. [text NULL; logical: json]
 * @property string  $title                    Title — What this set of parts is, e.g. "Drawer set, four drawers". Carried onto frozen order lines as the group title. [varchar(255) NOT NULL; form-required]
 */
class ConfigboxRecordMaterialsGroup extends stdClass {}
