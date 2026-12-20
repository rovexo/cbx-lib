<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * A section's heading: its number and title, a plain heading (the sections are all open; nothing folds).
 * Reads $this->sectionNumber, $this->sectionTitle and $this->sectionKey (shipping, billing, payment, review), which
 * the section part sets before it renders this one.
 */
?>
<div class="cb-section-head commerce2-section-head">
	<h2 class="cb-section-title commerce2-section-title" id="commerce2-section-title-<?php echo hsc($this->sectionKey);?>">
		<span class="cb-section-number" aria-hidden="true"><?php echo (int) $this->sectionNumber;?></span><?php echo hsc($this->sectionTitle);?>
	</h2>
</div>
