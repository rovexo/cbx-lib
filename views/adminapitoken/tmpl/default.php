<?php
defined('CB_VALID_ENTRY') or die();

// Shown when the mint happened via the apply task (save, stay on the form). See the listing
// template for the save-and-close case; whichever view renders first takes the token.
$mintedToken = ConfigboxModelApiTokens::takeMintedTokenFlash();
if ($mintedToken) { ?>
	<div class="alert alert-warning cb-api-token-reveal">
		<div><strong><?php echo hsc(KText::_('Copy your new API key now - it will not be shown again.'));?></strong></div>
		<div><code class="cb-api-token-value"><?php echo hsc($mintedToken);?></code></div>
		<div><?php echo KText::sprintf('Send it on every request as the HTTP header %s.', '<code>Authorization: Bearer &lt;token&gt;</code>');?></div>
	</div>
<?php }

// How to use the API: the key just created goes into its example.
require(__DIR__.'/../../adminapitokens/tmpl/usage.php');

require(KPATH_DETAILS_TMPL);
