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
 * WRITE shape of one #__cbx_bom_groups record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\BomGroupsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordMaterialsGroup.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $expect     Expectation — What the group promises about its rows for any configuration: empty (nothing), `exactly_one` or `at_least_one`. A configuration that breaks the promise is reported, never silently accepted.
 * @property int|string      $id         Identifies the record on an update; empty or absent on a create.
 * @property int|string      $ordering   Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string|null $product_id Product — The product whose materials list this group belongs to. A group cannot move between products.
 * @property bool|string     $published  Active — An inactive group and its rows are ignored by the resolver.
 * @property string|array    $rules      Condition — Condition over the configuration deciding whether this group's rows are considered. Empty means always. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available. Authoring form (nested array) or the stored token stream.
 * @property string          $title      Title — What this set of parts is, e.g. "Drawer set, four drawers". Carried onto frozen order lines as the group title.
 */
class ConfigboxWriteMaterialsGroup extends stdClass {}
