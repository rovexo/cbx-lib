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
 * Shape of one #__cbx_product_media record, as returned by
 * Rovexo\CbxCore\Catalog\Models\ProductMediaModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/product-media.json.
 *
 * @property ?string $alt                      Alternative text — What the item shows, for screen readers, search engines and agents. Falls back to the title, then the product title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $alt_de_DE                derived; de-DE text of `alt`
 * @property string  $alt_en_GB                derived; en-GB text of `alt`
 * @property string  $embed_url                Embed address — An https address shown in a sandboxed frame (for example https://player.vimeo.com/video/76979871). Loaded only when the visitor presses play. [varchar(255) NOT NULL; applies when media_type in [embed]]
 * @property string  $file                     File — File name of the uploaded picture or video in the public data store (product_media/). Upload it through the admin form; `file_href` is its URL. [varchar(255) NOT NULL; applies when media_type in [image, video]]
 * @property string  $file_href                derived; URL of `file`, '' when unset
 * @property string  $file_path                derived; filesystem path of `file`, '' when unset
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $media_type               Kind — `image` (an uploaded picture), `video` (an uploaded video file), `youtube` (a YouTube video by id) or `embed` (an https page shown in a frame, e.g. a Vimeo player). Decides which of file, youtube_id and embed_url apply. [varchar(50) NOT NULL; form-required; logical: enum]
 * @property int     $ordering                 Position — Position in the slideshow, ascending. The product image is always shown first. [int NOT NULL]
 * @property string  $poster                   Still picture — File name of the still shown before a video or embed plays (product_media_posters/). For YouTube items it is fetched from YouTube on save when none was uploaded. [varchar(255) NOT NULL; applies when media_type in [embed, video, youtube]]
 * @property string  $poster_href              derived; URL of `poster`, '' when unset
 * @property string  $poster_path              derived; filesystem path of `poster`, '' when unset
 * @property ?int    $product_id               Product — The product whose slideshow this item belongs to. [int unsigned NULL; form-required; references product]
 * @property ?string $product_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $published                Published — Whether the item is shown in the storefront slideshow and handed to agents. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $title                    Title — Caption shown below the slide. Optional. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_de_DE              derived; de-DE text of `title`
 * @property string  $title_en_GB              derived; en-GB text of `title`
 * @property string  $youtube_id               YouTube video id — The 11-character YouTube video id. Any YouTube address sent here (watch, share, shorts, embed) is reduced to the id on save. [varchar(255) NOT NULL; applies when media_type in [youtube]]
 */
class ConfigboxRecordProductMedia extends stdClass {}
