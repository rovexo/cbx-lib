<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A step of links to other screens: Payment and shipping (the methods, changed in a dialog on this page), and the purchasing systems (the addresses they need, to copy).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$step = $this->step;
$state = $step['state'];
?>
<?php if ($this->currentKey === 'shop') { ?>
<?php // Payment and shipping: the methods as customers see them, and the real lists in a dialog. ?>
<div class="cb-sa-methods">
	<?php foreach (array(
		'payment' => array('methods' => $this->paymentMethods, 'controller' => $this->paymentController, 'title' => KText::_('SETUP_ASSISTANT_PAYMENT_METHODS', 'Payment methods'), 'empty' => KText::_('SETUP_ASSISTANT_PAYMENT_NONE', 'None yet. Customers cannot pay at checkout until one is active.'), 'button' => KText::_('SETUP_ASSISTANT_PAYMENT_MANAGE', 'Add or change payment methods'), 'intro' => ($this->paymentController === 'adminpaymentproviders')
			? KText::_('SETUP_ASSISTANT_PAYMENT_PROVIDERS_DIALOG_INTRO', 'Add a payment method with Add, or click one to change it. Invoice and bank transfer need no account with a payment service. Only active methods with all their settings are offered at checkout.')
			: KText::_('SETUP_ASSISTANT_PAYMENT_DIALOG_INTRO', 'Add a payment method with Add, or click one to change it. Bank transfer and cash on delivery need no account with a payment service. Only active methods are offered at checkout.')),
		'shipping' => array('methods' => $this->shippingMethods, 'controller' => 'adminshippingmethods', 'title' => KText::_('SETUP_ASSISTANT_SHIPPING_METHODS', 'Shipping methods'), 'empty' => KText::_('SETUP_ASSISTANT_SHIPPING_NONE', 'None yet. Needed only when you send goods.'), 'button' => KText::_('SETUP_ASSISTANT_SHIPPING_MANAGE', 'Add or change shipping methods'), 'intro' => KText::_('SETUP_ASSISTANT_SHIPPING_DIALOG_INTRO', 'Add a shipping method with Add, or click one to change it. Only active methods are offered at checkout.')),
	) as $kind => $list) { ?>
		<section class="card cb-sa-method-list" data-kind="<?php echo hsc($kind);?>">
			<div class="card-body">
				<h3 class="cb-sa-method-title"><?php echo hsc($list['title']);?></h3>
				<?php if ($list['methods']) { ?>
					<ul class="cb-sa-method-items">
						<?php foreach ($list['methods'] as $method) { ?>
							<li>
								<span class="cb-sa-method-name"><?php echo hsc($method->title);?></span>
								<?php
								// offered | off | incomplete (active, settings missing) | agents (takes AI agents' payments only)
								$state = isset($method->state) ? $method->state : ($method->published ? 'offered' : 'off');
								$badges = array(
									'offered' => array('text-bg-success', KText::_('SETUP_ASSISTANT_METHOD_OFFERED', 'Offered at checkout')),
									'off' => array('text-bg-secondary', KText::_('SETUP_ASSISTANT_METHOD_NOT_OFFERED', 'Not active')),
									'incomplete' => array('text-bg-warning', KText::_('SETUP_ASSISTANT_METHOD_INCOMPLETE', 'Not offered yet – settings missing')),
									'agents' => array('text-bg-secondary', KText::_('SETUP_ASSISTANT_METHOD_AGENTS_ONLY', 'For AI agents only')),
								);
								$badge = isset($badges[$state]) ? $badges[$state] : $badges['off'];
								?>
								<span class="badge <?php echo hsc($badge[0]);?> cb-sa-method-state" data-state="<?php echo hsc($state);?>"><?php echo hsc($badge[1]);?></span>
							</li>
						<?php } ?>
					</ul>
				<?php } else { ?>
					<p class="cb-sa-method-none"><?php echo hsc($list['empty']);?></p>
				<?php } ?>
				<?php if ($this->mayAct) { ?>
					<button type="button" class="btn btn-outline-primary btn-sm cb-sa-list-dialog" data-list-controller="<?php echo hsc($list['controller']);?>" data-dialog-title="<?php echo hsc($list['title']);?>" data-dialog-intro="<?php echo hsc($list['intro']);?>">
						<span class="fa fa-pencil-alt" aria-hidden="true"></span> <?php echo hsc($list['button']);?>
					</button>
				<?php } ?>
			</div>
		</section>
	<?php } ?>
</div>
<?php } elseif ($this->currentKey === 'procurement') { $this->renderView('procurement'); } ?>
