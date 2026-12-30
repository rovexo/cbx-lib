<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\ReviewsModel::getPropertyDefinitions()
 * Table:      #__cbx_reviews
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\ReviewsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_reviews record - the storage-data object
 * Rovexo\CbxCore\Store\Models\ReviewsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordReview.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $comment      Comment — The review text.
 * @property string          $date_created Submitted — When the review was left.
 * @property int|string      $id           Identifies the record on an update; empty or absent on a create.
 * @property string          $language_tag Language — The language of the review. The language is automatically determined by the site language at the time of writing.
 * @property string          $name         Reviewer — Name shown with the review.
 * @property int|string|null $product_id   Product — The product being reviewed.
 * @property bool|string     $published    Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property float|string    $rating       Rating — Score given, on the store's review scale.
 */
class ConfigboxWriteReview extends stdClass {}
