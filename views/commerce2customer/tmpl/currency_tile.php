<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The overview's currency tile, in the customer area and the partner area: the currency prices are
 * shown in, so it is not overlooked, leading to the "Currency" card (currency_card.php) that changes
 * it. The views set $this->currencyTile (ConfigboxDocumentCurrency::getTileState(), null where the
 * store has a single currency - then nothing is printed) and $this->urlCurrencyCard.
 *
 * @var $this ConfigboxViewCommerce2customer|ConfigboxViewCommerce2Partner
 */
$tile = $this->currencyTile;

if (!$tile) {
	return;
}
?>
<a class="c2p-tile c2p-tile-currency commerce2-currency-tile" href="<?php echo hsc($this->urlCurrencyCard);?>" title="<?php echo hsc($tile['isDefault'] ? sprintf(KText::_('CURRENCY_PREFERRED_DEFAULT', 'Store default (%s)'), $tile['name']) : $tile['name']);?>">
	<span class="c2p-tile-figure commerce2-currency-tile-code"><?php echo hsc($tile['code']);?></span>
	<span class="c2p-tile-label"><?php echo KText::_('CURRENCY_PREFERRED_LABEL', 'Preferred currency');?></span>
	<span class="c2p-tile-action commerce2-currency-tile-action"><?php echo $tile['canEdit'] ? KText::_('CURRENCY_TILE_CHANGE', 'Change') : KText::_('CURRENCY_TILE_SEE', 'See details');?></span>
</a>
