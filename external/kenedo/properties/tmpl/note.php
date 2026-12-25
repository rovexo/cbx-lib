<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyNote
 *
 * Two uses. With 'noteText' in the definition, one line of explanation in the form - the Settings
 * screen says with it that a feature is switched off and its settings show once it is on
 * ('noteText' is HTML, escape what you put in; 'noteLinkUrl' / 'noteLinkText' add a link after it).
 * 'noteStyle' (warning, danger, info, success) makes it a Bootstrap alert of that kind instead of the quiet
 * callout - for a note that asks for something (the e-invoicing settings: VAT ID missing). One box either way:
 * don't put an alert into noteText.
 * Without noteText, the enterprise-feature badge it has always been.
 */

$noteText = (string) $this->getPropertyDefinition('noteText', '');

if ($noteText !== '') {
	$linkUrl = (string) $this->getPropertyDefinition('noteLinkUrl', '');
	$linkText = (string) $this->getPropertyDefinition('noteLinkText', '');
	$noteStyle = (string) $this->getPropertyDefinition('noteStyle', '');
	$isAlert = in_array($noteStyle, array('warning', 'danger', 'info', 'success'), true);
	$boxCss = $isAlert ? 'alert alert-'.$noteStyle.' cb-field-note cb-field-note--'.$noteStyle : 'bs-callout bs-callout-info cb-field-note';
	?>
	<div class="<?php echo hsc($boxCss);?>">
		<?php echo $noteText;?>
		<?php if ($linkUrl !== '' && $linkText !== '') { ?>
			<a class="cb-field-note-link<?php echo $isAlert ? ' alert-link' : '';?>" href="<?php echo hsc($linkUrl);?>"><?php echo hsc($linkText);?></a>
		<?php } ?>
	</div>
	<?php
	return;
}
?>
<div class="badge-enterprise-feature">
	<?php echo KText::_('NOTE_ENTERPRISE_FEATURE'); ?>
</div>
