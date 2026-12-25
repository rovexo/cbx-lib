<?php
defined('CB_VALID_ENTRY') or die();
/**
 * How a customer connects their own AI app. They find the same steps in their account.
 *
 * @var ConfigboxViewAdminassistantpage $this
 */
if (ConfigboxStorefrontMcpHelper::isEnabled() == false) {
	return;
}
$store = ConfigboxStoreHelper::getStoreRecord();
$this->connector = array(
	'url'    => ConfigboxAgentAccess::getMcpUrl(),
	'name'   => ($store && trim((string) $store->shopname) !== '') ? trim((string) $store->shopname) : (string) parse_url(ConfigboxAgentAccess::getMcpUrl(), PHP_URL_HOST),
	'signIn' => KText::_('ASSISTANT_PAGE_CUSTOMER_SIGN_IN', 'The customer signs in with their account of your shop; there is no key to paste.'),
);
?>
<section class="cb-assistant-page-card cb-assistant-page-customers">
	<div>
		<h2><?php echo hsc(KText::_('ASSISTANT_PAGE_CUSTOMERS', 'How customers connect their own AI app'));?></h2>
		<p class="cb-assistant-page-note"><?php echo hsc(KText::_('ASSISTANT_PAGE_CUSTOMERS_TEXT', 'They find the address and the steps in their account, under “AI agents”. These are the steps in Claude; other AI apps ask for the same address.'));?></p>
	</div>
	<ol class="cb-assistant-app-guide">
		<?php $this->renderView('connector'); ?>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_PAGE_CUSTOMER_ALLOW', 'Sign in to the shop and choose what it may do'));?></strong>
			<p><?php echo hsc(KText::_('ASSISTANT_PAGE_CUSTOMER_ALLOW_TEXT', 'The customer decides: only look, fill the cart, ask for quotes, or place orders.'));?></p>
		</li>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_PAGE_CUSTOMER_CHAT', 'Start a new chat'));?></strong>
			<p><?php echo hsc(KText::_('ASSISTANT_PAGE_CUSTOMER_CHAT_TEXT', 'For example: “Configure a workbench for my garage and tell me the price.”'));?></p>
		</li>
	</ol>
	<div class="cb-assistant-page-links">
		<a class="btn btn-outline-secondary btn-sm" href="<?php echo hsc($this->customerPageUrl);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('ASSISTANT_PAGE_CUSTOMER_OPEN', 'Open the customer’s page'));?></a>
		<button type="button" class="<?php echo hsc($this->buttonClass);?> cb-assistant-app-copy-button" data-copy="<?php echo hsc($this->customerMessage);?>"><?php echo ConfigboxViewAdminassistant::getIcon('copy');?> <span><?php echo hsc(KText::_('ASSISTANT_PAGE_CUSTOMER_COPY', 'Copy these steps for a customer'));?></span></button>
	</div>
</section>
