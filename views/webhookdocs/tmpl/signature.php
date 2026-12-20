<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// How a receiver proves a delivery comes from the shop, with two complete receivers.
?>
<section class="cbx-webhook-docs-section" id="signature" aria-labelledby="signature-title">
	<h2 id="signature-title">Check the signature</h2>
	<ol class="cbx-webhook-docs-steps">
		<li>Read the body <strong>raw</strong>, byte for byte as it arrived - before any JSON parsing, which would change it.</li>
		<li>Split <code>X-CBX-Signature</code> at the comma: <code>t</code> is the time (Unix seconds), <code>v1</code> the signature.</li>
		<li>Compute the HMAC-SHA256 of <code>&lt;t&gt;.&lt;raw body&gt;</code> - the time, a dot, the body - with your signing secret (<code>whsec_...</code>, shown once when the webhook was set up), in lowercase hex.</li>
		<li>Compare it with <code>v1</code> in constant time. Refuse the delivery when they differ, or when <code>t</code> is more than <?php echo (int) round($this->facts['signatureTolerance'] / 60);?> minutes off your clock.</li>
	</ol>
	<p>Two complete receivers that do this. Both read the secret from the environment variable <code>CBX_WEBHOOK_SECRET</code> and answer <code>401</code> to anything that does not check out.</p>
	<h3 class="cbx-webhook-docs-sample-title">PHP</h3>
	<pre class="cbx-webhook-docs-code" data-sample="php"><code><?php echo hsc($this->samples['php']);?></code></pre>
	<h3 class="cbx-webhook-docs-sample-title">Node.js</h3>
	<pre class="cbx-webhook-docs-code" data-sample="node"><code><?php echo hsc($this->samples['node']);?></code></pre>
</section>
