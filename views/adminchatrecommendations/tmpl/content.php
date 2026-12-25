<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The tabs and the open one's part. The query of the address stands on it, so that the list can be asked for
 * again as it is shown (listAjax).
 */
$query = $this->getFilterQuery() + array(
	'filter_source' => ($this->source === ConfigboxAgentJournalHelper::SOURCE_BOTH) ? '' : $this->source,
	'days' => ($this->section === 'demand') ? (string) (int) $this->demand['days'] : '',
);
?>
<nav class="cbr-tabs" aria-label="<?php echo hsc($this->pageTitle ?: $this->getPageTitle());?>" data-cbr-query="<?php echo hsc(json_encode((object) $query));?>">
	<?php foreach ($this->tabs as $key => $tab) { ?>
		<a class="cbr-tab<?php echo ($key === $this->section) ? ' cbr-tab--active' : '';?>" href="<?php echo hsc($tab['url']);?>" data-cbr-tab="<?php echo hsc($key);?>"<?php echo ($key === $this->section) ? ' aria-current="page"' : '';?>>
			<?php echo hsc($tab['label']);?>
			<?php if ($tab['count'] !== null) { ?><span class="cbr-tab-count"><?php echo (int) $tab['count'];?></span><?php } ?>
		</a>
	<?php } ?>
</nav>

<div class="cbr-section" data-cbr-section="<?php echo hsc($this->section);?>">
	<?php $this->renderView($this->tabs[$this->section]['template']);?>
</div>
