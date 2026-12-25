<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * One line of the review (part 'review' renders it per line, $this->reviewPosition with its key
 * $this->reviewPositionKey): picture, product and price, "Quantity 1 · Ships in 5 days", the mark "Made to your
 * specification" for a consumer ($this->isMadeToSpec(), data-cb-consumer-only), and the configuration folded under
 * "Your configuration (7 selections)" - a disclosure (configbox/disclosure: chevron, aria-expanded). The price carries
 * data-cb-line-key: when "I'm buying as" changes, the checkout's script puts the summary's new price in (net or with VAT).
 */
$position = $this->reviewPosition;
$key = $this->reviewPositionKey;
$f = ($this->figures && isset($this->figures->lines[$key])) ? $this->figures->lines[$key] : null;
$picture = $this->getPictureHtml($position);
$rows = isset($position->selections) ? $this->getSelectionRows($position) : array();
$dispatch = $this->getDispatchText($position);
$panelId = 'commerce2-review-config-'.preg_replace('/[^a-z0-9_-]/i', '', (string) $key);
$facts = array(sprintf(KText::_('CHECKOUT_LINE_QUANTITY', 'Quantity %s'), ConfigboxCurrencyHelper::getFormattedInteger($position->quantity)));
if ($dispatch !== '') {
	$facts[] = $dispatch;
}
?>
<li class="commerce2-review-line<?php echo ($picture !== '') ? ' commerce2-review-line-pictured' : '';?>">
	<?php if ($picture !== '') { ?>
		<span class="commerce2-review-line-picture" aria-hidden="true"><?php echo $picture;?></span>
	<?php } ?>
	<div class="commerce2-review-line-body">
		<div class="commerce2-review-line-head">
			<span class="commerce2-review-line-title"><?php echo hsc($position->productTitle);?></span>
			<?php if ($f) { ?>
				<span class="commerce2-review-line-price" data-cb-line-key="<?php echo hsc((string) $key);?>"><?php echo $this->formatPrice($this->showNetPrices ? $f->net : $f->gross);?></span>
			<?php } ?>
		</div>
		<p class="cb-hint commerce2-review-line-facts"><?php echo hsc(implode("\u{00A0}· ", $facts));?></p>
		<?php if ($this->isMadeToSpec($position)) { ?>
			<p class="commerce2-review-line-mark" data-cb-consumer-only="1"<?php echo $this->isConsumer ? '' : ' hidden';?>><span class="cb-badge commerce2-made-to-spec-badge"><?php echo hsc(KText::_('MADE_TO_SPEC_BADGE', 'Made to your specification'));?></span></p>
		<?php } ?>
		<?php if ($rows) { ?>
			<div class="commerce2-review-config">
				<button type="button" class="cb-disclosure cb-disclosure-row commerce2-review-config-toggle" aria-expanded="false" aria-controls="<?php echo hsc($panelId);?>"><?php echo hsc(sprintf(KText::_('CHECKOUT_LINE_CONFIGURATION', 'Your configuration (%s selections)'), count($rows)));?></button>
				<dl class="commerce2-review-config-list" id="<?php echo hsc($panelId);?>" hidden="hidden">
					<?php foreach ($rows as $row) { ?>
						<dt><?php echo hsc($row['label']);?></dt>
						<dd><?php echo hsc($row['value']);?></dd>
					<?php } ?>
				</dl>
			</div>
		<?php } ?>
	</div>
</li>
