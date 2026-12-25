<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A row's detail as a short list ($this->queueDetail: objects with title, subtitle, meta, url, linkLabel) - the people
 * behind an approval kind, the certificates running out. A row without a url is a closing line ("and 3 more").
 *
 * Hooks: .cb-dash-queue-sublist, .cb-dash-queue-subitem.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
?>
<ul class="cb-dash-queue-sublist">
	<?php foreach ((array) $this->queueDetail as $row) { ?>
		<li class="cb-dash-queue-subitem">
			<span class="cb-dash-queue-subitem-text">
				<span class="cb-dash-queue-subitem-title"><?php echo hsc($row->title);?></span>
				<?php if ($row->subtitle !== '') { ?><span class="cb-dash-queue-subitem-sub"><?php echo hsc($row->subtitle);?></span><?php } ?>
			</span>
			<?php if ($row->meta !== '') { ?><span class="cb-dash-queue-subitem-meta"><?php echo hsc($row->meta);?></span><?php } ?>
			<?php if ($row->url !== '') { ?><a class="btn btn-sm btn-outline-primary cb-dash-queue-subitem-link" href="<?php echo hsc($row->url);?>"><?php echo hsc($row->linkLabel);?></a><?php } ?>
		</li>
	<?php } ?>
</ul>
