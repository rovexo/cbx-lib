<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The screens about keys, as tabs, with a sentence about the one that is open. Shared by all of them.
 *
 * @var $this \Rovexo\CbxCore\Api\Views\Admin\ApiTokensView
 */
$tabs = $this->getTabs();
?>
<div class="cb-keys-head">
	<?php if ($tabs) { ?>
		<nav aria-label="<?php echo hsc(KText::_('KEYS_TITLE', 'Keys'));?>">
			<ul class="nav nav-tabs cb-keys-tabs">
				<?php foreach ($tabs as $url => $tab) { ?>
					<li class="nav-item"><a class="nav-link<?php echo $tab['isCurrent'] ? ' active' : '';?>"<?php echo $tab['isCurrent'] ? ' aria-current="page"' : '';?> href="<?php echo hsc($url);?>"><?php echo hsc($tab['title']);?></a></li>
				<?php } ?>
			</ul>
		</nav>
	<?php } ?>
	<p class="cb-keys-intro"><?php echo hsc($this->getIntro());?></p>
</div>
