<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Add to a quote" (default.php)
 *
 * @var ConfigboxViewFinishbuttons $this
 */
?>
<a rel="nofollow" role="button" href="#" class="<?php echo hsc($this->quoteClasses);?>" data-testid="finish-add-to-quote"<?php echo $this->quoteNeedsLogin ? ' data-needs-login="1"' : '';?><?php echo $this->showSignIn ? ' data-alone-class="'.hsc($this->quoteAloneClasses).'" data-beside-class="'.hsc($this->quoteBesideClasses).'"' : '';?>>
	<?php if ($this->showIcons) { ?><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg><?php } ?>
	<span class="cb-btn-label-idle"><?php echo KText::_('COMMERCE2_PARTNER_ADD_TO_QUOTE', 'Add to a quote');?></span>
	<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('ADD_TO_QUOTE_BUSY', 'Adding to the quote…'));?>"></span>
</a>
