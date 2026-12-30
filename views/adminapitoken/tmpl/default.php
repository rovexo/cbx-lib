<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The form of a key, with what to know beside it. The forms of a personal key and of a server key use this part too.
 *
 * @var $this \Rovexo\CbxCore\Api\Views\Admin\ApiTokenView
 */
?>
<div class="cb-key-page">
	<div class="cb-key-main card card-body">
		<p class="cb-key-back"><a href="<?php echo hsc($this->getListUrl());?>"><span aria-hidden="true">‹</span> <?php echo hsc(KText::_('KEYS_TITLE', 'Keys'));?></a></p>
		<?php require(KPATH_DETAILS_TMPL);?>
	</div>
	<aside class="cb-key-notes">
		<?php foreach ($this->getNotes() as $heading => $paragraphs) { ?>
			<section class="card mb-3">
				<div class="card-body">
					<h2 class="h6"><?php echo hsc($heading);?></h2>
					<?php foreach ($paragraphs as $paragraph) { ?><p><?php echo hsc($paragraph);?></p><?php } ?>
				</div>
			</section>
		<?php } ?>
	</aside>
</div>
