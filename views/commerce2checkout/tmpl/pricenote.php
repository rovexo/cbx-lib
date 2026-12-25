<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * Under the summary's total: whether the prices include VAT ($this->pricesBasisText), and the reserved line
 * ([data-cb-price-note], aria-live) that says why the display changed - "Prices now include VAT, because you buy as a
 * private person." ($this->priceNote). The line keeps its place when empty, so nothing below it moves when the prices
 * switch between gross and net.
 */
?>
<p class="cb-hint commerce2-summary-prices-basis" data-cb-prices-basis><?php echo hsc($this->pricesBasisText);?></p>
<p class="commerce2-summary-price-note<?php echo ($this->priceNote !== '') ? ' is-shown' : '';?>" data-cb-price-note aria-live="polite"><?php echo hsc($this->priceNote);?></p>
