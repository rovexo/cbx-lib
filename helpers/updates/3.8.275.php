<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.275 - The default deal stages get their titles in the language packs added after 3.8.250.
 *
 *   3.8.250 seeded the four default stages of the deal pipeline (qualified, offer sent, negotiation, verbal
 *   agreement) with titles in the seven languages of the time. The thirteen packs that came later
 *   (pl, cs, ru, fi, da, nl, pt-PT, pt-BR, hu, sk, ro, tr, fr-CA) left those stages English for their
 *   visitors. 3.8.250 may already have run, so the titles are added here instead.
 *
 *   A stage gets a title in a language only when
 *     - it is one of the default stages (found by stage_key), and
 *     - its English title is still the one shipped (the store has not renamed it), and
 *     - it has no title in that language yet (the store's own title always wins).
 *
 * Idempotent: the conditions above, and INSERT IGNORE on the strings table's unique (type, key, language_tag).
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_deal_stage') == false) {
	return;
}

$defaults = array(
	'qualified' => array('en-GB' => 'Qualified',
		'pl-PL' => 'Zakwalifikowana', 'cs-CZ' => 'Kvalifikováno', 'ru-RU' => 'Квалифицирована', 'fi-FI' => 'Kvalifioitu',
		'da-DK' => 'Kvalificeret', 'nl-NL' => 'Gekwalificeerd', 'pt-PT' => 'Qualificado', 'pt-BR' => 'Qualificado',
		'hu-HU' => 'Minősített', 'sk-SK' => 'Kvalifikovaný', 'ro-RO' => 'Calificată', 'tr-TR' => 'Nitelikli', 'fr-CA' => 'Qualifié'),
	'offer_sent' => array('en-GB' => 'Offer sent',
		'pl-PL' => 'Oferta wysłana', 'cs-CZ' => 'Nabídka odeslána', 'ru-RU' => 'КП отправлено', 'fi-FI' => 'Tarjous lähetetty',
		'da-DK' => 'Tilbud sendt', 'nl-NL' => 'Offerte verstuurd', 'pt-PT' => 'Orçamento enviado', 'pt-BR' => 'Proposta enviada',
		'hu-HU' => 'Ajánlat elküldve', 'sk-SK' => 'Ponuka odoslaná', 'ro-RO' => 'Ofertă trimisă', 'tr-TR' => 'Teklif gönderildi', 'fr-CA' => 'Soumission envoyée'),
	'negotiation' => array('en-GB' => 'Negotiation',
		'pl-PL' => 'Negocjacje', 'cs-CZ' => 'Vyjednávání', 'ru-RU' => 'Переговоры', 'fi-FI' => 'Neuvottelu',
		'da-DK' => 'Forhandling', 'nl-NL' => 'Onderhandeling', 'pt-PT' => 'Negociação', 'pt-BR' => 'Negociação',
		'hu-HU' => 'Tárgyalás', 'sk-SK' => 'Rokovanie', 'ro-RO' => 'Negociere', 'tr-TR' => 'Pazarlık', 'fr-CA' => 'Négociation'),
	'verbal_agreement' => array('en-GB' => 'Verbal agreement',
		'pl-PL' => 'Ustne porozumienie', 'cs-CZ' => 'Ústní dohoda', 'ru-RU' => 'Устная договоренность', 'fi-FI' => 'Suullinen sopimus',
		'da-DK' => 'Mundtlig aftale', 'nl-NL' => 'Mondelinge overeenkomst', 'pt-PT' => 'Acordo verbal', 'pt-BR' => 'Acordo verbal',
		'hu-HU' => 'Szóbeli megállapodás', 'sk-SK' => 'Ústna dohoda', 'ro-RO' => 'Acord verbal', 'tr-TR' => 'Sözlü mutabakat', 'fr-CA' => 'Accord verbal'),
);

$added = 0;

foreach ($defaults as $stageKey => $titles) {

	$db->setPreparedQuery("SELECT `id` FROM `#__cbx_deal_stage` WHERE `stage_key` = :k", array('k' => $stageKey));
	$stageId = (int) $db->loadResult();
	if ($stageId === 0) {
		continue;
	}

	// Renamed by the store: its titles are its own business.
	$db->setPreparedQuery("SELECT `text` FROM `#__configbox_strings` WHERE `type` = 150 AND `key` = :id AND `language_tag` = 'en-GB'",
		array('id' => $stageId));
	$english = $db->loadResult();
	if ($english !== null && (string) $english !== $titles['en-GB']) {
		continue;
	}

	foreach ($titles as $tag => $title) {
		if ($tag === 'en-GB') {
			continue;
		}
		$db->setPreparedQuery("INSERT IGNORE INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`) VALUES (150, :id, :tag, :text)",
			array('id' => $stageId, 'tag' => $tag, 'text' => $title));
		$db->query();
		$added += (int) $db->getAffectedRows();
	}
}

KLog::log('3.8.275: default deal-stage titles added in the newer languages: '.$added.'.', 'info');
