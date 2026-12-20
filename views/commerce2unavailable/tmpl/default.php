<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Unavailable */
?>
<div <?php echo $this->getViewAttributes();?>>

	<header class="c2p-hero">
		<div class="c2p-hero-text">
			<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
		</div>
	</header>

	<div class="cb-card c2p-card c2p-status commerce2-unavailable-notice">
		<p class="commerce2-unavailable-message"><?php echo hsc($this->message);?></p>
		<a class="cb-btn cb-btn-primary mt-2 commerce2-unavailable-continue" href="<?php echo hsc($this->urlContinue);?>"><?php echo hsc($this->labelContinue);?></a>
	</div>

</div>
