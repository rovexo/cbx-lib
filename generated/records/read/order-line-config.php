<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Sales\Models\OrderLineConfigModel::getPropertyDefinitions()
 * Table:      #__cbx_order_line_config
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Sales\Models\OrderLineConfigModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_order_line_config record, as returned by
 * Rovexo\CbxCore\Sales\Models\OrderLineConfigModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/order-line-config.json.
 *
 * @property ?int    $answer_id             Answer — The answer chosen, for answer-based questions. Empty for free input. [int unsigned NULL]
 * @property ?string $created_at            Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL]
 * @property int     $id                    ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?int    $line_id               Line — The document line this selection belongs to. [int unsigned NULL; form-required; references order-line]
 * @property ?string $line_id_display_value derived; display value of the referenced record, NULL when unset
 * @property int     $ordering              Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL]
 * @property ?string $output_value          Displayed value — The selection as it read to the customer at the time, frozen for reprinting the document. [text NULL]
 * @property float   $price_net             Price contribution — What this selection added to the line, before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 * @property ?int    $question_id           Question — The question that was answered. A frozen reference: renaming or deleting the question does not alter this record. [int unsigned NULL]
 * @property string  $show_in_overviews     Shown in summaries — Whether this selection appeared in customer-facing summaries, frozen from the question's setting at the time. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $updated_at            Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL]
 * @property ?string $value                 Stored value — The raw selection as the engine recorded it - an answer id, or the literal input. [text NULL]
 * @property float   $weight                Weight contribution — What this selection added to the line's weight. [decimal(20,3) NOT NULL]
 */
class ConfigboxRecordOrderLineConfig extends stdClass {}
