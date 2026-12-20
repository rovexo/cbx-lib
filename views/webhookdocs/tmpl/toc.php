<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// "On this page": the sections and the events. A column beside the page on wide screens, above it on phones;
// open on both, and it folds.
?>
<nav class="cbx-webhook-docs-toc" aria-label="On this page">
	<details class="cbx-webhook-docs-toc-fold" open>
		<summary class="cbx-webhook-docs-toc-title">On this page</summary>
		<ol class="cbx-webhook-docs-toc-list">
			<li><a href="#answering">Answering a delivery</a></li>
			<li><a href="#headers">The headers</a></li>
			<li><a href="#signature">Check the signature</a></li>
			<li><a href="#payload">The body</a></li>
			<li><a href="#events">The events</a>
				<ol>
					<?php foreach ($this->events as $key => $event) { ?>
						<li><a href="#<?php echo hsc($this->eventAnchors[$key]);?>"><code><?php echo str_replace(array('.', '_'), array('.<wbr>', '_<wbr>'), hsc($key));?></code></a></li>
					<?php } ?>
				</ol>
			</li>
			<li><a href="#resources">The quote and the order</a></li>
			<li><a href="#api">With an API key</a></li>
		</ol>
	</details>
</nav>
