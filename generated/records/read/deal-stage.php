<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Sales\Models\DealStagesModel::getPropertyDefinitions()
 * Table:      #__cbx_deal_stage
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Sales\Models\DealStagesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_deal_stage record, as returned by
 * Rovexo\CbxCore\Sales\Models\DealStagesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/deal-stage.json.
 *
 * @property int    $id          ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int    $ordering    Position — Where the stage stands in the pipeline - stages are shown from the lowest number to the highest. [int NOT NULL]
 * @property int    $probability Default win probability — Percent, 0 to 100 - what a deal's probability becomes when it moves to this stage. [tinyint unsigned NOT NULL; form-required]
 * @property string $published   Active — Whether sales partners can move deals to this stage. Deals already in a stage that is switched off stay there. [varchar(1) NOT NULL; logical: boolean]
 * @property string $stage_key   Key — The stage's stable identifier (lowercase letters, digits, underscores) - what an integration maps to its own pipeline, e.g. to a Salesforce StageName. Keep it once deals use the stage. [varchar(64) NOT NULL; form-required]
 * @property string $title       Stage name — The stage as sales partners read it, per language. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string $title_de_DE derived; de-DE text of `title`
 * @property string $title_en_GB derived; en-GB text of `title`
 */
class ConfigboxRecordDealStage extends stdClass {}
