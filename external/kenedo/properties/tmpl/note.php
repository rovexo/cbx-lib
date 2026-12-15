<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyNote
 *
 * Two uses. With 'noteText' in the definition, one line of explanation in the form - the Settings
 * screen says with it that a feature is switched off and its settings show once it is on
 * ('noteText' is HTML, escape what you put in; 'noteLinkUrl' / 'noteLinkText' add a link after it).
 * Without, the enterprise-feature badge it has always been.
 */

$noteText = (string) $this->getPropertyDefinition('noteText', '');

if ($noteText !== '') {
	$linkUrl = (string) $this->getPropertyDefinition('noteLinkUrl', '');
	$linkText = (string) $this->getPropertyDefinition('noteLinkText', '');
	?>
	<div class="bs-callout bs-callout-info cb-field-note">
		<?php echo $noteText;?>
		<?php if ($linkUrl !== '' && $linkText !== '') { ?>
			<a class="cb-field-note-link" href="<?php echo hsc($linkUrl);?>"><?php echo hsc($linkText);?></a>
		<?php } ?>
	</div>
	<?php
	return;
}
?>
<div class="badge-enterprise-feature">
	<?php echo KText::_('NOTE_ENTERPRISE_FEATURE'); ?>
</div>
