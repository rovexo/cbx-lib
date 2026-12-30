<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Which model CBX translates with, who pays for it, and where to change it. Stands wherever CBX's own AI is used.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
?>
<p class="cb-languages-billed text-muted">
	<?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_WITH_MODEL', 'With %s, on the AI key of your store.'), $this->modelName));?>
	<?php echo hsc(KText::_('CBX_TRANSLATE_BILLED', 'Your AI provider bills it by tokens. A subscription, such as Claude Pro or Max, does not pay for it.'));?>
	<a href="<?php echo hsc($this->urlModel);?>"><?php echo hsc(KText::_('CBX_TRANSLATE_CHANGE_MODEL', 'Change the model'));?></a>
</p>
