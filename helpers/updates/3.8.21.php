<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Per-product advice for AI assistants.
 *
 * A configurator's questions and rules describe WHAT is possible; they do not describe what a
 * salesperson knows - which question really decides the rest, a sensible order to ask in, a
 * constraint the rules cannot express, the words a customer is likely to use for a thing. An
 * assistant configuring the product has to infer all of that, and it infers some of it wrongly.
 *
 * This is where a store writes it down, per product, in its own words. Deliberately free text and
 * deliberately optional: the alternative was deriving guidance from the rule graph, which would mean
 * the product guessing at intent - and being confidently wrong for every product whose rules are
 * shaped differently than assumed. A human who knows the product writes one paragraph instead.
 *
 * Never shown to customers - it is addressed to the machine.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'ai_agent_advice') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_products` ADD `ai_agent_advice` TEXT NULL DEFAULT NULL");
	$db->query();
}
