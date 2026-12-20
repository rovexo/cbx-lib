<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The customer area's head, one line: its title, the company or the person beside it (with "Company account requested" while that waits), "Configure a product".
 *
 * .c2p-portal-head-folds: on a phone (below 768 px) the head folds away - the title stays for a screen reader, the tab
 * menu comes first and has Log out as its last entry, "Configure a product" leads the Overview. Override this part without
 * the class to keep the head on a phone.
 *
 * Who is signed in and Log out stand at the end of the Account tab (commerce2customer/signed_in.php).
 *
 * @var $this ConfigboxViewCommerce2Customer
 */
?>
<header class="c2p-portal-head c2p-portal-head-folds">
	<div class="c2p-portal-title">
		<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
		<?php $name = $this->membership ? $this->membership->company_name : $this->personName; ?>
		<p class="c2p-portal-company <?php echo $this->membership ? 'commerce2-company-name' : 'commerce2-customer-person';?>" title="<?php echo hsc($name);?>"><?php echo hsc($name);?></p>
		<?php if (!$this->membership && $this->companyState === 'pending') { ?>
			<span class="cb-badge c2p-badge commerce2-customer-kind"><?php echo KText::_('COMMERCE2_CUSTOMER_BADGE_PENDING', 'Company account requested');?></span>
		<?php } ?>
	</div>
	<div class="c2p-portal-actions">
		<?php if ($this->urlProducts !== '') { ?>
			<a class="cb-btn cb-btn-primary c2p-new-quote commerce2-customer-configure" href="<?php echo hsc($this->urlProducts);?>"><?php echo KText::_('COMMERCE2_PARTNER_NEW_QUOTE', 'Configure a product');?></a>
		<?php } ?>
	</div>
</header>
