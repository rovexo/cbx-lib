<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\ProductMediaModel::getPropertyDefinitions()
 * Table:      #__cbx_product_media
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\ProductMediaModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_product_media record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\ProductMediaModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordProductMedia.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string|null     $alt_de_DE   de-DE text of `alt`; NULL when the request did not carry it
 * @property string|null     $alt_en_GB   en-GB text of `alt`; NULL when the request did not carry it
 * @property string          $embed_url   Embed address — An https address shown in a sandboxed frame (for example https://player.vimeo.com/video/76979871). Loaded only when the visitor presses play.
 * @property string          $file        File — File name of the uploaded picture or video in the public data store (product_media/). Upload it through the admin form; `file_href` is its URL. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property int|string      $id          Identifies the record on an update; empty or absent on a create.
 * @property string          $media_type  Kind — `image` (an uploaded picture), `video` (an uploaded video file), `youtube` (a YouTube video by id) or `embed` (an https page shown in a frame, e.g. a Vimeo player). Decides which of file, youtube_id and embed_url apply.
 * @property int|string      $ordering    Position — Position in the slideshow, ascending. The product image is always shown first.
 * @property string          $poster      Still picture — File name of the still shown before a video or embed plays (product_media_posters/). For YouTube items it is fetched from YouTube on save when none was uploaded. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property int|string|null $product_id  Product — The product whose slideshow this item belongs to.
 * @property bool|string     $published   Published — Whether the item is shown in the storefront slideshow and handed to agents.
 * @property string|null     $title_de_DE de-DE text of `title`; NULL when the request did not carry it
 * @property string|null     $title_en_GB en-GB text of `title`; NULL when the request did not carry it
 * @property string          $youtube_id  YouTube video id — The 11-character YouTube video id. Any YouTube address sent here (watch, share, shorts, embed) is reduced to the id on save.
 */
class ConfigboxWriteProductMedia extends stdClass {}
