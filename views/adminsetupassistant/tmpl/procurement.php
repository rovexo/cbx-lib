<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Purchasing systems (step procurement): the systems connected, "Connect a purchasing system" (part
 * procurement_dialog) and the addresses a purchasing system needs, to copy.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$punchout = $this->punchout;
?>
<div class="cb-sa-punchout">
	<?php if ($punchout['list']) { ?>
		<ul class="cb-sa-punchout-list">
			<?php foreach ($punchout['list'] as $account) { ?>
				<li>
					<span class="fa fa-check-circle" aria-hidden="true"></span>
					<strong><?php echo hsc($account['title'] !== '' ? $account['title'] : $account['identity']);?></strong>
					<span class="cb-sa-punchout-detail"><?php echo hsc(strtoupper($account['protocol']).($account['customer'] !== '' ? ' · '.$account['customer'] : ''));?></span>
				</li>
			<?php } ?>
		</ul>
	<?php } else { ?>
		<p class="cb-sa-punchout-accounts"><?php echo KText::_('SETUP_PUNCHOUT_NONE', 'No purchasing system is connected yet.');?></p>
	<?php } ?>

	<?php if ($this->mayAct && $punchout['mayConnect']) { ?>
		<button type="button" class="btn btn-primary cb-sa-dialog-open" data-dialog="cb-sa-punchout-dialog"><span class="fa fa-plus" aria-hidden="true"></span> <?php echo KText::_('SETUP_PUNCHOUT_CONNECT', 'Connect a purchasing system');?></button>
		<?php $this->renderView('procurement_dialog'); ?>
	<?php } ?>

	<?php if (!$punchout['takesOrders']) { ?>
		<div class="alert alert-warning cb-sa-punchout-orders"><?php echo KText::_('SETUP_PUNCHOUT_NO_ORDERS', 'Purchase orders from purchasing systems are taken only while your shop’s own checkout is on. Carts still go back to the purchasing systems.');?></div>
	<?php } ?>

	<h3 class="cb-sa-method-title"><?php echo KText::_('SETUP_ASSISTANT_PUNCHOUT_ADDRESSES', 'The addresses a purchasing system needs');?></h3>
	<ul class="cb-sa-punchout-endpoints">
		<?php foreach ($punchout['endpoints'] as $endpointKey => $endpoint) { $id = 'cb-sa-endpoint-'.$endpointKey; ?>
			<li class="cb-sa-punchout-endpoint">
				<label class="form-label" for="<?php echo hsc($id);?>"><?php echo hsc($endpoint['label']);?></label>
				<div class="cb-sa-copy-row">
					<input type="text" class="form-control cb-sa-mono" id="<?php echo hsc($id);?>" value="<?php echo hsc($endpoint['url']);?>" readonly>
					<button type="button" class="btn btn-outline-secondary cb-sa-copy" data-copy-target="<?php echo hsc($id);?>">
						<span class="fa fa-copy" aria-hidden="true"></span> <span class="cb-sa-copy-text"><?php echo KText::_('SETUP_ASSISTANT_COPY', 'Copy');?></span>
					</button>
				</div>
			</li>
		<?php } ?>
	</ul>
</div>
