<?php
defined('CB_VALID_ENTRY') or die();
/**
 * All the store recorded of the event, for whoever sets up the tags.
 *
 * @var $this ConfigboxViewAdmintrackingevent
 */
?>
<details class="cb-tracking-raw">
	<summary><?php echo hsc(KText::_('TRACKING_RAW_TITLE', 'The full event'));?></summary>
	<pre><?php echo hsc($this->rawJson);?></pre>
</details>
