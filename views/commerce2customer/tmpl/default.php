<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2customer */

$isArea = ($this->state === 'area');
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if (!$isArea) { ?>

		<?php // The request page: what a company account is, the three steps, then the form or what the store said. ?>
		<header class="c2p-hero">
			<div class="c2p-hero-text">
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="c2p-lede commerce2-customer-request-intro"><?php echo KText::_('COMMERCE2_COMPANY_INTRO', 'Buy as a team: your colleagues see the same quotes and orders, and you decide how much each of them - and each assistant - may order without asking.');?></p>
			</div>
			<ol class="c2p-steps">
				<li class="<?php echo ($this->companyState === 'pending') ? 'is-done' : 'is-current';?>">
					<span class="c2p-step-number">1</span>
					<span><strong><?php echo KText::_('COMMERCE2_CUSTOMER_STEP_ASK', 'Send your request');?></strong><?php echo KText::_('COMMERCE2_CUSTOMER_STEP_ASK_TEXT', 'Tell us about your company and what you need.');?></span>
				</li>
				<li class="<?php echo ($this->companyState === 'pending') ? 'is-current' : '';?>">
					<span class="c2p-step-number">2</span>
					<span><strong><?php echo KText::_('COMMERCE2_PARTNER_STEP_REVIEW', 'We get back to you');?></strong><?php echo KText::_('COMMERCE2_CUSTOMER_STEP_REVIEW_TEXT', 'We check your request and set up the company account.');?></span>
				</li>
				<li>
					<span class="c2p-step-number">3</span>
					<span><strong><?php echo KText::_('COMMERCE2_CUSTOMER_STEP_ORDER', 'Order as a company');?></strong><?php echo KText::_('COMMERCE2_CUSTOMER_STEP_ORDER_TEXT', 'Add your colleagues, set their limits and order together.');?></span>
				</li>
			</ol>
		</header>

		<?php if ($this->state === 'signed_out') { ?>
			<div class="cb-card c2p-card c2p-sign-in commerce2-customer-sign-in">
				<p><?php echo KText::_('COMMERCE2_COMPANY_SIGN_IN_FIRST', 'Sign in to set up or open your company account.');?></p>
				<?php if ($this->urlLogin) { ?>
					<a class="cb-btn cb-btn-primary" href="<?php echo hsc($this->urlLogin);?>"><?php echo KText::_('Login');?></a>
				<?php } ?>
			</div>
		<?php } else {
			$this->renderView('companyaccount');
		} ?>

	<?php } else { ?>

		<?php $this->renderView('portal_head');?>

		<?php // The tabs are a list - one added to ConfigboxCommerce2CustomerArea::getTabs() shows here and renders the part tab_<name>.php. ?>
		<?php echo ConfigboxStorefrontCommerceHelper::renderAreaTabs($this->tabs, $this->tabUrls, $this->tab, $this->tabCounts, $this->getPageTitle());?>

		<?php // No password yet (the account was made with an order or a quote request); the Account tab has its own button ?>
		<?php if ($this->tab !== 'security') { echo ConfigboxViewCommerce2Passwordnotice::getNoticeHtml(); } ?>

		<?php
		// Each tab is a part of its own (tab_overview.php, tab_quotes.php ...): a store overrides one alone, and a
		// copied default.php still finds the others.
		$this->renderView('tab_'.preg_replace('/[^a-z_]/', '', $this->tab));
		?>

		<?php // Log out: at the end of the Account tab - of every tab where the platform has no Account tab. ?>
		<?php if ($this->tab === 'security' || !isset($this->tabs['security'])) { $this->renderView('signed_in'); } ?>

	<?php } ?>

	<?php
	// "Add an address" and "Change" lead to the form, which configbox/storefrontarea brings into view.
	// Sending the forms - asking before a removal, the busy button, the answer - is
	// configbox/xhrforms' (every writing form here carries data-xhr-form).
	?>

</div>
