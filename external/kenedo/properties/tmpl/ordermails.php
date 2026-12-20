<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyOrdermails
 *
 * One row per e-mail: its switch, and behind "Change the text" the subject and text per active language. Left
 * empty, the built-in text is sent; "Show the built-in text" puts it into the empty fields to start from
 * (configbox/properties/orderMails).
 */

$languages = KenedoLanguageHelper::getActiveLanguages();
$value = (isset($this->data->{$this->propertyName}) && is_array($this->data->{$this->propertyName})) ? $this->data->{$this->propertyName} : array();
$name = $this->propertyName;
?>
<div class="cb-order-mails">

	<?php foreach (ConfigboxCommerce2OrderMail::getKinds() as $kind => $label) {

		$entry = isset($value[$kind]) ? $value[$kind] : array('enabled' => '1', 'texts' => array());
		$switchId = $name.'-'.$kind.'-enabled';
		$changed = false;
		foreach ((array) $entry['texts'] as $texts) {
			if (!empty($texts['subject']) || !empty($texts['text'])) {
				$changed = true;
			}
		}
		?>
		<div class="cb-order-mail" data-kind="<?php echo hsc($kind);?>">

			<div class="form-check form-switch cb-order-mail-switch">
				<input type="hidden" name="<?php echo hsc($name.'['.$kind.'][enabled]');?>" value="0" />
				<input class="form-check-input" type="checkbox" role="switch" id="<?php echo hsc($switchId);?>" name="<?php echo hsc($name.'['.$kind.'][enabled]');?>" value="1"<?php echo ($entry['enabled'] === '1') ? ' checked="checked"' : '';?> />
				<label class="form-check-label" for="<?php echo hsc($switchId);?>"><?php echo hsc($label);?></label>
			</div>

			<details class="cb-order-mail-texts"<?php echo $changed ? ' open="open"' : '';?>>
				<summary class="cb-order-mail-texts-toggle">
					<span class="cb-order-mail-texts-chevron" aria-hidden="true"></span>
					<?php echo hsc($changed ? KText::_('ORDER_MAIL_SETTINGS_OWN_TEXT', 'Your own text') : KText::_('ORDER_MAIL_SETTINGS_CHANGE_TEXT', 'Change the text'));?>
				</summary>

				<?php foreach ($languages as $tag => $language) {
					$subject = isset($entry['texts'][$tag]['subject']) ? $entry['texts'][$tag]['subject'] : '';
					$text = isset($entry['texts'][$tag]['text']) ? $entry['texts'][$tag]['text'] : '';
					$idSubject = $name.'-'.$kind.'-subject-'.$tag;
					$idText = $name.'-'.$kind.'-text-'.$tag;
					$suffix = (count($languages) > 1) ? ' - '.KenedoLanguageHelper::getLabel($language) : '';
					// The built-in texts in this language, as the mail would have them
					$defaults = ConfigboxCommerce2OrderMail::inLanguage($tag, function() use ($kind) {
						return array(ConfigboxCommerce2OrderMail::getDefaultSubject($kind), ConfigboxCommerce2OrderMail::getDefaultText($kind));
					});
					?>
					<div class="cb-order-mail-text" data-language="<?php echo hsc($tag);?>">
						<label class="cb-order-mail-text-label" for="<?php echo hsc($idSubject);?>"><?php echo hsc(KText::_('COMMERCE2_PARTNER_SETTINGS_SUBJECT', 'Subject').$suffix);?></label>
						<input class="form-control cb-order-mail-subject" type="text" id="<?php echo hsc($idSubject);?>" name="<?php echo hsc($name.'['.$kind.'][texts]['.$tag.'][subject]');?>" value="<?php echo hsc($subject);?>" />

						<label class="cb-order-mail-text-label" for="<?php echo hsc($idText);?>"><?php echo hsc(KText::_('COMMERCE2_PARTNER_SETTINGS_BODY', 'Text').$suffix);?></label>
						<textarea class="form-control cb-order-mail-body" id="<?php echo hsc($idText);?>" name="<?php echo hsc($name.'['.$kind.'][texts]['.$tag.'][text]');?>" rows="3"><?php echo hsc($text);?></textarea>

						<button type="button" class="btn btn-link btn-sm cb-order-mail-use-default" data-subject="<?php echo hsc($defaults[0]);?>" data-text="<?php echo hsc($defaults[1]);?>"><?php echo hsc(KText::_('ORDER_MAIL_SETTINGS_SHOW_DEFAULT', 'Show the built-in text'));?></button>
					</div>
				<?php } ?>
			</details>

		</div>
	<?php } ?>

	<div class="cb-order-mails-help">
		<?php echo hsc(KText::_('ORDER_MAIL_SETTINGS_PLACEHOLDERS_BUILT_IN', 'Left empty, the built-in text is sent. You can use these in subject and text:'));?>
		<ul class="cb-order-mails-placeholders">
			<?php foreach (ConfigboxCommerce2OrderMail::getPlaceholders() as $placeholder => $meaning) { ?>
				<li><code><?php echo hsc($placeholder);?></code> - <?php echo hsc($meaning);?></li>
			<?php } ?>
		</ul>
	</div>

</div>
