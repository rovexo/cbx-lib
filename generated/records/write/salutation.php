<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Customer\Models\SalutationsModel::getPropertyDefinitions()
 * Table:      #__cbx_salutations
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Customer\Models\SalutationsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_salutations record - the storage-data object
 * Rovexo\CbxCore\Customer\Models\SalutationsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordSalutation.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string      $gender      Gender — Gender this salutation implies, used to select the right form of address in generated documents.
 * @property int|string  $id          Identifies the record on an update; empty or absent on a create.
 * @property string|null $title_de_DE de-DE text of `title`; NULL when the request did not carry it
 * @property string|null $title_en_GB en-GB text of `title`; NULL when the request did not carry it
 */
class ConfigboxWriteSalutation extends stdClass {}
