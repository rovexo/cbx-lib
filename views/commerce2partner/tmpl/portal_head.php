<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The partner area's head, one line: its title, the company beside it, "Configure a product".
 *
 * .c2p-portal-head-folds: on a phone (below 768 px) the head folds away - the title stays for a screen reader, the tab
 * menu comes first and has Log out as its last entry, "Configure a product" leads the Overview. Override this part without
 * the class to keep the head on a phone.
 *
 * Who is signed in and Log out stand at the end of the Account tab (commerce2customer/signed_in.php).
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
?>
<header class="c2p-portal-head c2p-portal-head-folds">
	<div class="c2p-portal-title">
		<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
		<p class="c2p-portal-company commerce2-partner-company" title="<?php echo hsc($this->partner->company_name);?>"><?php echo hsc($this->partner->company_name);?></p>
	</div>
	<div class="c2p-portal-actions">
		<?php if ($this->urlProducts !== '') { ?>
			<a class="cb-btn cb-btn-primary c2p-new-quote" href="<?php echo hsc($this->urlProducts);?>"><?php echo KText::_('COMMERCE2_PARTNER_NEW_QUOTE', 'Configure a product');?></a>
		<?php } ?>
	</div>
</header>
