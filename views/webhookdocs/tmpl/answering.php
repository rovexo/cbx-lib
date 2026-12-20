<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWebhookdocs */
// What the receiver answers and what the shop does with it. The numbers come from the sender ($this->facts).
$facts = $this->facts;
$retries = $facts['retries'];
$lastRetry = array_pop($retries);
?>
<section class="cbx-webhook-docs-section" id="answering" aria-labelledby="answering-title">
	<h2 id="answering-title">Answering a delivery</h2>
	<dl class="cbx-webhook-docs-facts">
		<dt>What counts as taken</dt>
		<dd>Any status from <code>200</code> to <code>299</code>, within <?php echo (int) $facts['timeout'];?> seconds of the request (the connection must stand within <?php echo (int) $facts['connectTimeout'];?>). Store the event and answer; do the slow work afterwards.</dd>

		<dt>The body of your answer</dt>
		<dd>Not read: it does not change the outcome. The shop keeps its first 500 characters with the delivery and shows them when a test fails, so a short reason helps there. Never put data in it.</dd>

		<dt>Redirects</dt>
		<dd>Not followed. A <code>301</code>, <code>302</code>, <code>307</code> or <code>308</code> is a failed attempt: give the webhook the final address.</dd>

		<dt>What counts as failed</dt>
		<dd>Any other status, no answer within <?php echo (int) $facts['timeout'];?> seconds, no connection, a certificate that does not check out (it is always verified), and an address that is no longer on the public internet - the shop checks it before every attempt.</dd>

		<dt>Retries</dt>
		<dd>A failed delivery is tried again after <?php echo hsc(implode(', ', $retries));?> and <?php echo hsc($lastRetry);?>, each counted from the attempt before - <?php echo (int) $facts['attempts'];?> attempts in all. These are the earliest times: the shop sends in its regular delivery run. After the last one the delivery is given up (<code>dead</code> in the delivery log) and not sent again.</dd>

		<dt>The pause</dt>
		<dd>After <?php echo (int) $facts['pauseAfter'];?> failed attempts in a row - of any deliveries of the webhook - the shop pauses it and e-mails the person it belongs to. A failed test event counts, but never pauses by itself. The person can also pause a webhook, and so can the shop. While a webhook is paused nothing is sent to it, but <strong>its events are kept</strong>: when it is switched on again they go out, oldest first. A delivery that could not go out within <?php echo (int) $facts['holdDays'];?> days of its event - because the webhook stayed paused, or kept failing - is dropped: the delivery log shows it as <code>expired</code>, and it is not sent. Read the current state through the API to catch up on those. A webhook the shop paused can be switched on by the shop only.</dd>

		<dt>The same delivery again</dt>
		<dd>The body's <code>id</code> is the same on every retry of an event, and in each of your webhooks that gets the event. You can receive a delivery again although you took it - when your answer came too late or got lost. Store the ids you handled and skip a known one. <code>X-CBX-Delivery</code> names the delivery to one webhook.</dd>

		<dt>Order of arrival</dt>
		<dd>Not promised. Deliveries go out oldest first, but a retry comes after newer events, and each body holds the document as it was when its event happened. After a pause the kept events go out oldest first. Tell old from new by <code>occurredAt</code> and <code>resource.updatedAt</code>, and <a href="#api">read the current state</a> when the order matters.</dd>

		<dt>When it arrives</dt>
		<dd>The shop records the event at once and sends it in its delivery run, usually within a minute or two (shops run it every minute). Your orders never wait for your receiver. The test event goes out at once.</dd>

		<dt>Where it may go</dt>
		<dd>Only to an <code>https://</code> address on the public internet - never to a local network, a private range or the shop's own server. Up to <?php echo (int) $facts['max'];?> webhooks per person in this shop.</dd>
	</dl>
</section>
