<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     ConfigboxModelTaxClasses::getPropertyDefinitions()
 * Table:      #__configbox_tax_classes
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * ConfigboxModelTaxClasses, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__configbox_tax_classes record - the storage-data object
 * ConfigboxModelTaxClasses::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordTaxClass.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property float|string $default_tax_rate Default rate — Rate applied where no zone-specific rate matches, as a percentage.
 * @property int|string   $id               Identifies the record on an update; empty or absent on a create.
 * @property string       $id_external      External id — Identifier used by an external tax or accounting system for this class.
 * @property string       $title            Name — Identifies the tax class where products and methods select one.
 */
class ConfigboxWriteTaxClass extends stdClass {}
