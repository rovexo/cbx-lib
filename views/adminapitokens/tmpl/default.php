<?php
defined('CB_VALID_ENTRY') or die();

// A token minted by the previous request is shown HERE, once - only its hash is stored, so no
// later screen can repeat it. Same panel as in the form template (the apply task re-renders the
// form instead of this list).
$mintedToken = ConfigboxModelApiTokens::takeMintedTokenFlash();
if ($mintedToken) { ?>
	<div class="alert alert-warning cb-api-token-reveal">
		<div><strong><?php echo hsc(KText::_('Copy your new API key now - it will not be shown again.'));?></strong></div>
		<div><code class="cb-api-token-value"><?php echo hsc($mintedToken);?></code></div>
		<div><?php echo KText::sprintf('Send it on every request as the HTTP header %s.', '<code>Authorization: Bearer &lt;token&gt;</code>');?></div>
	</div>
<?php }

// How to use the API: the key just created goes into its example.
$this->mintedToken = (string) $mintedToken;
$this->renderView('usage');

require(KPATH_LISTING_TMPL);
