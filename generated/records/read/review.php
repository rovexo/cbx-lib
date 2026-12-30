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
 * Shape of one #__cbx_reviews record, as returned by
 * Rovexo\CbxCore\Store\Models\ReviewsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/review.json.
 *
 * @property string  $comment                  Comment — The review text. [text NOT NULL; form-required]
 * @property ?string $date_created             Submitted — When the review was left. [datetime NULL]
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $language_tag             Language — The language of the review. The language is automatically determined by the site language at the time of writing. [varchar(5) NULL; form-required]
 * @property string  $name                     Reviewer — Name shown with the review. [varchar(255) NOT NULL; form-required]
 * @property ?int    $product_id               Product — The product being reviewed. [int unsigned NULL; references product]
 * @property ?string $product_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $published                Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean]
 * @property float   $rating                   Rating — Score given, on the store's review scale. [decimal(2,1) NOT NULL]
 */
class ConfigboxRecordReview extends stdClass {}
