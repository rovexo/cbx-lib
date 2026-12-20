<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewUser */
/*
 * The account page: the two addresses, the order history, the ways to sign-in security and AI agents, and the
 * connected AI assistants. Each block is a part of its own (renderView), so a store overrides one alone:
 * account_address (rendered once per address, $this->accountAddressKind 'billing' or 'shipping'),
 * account_orders, account_links, account_connections.
 */
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="cb-account-page">

	<header class="account-head">
		<h1 class="page-title cb-account-title"><?php echo KText::_('Your account')?></h1>
		<?php echo ConfigboxUserHelper::getSignedInBarHtml('cb-btn cb-btn-outline cb-btn-sm');?>
	</header>

	<?php if ($this->isTemporaryAccount) { ?>
		<div class="cb-notice account-temporary-notice">
			<p><?php echo KText::_('Your account is temporary, when you provide your address, we set you up with a permanent customer account and send your password via email.');?></p>
			<p><?php echo KText::_('If you already have an account, please login to see your account information and order history.');?></p>
		</div>
	<?php } ?>

	<section class="cb-account-section cb-account-addresses-section" aria-labelledby="cb-account-addresses-title">
		<div class="cb-account-section-head">
			<h2 class="cb-title" id="cb-account-addresses-title"><?php echo KText::_('ACCOUNT_ADDRESSES_TITLE', 'Addresses');?></h2>
			<a rel="nofollow" href="<?php echo hsc($this->urlEditForm);?>" class="cb-btn cb-btn-outline cb-btn-sm button-change-address trigger-change-address"><?php echo KText::_('Change');?></a>
		</div>
		<div class="cb-account-addresses">
			<?php
			$this->accountAddressKind = 'billing';
			$this->renderView('account_address');
			$this->accountAddressKind = 'shipping';
			$this->renderView('account_address');
			?>
		</div>
	</section>

	<?php $this->renderView('account_orders');?>

	<?php $this->renderView('account_links');?>

	<?php $this->renderView('account_connections');?>

</div>
</div>
