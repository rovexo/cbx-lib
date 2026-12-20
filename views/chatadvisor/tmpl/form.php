<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The chat window's input and send button.
 *
 * Can be overridden alone: `data/customization/templates/chatadvisor/form.php`. Keep the classes
 * `chatadvisor-form`, `chatadvisor-input` (a text field) and `chatadvisor-send`.
 *
 * @var ConfigboxViewChatadvisor $this
 */
?>
<form class="chatadvisor-form" method="post">
	<input type="text" class="chatadvisor-input cb-field" maxlength="2000"
		placeholder="<?php echo hsc(KText::_('Type your question…'));?>"
		aria-label="<?php echo hsc(KText::_('Your message to the product advisor'));?>">
	<?php // type="button", not "submit": on Magento the panel is injected INSIDE the
	      // product add-to-cart form, where a nested <form> is dropped by the HTML
	      // parser - a submit button would then submit the OUTER form. The panel JS
	      // sends on click/Enter instead (initPanel). ?>
	<button type="button" class="chatadvisor-send cb-btn cb-btn-primary" aria-label="<?php echo hsc(KText::_('Send'));?>">
		<?php echo ConfigboxStorefrontIconHelper::get('send');?>
	</button>
</form>
