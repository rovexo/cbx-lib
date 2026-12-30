<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Pricing\Models\TaxClassesModel::getPropertyDefinitions()
 * Table:      #__cbx_tax_classes
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Pricing\Models\TaxClassesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_tax_classes record - the storage-data object
 * Rovexo\CbxCore\Pricing\Models\TaxClassesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordTaxClass.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property float|string $default_tax_rate Default rate — The class's rate in percent, for addresses whose country, state, county and city have no rate of their own for it. The most specific place with a rate wins; rates are never added.
 * @property string       $eu_rate_category EU VAT rate category — Which rate of an EU member state the class charges where no rate of its own is set for the country: `standard`, `reduced`, `reduced_low`, `super_reduced`, `zero`, `parking`; empty: the table is not used.
 * @property int|string   $id               Identifies the record on an update; empty or absent on a create.
 * @property string       $id_external      External id — Identifier used by an external tax or accounting system for this class.
 * @property bool|string  $tax2_compound    Second tax: compounded — Whether the second tax is charged on the net plus the first tax instead of on the net.
 * @property bool|string  $tax2_enabled     Second tax: on — Whether the class has a second tax (a name or a rate of the second tax is set). Writing false clears tax2_name, tax2_rate and tax2_compound.
 * @property string       $tax2_name        Second tax: name — Name of a second tax the default rate carries (PST, QST, RST ...), shown on a line of its own.
 * @property float|string $tax2_rate        Second tax: rate — Rate of the second tax in percent; null for none. The rate charged is the default rate plus this (compounded: plus this on the net and the first tax).
 * @property string       $tax_name         Name of the tax — How documents call the tax of the default rate (GST, HST, VAT ...). Empty: the store's usual name.
 * @property string       $title            Name — Identifies the tax class where products and methods select one.
 */
class ConfigboxWriteTaxClass extends stdClass {}
