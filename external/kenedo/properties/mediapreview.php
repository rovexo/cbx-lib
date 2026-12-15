<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A small picture of a product media item, for its row in the list and the top of its form: the
 * picture itself, the video's or YouTube video's still, or a symbol where there is none. A
 * read-only, derived column: nothing is stored or posted through it, and it makes no request to
 * YouTube or any other site.
 *
 * @see ConfigboxModelProductMedia
 * @see ConfigboxProductMediaHelper::slideFromRecord
 */
class KenedoPropertyMediapreview extends KenedoProperty {

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/mediapreview.css');
	}

	public function getStorageKind() {
		return 'layout';
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	function getDataFromRequest(&$data) {
	}

	function check($data) {
		return true;
	}

	function getOutputValueFromRecordData($record) {
		return $this->renderPreview($record, 'cb-media-preview--list');
	}

	function getBodyAdmin() {

		if (empty($this->data) || empty($this->data->id)) {
			return '<p class="cb-media-preview-none text-body-secondary">'.hsc(KText::_('PRODUCT_MEDIA_PREVIEW_AFTER_SAVE', 'The preview appears once the item is saved.')).'</p>';
		}

		return $this->renderPreview($this->data, 'cb-media-preview--form');

	}

	/**
	 * @param object $record
	 * @param string $modifier CSS modifier class
	 * @return string HTML
	 */
	protected function renderPreview($record, $modifier) {

		if (!isset($record->media_type)) {
			return '';
		}

		$slide = ConfigboxProductMediaHelper::slideFromRecord($record);
		$labels = ConfigboxProductMediaHelper::getTypeLabels();
		$typeLabel = $labels[$slide['type']] ?? $slide['type'];

		$still = ($slide['type'] === ConfigboxProductMediaHelper::TYPE_IMAGE) ? $slide['src'] : $slide['poster'];
		$icons = array(
			ConfigboxProductMediaHelper::TYPE_IMAGE   => 'fa-image',
			ConfigboxProductMediaHelper::TYPE_VIDEO   => 'fa-film',
			ConfigboxProductMediaHelper::TYPE_YOUTUBE => 'fa-play',
			ConfigboxProductMediaHelper::TYPE_EMBED   => 'fa-window-maximize',
		);
		$icon = $icons[$slide['type']] ?? 'fa-image';

		ob_start();
		?>
		<span class="cb-media-preview <?php echo hsc($modifier);?>" data-media-type="<?php echo hsc($slide['type']);?>">
			<?php if ($still !== '' && !empty($record->{$slide['type'] === ConfigboxProductMediaHelper::TYPE_IMAGE ? 'file' : 'poster'})) { ?>
				<img src="<?php echo hsc($still);?>" alt="" loading="lazy" />
			<?php } elseif ($slide['type'] === ConfigboxProductMediaHelper::TYPE_VIDEO && $slide['src'] !== '' && !empty($record->file)) { ?>
				<video src="<?php echo hsc($slide['src']);?>#t=0.5" preload="metadata" muted playsinline></video>
			<?php } else { ?>
				<span class="cb-media-preview-empty"><i class="fa <?php echo hsc($icon);?>" aria-hidden="true"></i></span>
			<?php } ?>
			<?php if ($slide['type'] !== ConfigboxProductMediaHelper::TYPE_IMAGE) { ?>
				<span class="cb-media-preview-badge"><i class="fa <?php echo hsc($icon);?>" aria-hidden="true"></i> <span class="visually-hidden"><?php echo hsc($typeLabel);?></span></span>
			<?php } ?>
		</span>
		<?php
		return ob_get_clean();

	}

}
