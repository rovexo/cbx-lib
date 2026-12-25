<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewLegaltextpdf
 *
 * One text of the PDF ($this->section: key, title, html, date - the date of the version accepted, '' for a text as it
 * stands).
 */
$section = $this->section;
?>
<div class="legal-section legal-section-<?php echo hsc($section['key']);?>">
	<?php if (count($this->document['sections']) > 1) { ?>
		<h2><?php echo hsc($section['title']);?></h2>
	<?php } ?>
	<?php if ($section['date'] !== '') { ?>
		<p class="legal-section-date"><?php echo hsc(sprintf(KText::_('LEGAL_PDF_VERSION_OF', 'Version of %s'), $section['date']));?></p>
	<?php } ?>
	<?php echo $section['html'];?>
</div>
