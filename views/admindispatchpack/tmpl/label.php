<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The label: the service, its price for the parcels as packed, and buying it. Only with an account that makes labels.
 *
 * @var $this ConfigboxViewAdmindispatchpack
 */
$plan = $this->plan;
$count = count($plan->packages);
$chosen = $plan->chosen;
$buy = ($count === 1) ? KText::_('CBX_LABEL_BUY_ONE', 'Buy the label for %s') : str_replace('%2$s', (string) $count, KText::_('CBX_LABEL_BUY_MANY', 'Buy %2$s labels for %1$s'));
$buy = str_replace('%1$s', '%s', $buy);
$paid = $this->chosen->raw('carrierPrice');
?>
<section class="card cb-dispatch-card" data-cb-pack-label>
	<div class="card-body">
		<h2 class="cb-dispatch-heading"><?php echo hsc(KText::_('CBX_LABEL', 'Label'));?></h2>
		<?php if ($this->needsCustoms) { ?>
			<div class="<?php echo $this->lacksCustoms ? 'alert alert-warning' : 'cb-pack-note';?>">
				<?php echo hsc($this->lacksCustoms ? KText::_('CBX_CUSTOMS_NEEDED', 'This parcel crosses a customs border. The carrier needs the customs details first.') : KText::_('CBX_CUSTOMS_COMPLETE', 'The customs details are complete.'));?>
				<a href="<?php echo hsc($this->getUrl('customs', array('id' => $this->order->getId())));?>"><?php echo hsc($this->lacksCustoms ? KText::_('CBX_CUSTOMS_ENTER', 'Enter them') : KText::_('CBX_CUSTOMS_CHANGE', 'Change them'));?></a>
			</div>
		<?php } ?>
		<?php if ($chosen === null) { ?>
			<?php if (!$this->lacksCustoms) { ?><p data-cb-pack-no-label><?php echo hsc($this->texts->getProblem($plan));?></p><?php } ?>
		<?php } else { ?>
			<div>
				<label class="form-label" for="cb-pack-service"><?php echo hsc(KText::_('CBX_LABEL_SERVICE', 'Service'));?></label>
				<select class="form-select" id="cb-pack-service" name="service" form="cb-pack-form" data-cb-pack-service>
					<?php foreach ($plan->offers as $offer) { $money = $this->texts->getMoney($offer->rate->net, $offer->rate->currency); ?>
						<option value="<?php echo hsc($offer->getKey());?>" data-price="<?php echo $offer->rate->net;?>" data-money="<?php echo hsc($money);?>" data-account="<?php echo hsc($offer->accountTitle);?>"<?php echo ($offer === $chosen) ? ' selected' : '';?>><?php echo hsc($offer->getTitle().', '.$money);?></option>
					<?php } ?>
				</select>
				<?php if ($plan->isBuyersChoice && is_numeric($paid)) { ?><div class="form-text"><?php echo hsc(sprintf(KText::_('CBX_LABEL_BUYERS_CHOICE', 'Chosen by the buyer, who paid %s before tax for the delivery.'), $this->texts->getMoney($this->getPaidDelivery(), $this->order->row->string('currency'))));?></div><?php } ?>
			</div>
			<input type="hidden" name="price" form="cb-pack-form" value="<?php echo $chosen->rate->net;?>" data-cb-pack-price>
			<div>
				<div class="cb-pack-price"><span><?php echo hsc($this->texts->countParcels($count));?></span><strong data-cb-pack-money><?php echo hsc($this->texts->getMoney($chosen->rate->net, $chosen->rate->currency));?></strong></div>
				<div class="form-text"><?php echo hsc(KText::_('CBX_LABEL_CHARGED', 'The price of the carrier for the parcels as packed. It is charged to your account:'));?> <span data-cb-pack-account><?php echo hsc($chosen->accountTitle);?></span></div>
				<?php if ($chosen->test) { ?><div class="form-text"><?php echo hsc(KText::_('CBX_LABEL_TEST', 'This account is in test mode: the label is only a sample and costs nothing.'));?></div><?php } ?>
			</div>
			<button type="submit" class="btn btn-primary" form="cb-pack-form" name="do" value="buy" data-cb-dispatch-busy data-cb-pack-buy data-text="<?php echo hsc($buy);?>">
				<span class="cb-idle"><?php echo hsc(sprintf($buy, $this->texts->getMoney($chosen->rate->net, $chosen->rate->currency)));?></span>
				<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_LABELS_BUYING', 'Buying the labels…'));?></span>
			</button>
		<?php } ?>
		<button type="submit" class="btn <?php echo ($chosen === null) ? 'btn-primary' : 'btn-outline-secondary';?>" form="cb-pack-form" name="do" value="save" data-cb-dispatch-busy data-cb-pack-reprice<?php echo ($chosen !== null || $this->lacksCustoms) ? ' hidden' : '';?>>
			<span class="cb-idle"><?php echo hsc(KText::_('CBX_LABEL_REPRICE', 'Get the price for these parcels'));?></span>
			<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_LABELS_ASKING', 'Asking the carriers…'));?></span>
		</button>
	</div>
</section>
<?php $this->renderView('own');?>
