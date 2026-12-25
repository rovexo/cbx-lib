<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the person told the store: their own words, then the facts.
 *
 * @var $this ConfigboxViewCompanies
 */
$card = $this->card;
?>
<div class="cb-request-told">
	<?php foreach ($card->said as $said) { ?>
		<p class="cb-request-said">&ldquo;<?php echo nl2br(hsc($said));?>&rdquo;</p>
	<?php } ?>
	<dl class="cb-request-facts">
		<?php foreach ($card->facts as $key => $fact) { ?>
			<dt><?php echo hsc($fact['label']);?></dt>
			<dd data-fact="<?php echo hsc($key);?>"><?php echo hsc($fact['value']);?></dd>
		<?php } ?>
	</dl>
</div>
