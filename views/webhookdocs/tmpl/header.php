<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// The head of the reference: whose it is, what it is, and the files and pages that go with it.
?>
<header class="cbx-api-docs-head cbx-webhook-docs-head">
	<div class="cbx-api-docs-inner">
		<?php if ($this->logoUrl !== '' || $this->storeName !== '') { ?>
			<div class="cbx-api-docs-brand">
				<?php if ($this->logoUrl !== '') { ?><img class="cbx-api-docs-logo" src="<?php echo hsc($this->logoUrl);?>" alt="<?php echo hsc($this->storeName);?>"><?php } ?>
				<?php if ($this->storeName !== '' && $this->logoUrl === '') { ?><span class="cbx-api-docs-store"><?php echo hsc($this->storeName);?></span><?php } ?>
				<span class="cbx-api-docs-kicker">Developer documentation</span>
			</div>
		<?php } ?>
		<div class="cbx-api-docs-titlerow">
			<h1 class="cbx-api-docs-title">Webhooks for customers and sales partners</h1>
			<span class="cbx-api-docs-badge">Version <?php echo hsc($this->document['info']['version']);?></span>
			<span class="cbx-api-docs-badge cbx-api-docs-badge-soft">OpenAPI 3.1</span>
		</div>
		<p class="cbx-api-docs-lead">
			A webhook set up in a customer account or a sales partner's account tells your software at once when a quote or
			an order changes<?php echo ($this->storeName !== '') ? ' at '.hsc($this->storeName) : '';?>. This page says what each delivery
			holds, field by field, and what your receiver answers. Every delivery carries the document exactly as the account
			sees it - nothing more.
		</p>
		<div class="cbx-api-docs-cards cbx-webhook-docs-cards">
			<section class="cbx-api-docs-card">
				<h2>In short</h2>
				<ul class="cbx-webhook-docs-short">
					<li>A signed <code>POST</code> with JSON.</li>
					<li>Answer any <code>2xx</code> within <?php echo (int) $this->facts['timeout'];?> seconds.</li>
					<li>Retried <?php echo count($this->facts['retries']);?> times, then given up.</li>
					<li>Handle each <code>id</code> once.</li>
				</ul>
			</section>
			<section class="cbx-api-docs-card">
				<h2>Set up and manage</h2>
				<p>In the account: tab <strong>AI agents</strong>, panel <strong>Webhooks</strong>. Or with an API key from the account, at <a href="#api">/my/webhooks</a>.</p>
				<p><a class="cbx-webhook-docs-guide" href="<?php echo hsc($this->guideUrl);?>" target="_blank" rel="noopener">The guide for the people who set them up</a></p>
			</section>
			<section class="cbx-api-docs-card cbx-api-docs-card-files">
				<h2>Import into your tools</h2>
				<ul class="cbx-api-docs-files">
					<li><a class="cbx-api-docs-file cbx-webhook-docs-openapi" href="<?php echo hsc($this->documentUrl);?>" target="_blank" rel="noopener">
						<span class="cbx-api-docs-file-name">OpenAPI description</span>
						<span class="cbx-api-docs-file-note">These webhooks and the /my endpoints, for a client generator or a validator</span></a></li>
					<li><a class="cbx-api-docs-file cbx-webhook-docs-api" href="<?php echo hsc($this->apiDocsUrl);?>" target="_blank" rel="noopener">
						<span class="cbx-api-docs-file-name">The whole API reference</span>
						<span class="cbx-api-docs-file-note">Every endpoint of this shop, to try out with a key</span></a></li>
				</ul>
			</section>
		</div>
	</div>
</header>
