<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The assistant's box on the dashboard - rendered only where the back-office assistant is set up and works for this
 * user ($this->assistantReady, ConfigboxAdminAssistantHelper::isConfigured()). A question sent here goes to the
 * assistant's panel (configbox/adminassistant) and is answered there; a suggestion is sent as it is.
 *
 * Hooks: form.cb-dash-ask, .cb-dash-ask-input, .cb-dash-ask-suggestion[data-ask].
 *
 * @var $this ConfigboxViewAdmindashboard
 */
?>
<form class="cb-dash-ask" action="#" novalidate>
	<label class="visually-hidden" for="cb-dash-ask-input"><?php echo KText::_('DASHBOARD_ASK_LABEL', 'Ask the assistant about your store');?></label>
	<input class="form-control cb-dash-ask-input" id="cb-dash-ask-input" type="text" autocomplete="off" placeholder="<?php echo hsc(KText::_('DASHBOARD_ASK_PLACEHOLDER', 'Ask about your store: quotes, customers, figures, settings …'));?>">
	<button type="submit" class="btn cb-dash-ask-send">
		<span class="fa fa-magic" aria-hidden="true"></span> <?php echo KText::_('ASSISTANT_ASK', 'Ask the assistant');?>
	</button>
</form>
<?php if ($this->assistantSuggestions) { ?>
	<ul class="cb-dash-ask-suggestions" aria-label="<?php echo hsc(KText::_('DASHBOARD_ASK_SUGGESTIONS', 'For example'));?>">
		<?php foreach ($this->assistantSuggestions as $suggestion) { ?>
			<li><button type="button" class="btn btn-sm cb-dash-ask-suggestion" data-ask="<?php echo hsc($suggestion);?>"><?php echo hsc($suggestion);?></button></li>
		<?php } ?>
	</ul>
<?php } ?>
