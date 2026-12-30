<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Product media gallery: the table behind a product's slideshow of images, videos, YouTube videos
 * and simple embeds.
 *
 * One row per item, in the product's own order. The kind of item is `media_type`
 * (image | video | youtube | embed); which of the other columns matter depends on it:
 *
 *   - `file`        the uploaded image or video file (public data store, product_media/)
 *   - `poster`      an optional still image shown before a video or embed plays
 *   - `youtube_id`  the 11-character YouTube video id (any YouTube URL is reduced to it on save)
 *   - `embed_url`   an https address shown in an iframe (Vimeo and similar)
 *
 * Title and alt text are translatable and live in #__configbox_strings (types 140 and 141).
 *
 * The rows go with their product (ON DELETE CASCADE); the product's deep delete, copy and export
 * reach them through the products model's `product_media` childentries property.
 *
 * Idempotent: every step is guarded.
 *
 * @see ConfigboxModelProductMedia
 * @see ConfigboxProductMediaHelper
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_product_media') == false) {

	$query = "
	CREATE TABLE IF NOT EXISTS `#__configbox_product_media` (
		`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
		`product_id` int(10) unsigned NOT NULL,
		`media_type` varchar(16) NOT NULL DEFAULT 'image',
		`file` varchar(255) NOT NULL DEFAULT '',
		`poster` varchar(255) NOT NULL DEFAULT '',
		`youtube_id` varchar(32) NOT NULL DEFAULT '',
		`embed_url` varchar(1000) NOT NULL DEFAULT '',
		`published` tinyint(1) unsigned NOT NULL DEFAULT 1,
		`ordering` int(11) NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`),
		KEY `product_id_ordering` (`product_id`, `ordering`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	";
	$db->setQuery($query);
	$db->query();

}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_product_media', 'product_id') == '') {
	$query = "ALTER TABLE `#__configbox_product_media` ADD FOREIGN KEY (`product_id`) REFERENCES `#__configbox_products`(`id`) ON DELETE CASCADE ON UPDATE CASCADE";
	$db->setQuery($query);
	$db->query();
}
