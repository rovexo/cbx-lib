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
			<div class="c2p-card c2p-sign-in commerce2-customer-sign-in">
				<p><?php echo KText::_('COMMERCE2_COMPANY_SIGN_IN_FIRST', 'Please sign in to set up or open your company account.');?></p>
				<?php if ($this->urlLogin) { ?>
					<a class="btn btn-primary" href="<?php echo hsc($this->urlLogin);?>"><?php echo KText::_('Login');?></a>
				<?php } ?>
			</div>
		<?php } else {
			require(__DIR__.'/companyaccount.php');
		} ?>

	<?php } else { ?>

		<header class="c2p-portal-head">
			<div>
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
				<div class="c2p-portal-company">
					<?php if ($this->membership) { ?>
						<strong class="commerce2-company-name"><?php echo hsc($this->membership->company_name);?></strong>
						<span class="c2p-badge c2p-badge-ok commerce2-company-own-role"><?php echo hsc(isset($this->roles[$this->membership->role]) ? $this->roles[$this->membership->role] : $this->membership->role);?></span>
					<?php } else { ?>
						<strong class="commerce2-customer-person"><?php echo hsc($this->personName);?></strong>
						<?php if ($this->companyState === 'pending') { ?>
							<span class="c2p-badge c2p-badge-pending commerce2-customer-kind"><?php echo KText::_('COMMERCE2_CUSTOMER_BADGE_PENDING', 'Company account requested');?></span>
						<?php } else { ?>
							<span class="c2p-badge commerce2-customer-kind"><?php echo KText::_('COMMERCE2_CUSTOMER_BADGE_PRIVATE', 'Private customer');?></span>
						<?php } ?>
					<?php } ?>
				</div>
			</div>
			<div class="c2p-portal-actions">
				<?php echo ConfigboxUserHelper::getSignedInBarHtml();?>
				<?php if ($this->urlProducts !== '') { ?>
					<a class="btn btn-primary c2p-new-quote commerce2-customer-configure" href="<?php echo hsc($this->urlProducts);?>"><?php echo KText::_('COMMERCE2_PARTNER_NEW_QUOTE', 'Configure a product');?></a>
				<?php } ?>
			</div>
		</header>

		<?php // The tabs are a list - one added to ConfigboxCommerce2CustomerArea::getTabs() shows here and renders tab_<name>.php. ?>
		<?php echo ConfigboxStorefrontCommerceHelper::renderAreaTabs($this->tabs, $this->tabUrls, $this->tab, $this->tabCounts, $this->getPageTitle());?>

		<?php
		$tabTemplate = __DIR__.'/tab_'.preg_replace('/[^a-z]/', '', $this->tab).'.php';

		if (is_file($tabTemplate)) {
			require($tabTemplate);
		}
		?>

	<?php } ?>

	<?php
	// "Add an address" and "Change" lead to the form, which configbox/storefrontarea brings into view.
	// Sending the forms - asking before a removal, the busy button, the answer - is
	// configbox/xhrforms' (every writing form here carries data-xhr-form).
	?>

</div>
