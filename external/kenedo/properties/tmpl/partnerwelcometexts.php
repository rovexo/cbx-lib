<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyPartnerwelcometexts
 *
 * Subject and text per active language. The built-in text is each input's placeholder: left
 * empty, that is what is sent.
 */

$languages = KenedoLanguageHelper::getActiveLanguages();
$texts = (isset($this->data->{$this->propertyName}) && is_array($this->data->{$this->propertyName})) ? $this->data->{$this->propertyName} : array();

$defaultSubject = ConfigboxCommerce2PartnerMail::getDefaultWelcomeSubject();
$defaultBody = ConfigboxCommerce2PartnerMail::getDefaultWelcomeBody();
$name = $this->propertyName;
?>
<div class="cb-welcome-texts">

	<?php foreach ($languages as $tag => $language) {

		$subject = isset($texts[$tag]['subject']) ? $texts[$tag]['subject'] : '';
		$body = isset($texts[$tag]['body']) ? $texts[$tag]['body'] : '';
		$idSubject = $name.'-subject-'.$tag;
		$idBody = $name.'-body-'.$tag;
		$suffix = (count($languages) > 1) ? ' - '.KenedoLanguageHelper::getLabel($language) : '';
		?>
		<div class="cb-welcome-text" data-language="<?php echo hsc($tag);?>">
			<label class="cb-welcome-text-label" for="<?php echo hsc($idSubject);?>"><?php echo hsc(KText::_('COMMERCE2_PARTNER_SETTINGS_SUBJECT', 'Subject').$suffix);?></label>
			<input class="form-control" type="text" id="<?php echo hsc($idSubject);?>" name="<?php echo hsc($name.'['.$tag.'][subject]');?>" value="<?php echo hsc($subject);?>" placeholder="<?php echo hsc($defaultSubject);?>" />

			<label class="cb-welcome-text-label" for="<?php echo hsc($idBody);?>"><?php echo hsc(KText::_('COMMERCE2_PARTNER_SETTINGS_BODY', 'Text').$suffix);?></label>
			<textarea class="form-control" id="<?php echo hsc($idBody);?>" name="<?php echo hsc($name.'['.$tag.'][body]');?>" rows="9" placeholder="<?php echo hsc($defaultBody);?>"><?php echo hsc($body);?></textarea>
		</div>
	<?php } ?>

	<div class="cb-welcome-placeholders-help">
		<?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_PLACEHOLDERS', 'Left empty, the text shown in grey is sent. You can use these in subject and text:');?>
		<ul class="cb-welcome-placeholders">
			<?php foreach (ConfigboxCommerce2PartnerMail::getPlaceholders() as $placeholder => $meaning) { ?>
				<li><code><?php echo hsc($placeholder);?></code> - <?php echo hsc($meaning);?></li>
			<?php } ?>
		</ul>
	</div>

</div>
