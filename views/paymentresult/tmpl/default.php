<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewPaymentresult */
?>
<div <?php echo $this->getViewAttributes();?>>

	<section class="cb-card cb-payment-state payment-result-card">

		<span class="cb-payment-state-icon is-done"><?php echo ConfigboxStorefrontIconHelper::get('check');?></span>
		<h1 class="cb-payment-state-title payment-result-title"><?php echo hsc($this->getPageTitle());?></h1>

		<?php $this->renderView('contact');?>
		<?php $this->renderView('links');?>

	</section>

</div>
