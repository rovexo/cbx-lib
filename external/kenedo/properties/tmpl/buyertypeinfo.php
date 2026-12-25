<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyBuyertypeinfo
 *
 * The lines under "Buys as" on the customer form: what the answer decides, and who set it last and when (nothing for
 * a record that has none).
 */
$text = $this->getInfoText();
?>
<div class="cb-buyer-type-info">
	<p class="form-text text-body-secondary mb-0 cb-buyer-type-info-means"><?php echo hsc(KText::_('BUYER_TYPE_ADMIN_MEANS', 'Decides how prices are shown and whether the consumer texts and the withdrawal button apply.'));?></p>
	<?php if ($text !== '') { ?>
		<p class="form-text text-body-secondary mb-0 cb-buyer-type-info-last"><?php echo hsc($text);?></p>
	<?php } ?>
</div>
