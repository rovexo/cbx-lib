<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Languages;

/**
 * The words of the addresses of the partner area, the customer area and the Commerce checkout: per language,
 * the word a visitor reads in the address for each thing these pages know.
 *
 * This is the single source on every platform - Joomla's router, and the WordPress and Magento adapters, read
 * the word of a logical name (get()) and the logical name of a word (getKey()) here instead of keeping words of
 * their own.
 *
 * Keys of WORDS are the two-letter language code (the part of the tag before the dash, so de-AT and de-CH read
 * the German words). Keys of the rows are the logical names - they are the English words and at the same time
 * the values of the request parameters `tab` and `act`, so code never sees a translated word:
 *
 *   area, request                       the two pages' own word where no menu item leads to them
 *   invitation                          the page an invitation's link opens; its one further word is the
 *                                       link's token
 *   quotes, orders, customers, company  the tabs (`tab`)
 *   customer-area, company-request      the same two words for the customer area and its request page
 *   approvals, addresses                the customer area's further tabs
 *   edit                                an address of the customer area being changed
 *   savedcarts                          the tab "Saved carts" of both areas
 *   new, pdf, customer-pdf              what a visible link can ask for (`act`)
 *   checkout, checkout-or-quote,        the steps of the Commerce checkout:
 *   payment, quote, request-quote,      /cart/checkout-or-quote, /checkout/payment/9, /checkout/quote/7,
 *   quote-requested                     /cart/request-quote, /cart/quote-requested/9 (classic quote request)
 *
 * Rules:
 *  - English is the base and stays as it is. A language without a row, and a word missing in a row, fall back
 *    to English.
 *  - Building always writes the word of the link's language; reading accepts that word AND the English one in
 *    every language, so old links and bookmarks keep working.
 *  - Words are lowercase ASCII letters and dashes (no diacritics), unique within a language, and none may be an
 *    English word with another meaning.
 *  - A row is keyed by the language code (de), or by the full lowercase tag (pt-pt) where one language has
 *    country variants with different words; the full tag is looked up first. A full-tag row may hold only the
 *    words that differ (fr-ca: soumissions) - the rest come from the language code's row (fr), then English.
 *    Reading also accepts the code row's word, so a link written before the variant got its own word keeps
 *    working.
 *  - Form targets that are only ever posted to (apply, save, accept, prices, approval, details) are not in the
 *    map: no visitor reads them in a link, so they stay English everywhere.
 *
 * A store replaces this class to change a word (see the customization guide on service classes).
 */
class AddressWords
{
    /** The English word that stands for the partner area in an address when no menu item leads to it */
    public const AREA = 'partner-area';

    /** The same for the page a sales partner account is requested on */
    public const REQUEST = 'partner-account-request';

    /** @var array<string, array<string, string>> Language code or full lowercase tag => logical name => word */
    public const WORDS = [
        'en' => ['area' => self::AREA, 'request' => self::REQUEST, 'invitation' => 'invitation', 'quotes' => 'quotes', 'orders' => 'orders', 'customers' => 'customers', 'company' => 'company', 'new' => 'new', 'pdf' => 'pdf', 'customer-pdf' => 'customer-pdf', 'activity' => 'activity', 'customer-area' => 'customer-area', 'company-request' => 'company-account-request', 'approvals' => 'approvals', 'addresses' => 'addresses', 'edit' => 'edit', 'agents' => 'ai-agents', 'security' => 'security', 'checkout' => 'checkout', 'checkout-or-quote' => 'checkout-or-quote', 'payment' => 'payment', 'quote' => 'quote', 'request-quote' => 'request-quote', 'quote-requested' => 'quote-requested', 'save' => 'save', 'savedcarts' => 'saved-carts'],
        'cs' => ['area' => 'partnerska-zona', 'request' => 'stante-se-partnerem', 'invitation' => 'pozvanka', 'quotes' => 'nabidky', 'orders' => 'objednavky', 'customers' => 'zakaznici', 'company' => 'firma', 'new' => 'nova', 'customer-pdf' => 'pdf-zakaznika', 'activity' => 'aktivita', 'customer-area' => 'zakaznicka-zona', 'company-request' => 'zadost-o-firemni-ucet', 'approvals' => 'schvalovani', 'addresses' => 'adresy', 'edit' => 'upravit', 'agents' => 'ai-agenti', 'security' => 'zabezpeceni-uctu', 'checkout' => 'pokladna', 'checkout-or-quote' => 'pokladna-nebo-nabidka', 'payment' => 'platba', 'quote' => 'nabidka', 'request-quote' => 'zadost-o-nabidku', 'quote-requested' => 'nabidka-vyzadana', 'save' => 'ulozit', 'savedcarts' => 'ulozene-kosiky'],
        'da' => ['area' => 'partneromraade', 'request' => 'bliv-partner', 'invitation' => 'invitation', 'quotes' => 'tilbud', 'orders' => 'ordrer', 'customers' => 'kunder', 'company' => 'virksomhed', 'new' => 'ny', 'customer-pdf' => 'kunde-pdf', 'activity' => 'aktivitet', 'customer-area' => 'kundeomraade', 'company-request' => 'anmod-om-virksomhedskonto', 'approvals' => 'godkendelser', 'addresses' => 'adresser', 'edit' => 'rediger', 'agents' => 'ai-agenter', 'security' => 'kontosikkerhed', 'checkout' => 'kasse', 'checkout-or-quote' => 'kasse-eller-tilbud', 'payment' => 'betaling', 'quote' => 'tilbuddet', 'request-quote' => 'anmod-om-tilbud', 'quote-requested' => 'tilbud-anmodet', 'save' => 'gem', 'savedcarts' => 'gemte-kurve'],
        'de' => ['area' => 'partnerbereich', 'request' => 'partner-werden', 'invitation' => 'einladung', 'quotes' => 'angebote', 'orders' => 'auftraege', 'customers' => 'kunden', 'company' => 'firma', 'new' => 'neu', 'customer-pdf' => 'kunden-pdf', 'activity' => 'aktivitaet', 'customer-area' => 'kundenbereich', 'company-request' => 'firmenkonto-anfragen', 'approvals' => 'freigaben', 'addresses' => 'adressen', 'edit' => 'bearbeiten', 'agents' => 'ki-agenten', 'security' => 'kontosicherheit', 'checkout' => 'kasse', 'checkout-or-quote' => 'kasse-oder-angebot', 'payment' => 'zahlung', 'quote' => 'angebot', 'request-quote' => 'angebot-anfragen', 'quote-requested' => 'angebot-angefragt', 'save' => 'speichern', 'savedcarts' => 'gespeicherte-warenkoerbe'],
        'fr' => ['area' => 'espace-partenaire', 'request' => 'devenir-partenaire', 'quotes' => 'devis', 'orders' => 'commandes', 'customers' => 'clients', 'company' => 'societe', 'new' => 'nouveau', 'customer-pdf' => 'pdf-client', 'activity' => 'activite', 'customer-area' => 'espace-client', 'company-request' => 'demande-compte-societe', 'approvals' => 'validations', 'addresses' => 'adresses', 'edit' => 'modifier', 'agents' => 'agents-ia', 'security' => 'securite-du-compte', 'checkout' => 'caisse', 'checkout-or-quote' => 'caisse-ou-devis', 'payment' => 'paiement', 'quote' => 'offre', 'request-quote' => 'demander-un-devis', 'quote-requested' => 'devis-demande', 'save' => 'enregistrer', 'savedcarts' => 'paniers-enregistres'],
        'fr-ca' => ['quotes' => 'soumissions', 'checkout-or-quote' => 'caisse-ou-soumission', 'quote' => 'soumission', 'request-quote' => 'demander-une-soumission', 'quote-requested' => 'soumission-demandee'],
        'es' => ['area' => 'area-de-socios', 'request' => 'hacerse-socio', 'invitation' => 'invitacion', 'quotes' => 'presupuestos', 'orders' => 'pedidos', 'customers' => 'clientes', 'company' => 'empresa', 'new' => 'nuevo', 'customer-pdf' => 'pdf-cliente', 'activity' => 'actividad', 'customer-area' => 'area-de-clientes', 'company-request' => 'solicitar-cuenta-de-empresa', 'approvals' => 'aprobaciones', 'addresses' => 'direcciones', 'edit' => 'editar', 'agents' => 'agentes-ia', 'security' => 'seguridad-de-la-cuenta', 'checkout' => 'finalizar-compra', 'checkout-or-quote' => 'compra-o-presupuesto', 'payment' => 'pago', 'quote' => 'presupuesto', 'request-quote' => 'solicitar-presupuesto', 'quote-requested' => 'presupuesto-solicitado', 'save' => 'guardar', 'savedcarts' => 'carritos-guardados'],
        'fi' => ['area' => 'kumppaniportaali', 'request' => 'ryhdy-kumppaniksi', 'invitation' => 'kutsu', 'quotes' => 'tarjoukset', 'orders' => 'tilaukset', 'customers' => 'asiakkaat', 'company' => 'yritys', 'new' => 'uusi', 'customer-pdf' => 'asiakas-pdf', 'activity' => 'tapahtumat', 'customer-area' => 'asiakasportaali', 'company-request' => 'yritystilin-hakemus', 'approvals' => 'hyvaksynnat', 'addresses' => 'osoitteet', 'edit' => 'muokkaa', 'agents' => 'tekoalyagentit', 'security' => 'tilin-suojaus', 'checkout' => 'kassa', 'checkout-or-quote' => 'kassa-tai-tarjous', 'payment' => 'maksu', 'quote' => 'tarjous', 'request-quote' => 'pyyda-tarjous', 'quote-requested' => 'tarjous-pyydetty', 'save' => 'tallenna', 'savedcarts' => 'tallennetut-ostoskorit'],
        'hu' => ['area' => 'partnerportal', 'request' => 'legyen-partnerunk', 'invitation' => 'meghivo', 'quotes' => 'arajanlatok', 'orders' => 'rendelesek', 'customers' => 'ugyfelek', 'company' => 'ceg', 'new' => 'uj', 'customer-pdf' => 'ugyfel-pdf', 'activity' => 'tevekenyseg', 'customer-area' => 'ugyfelportal', 'company-request' => 'ceges-fiok-igenylese', 'approvals' => 'jovahagyasok', 'addresses' => 'cimek', 'edit' => 'szerkesztes', 'agents' => 'ai-ugynokok', 'security' => 'fiokbiztonsag', 'checkout' => 'penztar', 'checkout-or-quote' => 'penztar-vagy-arajanlat', 'payment' => 'fizetes', 'quote' => 'arajanlat', 'request-quote' => 'arajanlat-kerese', 'quote-requested' => 'arajanlat-elkuldve', 'save' => 'mentes', 'savedcarts' => 'mentett-kosarak'],
        'it' => ['area' => 'area-partner', 'request' => 'diventa-partner', 'invitation' => 'invito', 'quotes' => 'preventivi', 'orders' => 'ordini', 'customers' => 'clienti', 'company' => 'azienda', 'new' => 'nuovo', 'customer-pdf' => 'pdf-cliente', 'activity' => 'attivita', 'customer-area' => 'area-clienti', 'company-request' => 'richiesta-conto-aziendale', 'approvals' => 'approvazioni', 'addresses' => 'indirizzi', 'edit' => 'modifica', 'agents' => 'agenti-ia', 'security' => 'sicurezza-account', 'checkout' => 'cassa', 'checkout-or-quote' => 'cassa-o-preventivo', 'payment' => 'pagamento', 'quote' => 'preventivo', 'request-quote' => 'richiedi-preventivo', 'quote-requested' => 'preventivo-richiesto', 'save' => 'salva', 'savedcarts' => 'carrelli-salvati'],
        'nb' => ['area' => 'partneromrade', 'request' => 'bli-partner', 'invitation' => 'invitasjon', 'quotes' => 'tilbud', 'orders' => 'ordrer', 'customers' => 'kunder', 'company' => 'firma', 'new' => 'ny', 'customer-pdf' => 'kunde-pdf', 'activity' => 'aktivitet', 'customer-area' => 'kundeomrade', 'company-request' => 'be-om-firmakonto', 'approvals' => 'godkjenninger', 'addresses' => 'adresser', 'edit' => 'endre', 'agents' => 'ki-agenter', 'security' => 'kontosikkerhet', 'checkout' => 'kasse', 'checkout-or-quote' => 'kasse-eller-tilbud', 'payment' => 'betaling', 'quote' => 'tilbudet', 'request-quote' => 'be-om-tilbud', 'quote-requested' => 'tilbud-forespurt', 'save' => 'lagre', 'savedcarts' => 'lagrede-handlekurver'],
        'nl' => ['area' => 'partneromgeving', 'request' => 'partner-worden', 'invitation' => 'uitnodiging', 'quotes' => 'offertes', 'orders' => 'bestellingen', 'customers' => 'klanten', 'company' => 'bedrijf', 'new' => 'nieuw', 'customer-pdf' => 'klant-pdf', 'activity' => 'activiteit', 'customer-area' => 'klantomgeving', 'company-request' => 'bedrijfsaccount-aanvragen', 'approvals' => 'goedkeuringen', 'addresses' => 'adressen', 'edit' => 'bewerken', 'agents' => 'ai-agents', 'security' => 'accountbeveiliging', 'checkout' => 'afrekenen', 'checkout-or-quote' => 'afrekenen-of-offerte', 'payment' => 'betaling', 'quote' => 'offerte', 'request-quote' => 'offerte-aanvragen', 'quote-requested' => 'offerte-aangevraagd', 'save' => 'opslaan', 'savedcarts' => 'opgeslagen-winkelwagens'],
        'pl' => ['area' => 'strefa-partnera', 'request' => 'zostan-partnerem', 'invitation' => 'zaproszenie', 'quotes' => 'oferty', 'orders' => 'zamowienia', 'customers' => 'klienci', 'company' => 'firma', 'new' => 'nowy', 'customer-pdf' => 'pdf-klienta', 'activity' => 'aktywnosc', 'customer-area' => 'strefa-klienta', 'company-request' => 'wniosek-o-konto-firmowe', 'approvals' => 'zatwierdzenia', 'addresses' => 'adresy', 'edit' => 'edytuj', 'agents' => 'agenci-ai', 'security' => 'bezpieczenstwo-konta', 'checkout' => 'kasa', 'checkout-or-quote' => 'kasa-lub-oferta', 'payment' => 'platnosc', 'quote' => 'oferta', 'request-quote' => 'zapytanie-ofertowe', 'quote-requested' => 'zapytanie-wyslane', 'save' => 'zapisz', 'savedcarts' => 'zapisane-koszyki'],
        'pt-br' => ['area' => 'area-do-parceiro', 'request' => 'seja-parceiro', 'invitation' => 'convite', 'quotes' => 'orcamentos', 'orders' => 'pedidos', 'customers' => 'clientes', 'company' => 'empresa', 'new' => 'novo', 'customer-pdf' => 'pdf-cliente', 'activity' => 'atividade', 'customer-area' => 'area-do-cliente', 'company-request' => 'solicitar-conta-empresarial', 'approvals' => 'aprovacoes', 'addresses' => 'enderecos', 'edit' => 'editar', 'agents' => 'agentes-ia', 'security' => 'seguranca-da-conta', 'checkout' => 'finalizar-compra', 'checkout-or-quote' => 'compra-ou-orcamento', 'payment' => 'pagamento', 'quote' => 'orcamento', 'request-quote' => 'solicitar-orcamento', 'quote-requested' => 'orcamento-solicitado', 'save' => 'salvar', 'savedcarts' => 'carrinhos-salvos'],
        'pt-pt' => ['area' => 'area-de-parceiro', 'request' => 'tornar-se-parceiro', 'invitation' => 'convite', 'quotes' => 'orcamentos', 'orders' => 'encomendas', 'customers' => 'clientes', 'company' => 'empresa', 'new' => 'novo', 'customer-pdf' => 'pdf-cliente', 'activity' => 'atividade', 'customer-area' => 'area-de-cliente', 'company-request' => 'pedir-conta-empresarial', 'approvals' => 'aprovacoes', 'addresses' => 'moradas', 'edit' => 'editar', 'agents' => 'agentes-ia', 'security' => 'seguranca-da-conta', 'checkout' => 'finalizar-compra', 'checkout-or-quote' => 'compra-ou-orcamento', 'payment' => 'pagamento', 'quote' => 'orcamento', 'request-quote' => 'pedir-orcamento', 'quote-requested' => 'orcamento-pedido', 'save' => 'guardar', 'savedcarts' => 'carrinhos-guardados'],
        'ro' => ['area' => 'portal-partener', 'request' => 'devino-partener', 'invitation' => 'invitatie', 'quotes' => 'oferte', 'orders' => 'comenzi', 'customers' => 'clienti', 'company' => 'companie', 'new' => 'nou', 'customer-pdf' => 'pdf-client', 'activity' => 'activitate', 'customer-area' => 'cont-client', 'company-request' => 'solicitare-cont-companie', 'approvals' => 'aprobari', 'addresses' => 'adrese', 'edit' => 'editare', 'agents' => 'agenti-ai', 'security' => 'securitate-cont', 'checkout' => 'finalizare-comanda', 'checkout-or-quote' => 'comanda-sau-oferta', 'payment' => 'plata', 'quote' => 'oferta', 'request-quote' => 'cere-oferta', 'quote-requested' => 'oferta-ceruta', 'save' => 'salveaza', 'savedcarts' => 'cosuri-salvate'],
        'ru' => ['area' => 'kabinet-partnera', 'request' => 'stat-partnerom', 'invitation' => 'priglashenie', 'quotes' => 'predlozheniya', 'orders' => 'zakazy', 'customers' => 'klienty', 'company' => 'kompaniya', 'new' => 'novyi', 'customer-pdf' => 'pdf-klienta', 'activity' => 'aktivnost', 'customer-area' => 'lichnyi-kabinet', 'company-request' => 'zapros-akkaunta-kompanii', 'approvals' => 'soglasovaniya', 'addresses' => 'adresa', 'edit' => 'izmenit', 'agents' => 'ii-agenty', 'security' => 'bezopasnost', 'checkout' => 'oformlenie-zakaza', 'checkout-or-quote' => 'zakaz-ili-predlozhenie', 'payment' => 'oplata', 'quote' => 'predlozhenie', 'request-quote' => 'zaprosit-predlozhenie', 'quote-requested' => 'zapros-otpravlen', 'save' => 'sokhranit', 'savedcarts' => 'sokhranennye-korziny'],
        'sk' => ['area' => 'partnerska-zona', 'request' => 'stat-sa-partnerom', 'invitation' => 'pozvanka', 'quotes' => 'cenove-ponuky', 'orders' => 'objednavky', 'customers' => 'zakaznici', 'company' => 'firma', 'new' => 'novy', 'customer-pdf' => 'pdf-zakaznika', 'activity' => 'aktivita', 'customer-area' => 'zakaznicka-zona', 'company-request' => 'ziadost-o-firemny-ucet', 'approvals' => 'schvalenia', 'addresses' => 'adresy', 'edit' => 'upravit', 'agents' => 'ai-agenti', 'security' => 'zabezpecenie-uctu', 'checkout' => 'pokladna', 'checkout-or-quote' => 'pokladna-alebo-ponuka', 'payment' => 'platba', 'quote' => 'cenova-ponuka', 'request-quote' => 'ziadost-o-ponuku', 'quote-requested' => 'ponuka-vyziadana', 'save' => 'ulozit', 'savedcarts' => 'ulozene-kosiky'],
        'sv' => ['area' => 'partneromrade', 'request' => 'bli-partner', 'invitation' => 'inbjudan', 'quotes' => 'offerter', 'orders' => 'order', 'customers' => 'kunder', 'company' => 'foretag', 'new' => 'ny', 'customer-pdf' => 'kund-pdf', 'activity' => 'aktivitet', 'customer-area' => 'kundomrade', 'company-request' => 'ansok-om-foretagskonto', 'approvals' => 'godkannanden', 'addresses' => 'adresser', 'edit' => 'andra', 'agents' => 'ai-agenter', 'security' => 'kontosakerhet', 'checkout' => 'kassa', 'checkout-or-quote' => 'kassa-eller-offert', 'payment' => 'betalning', 'quote' => 'offert', 'request-quote' => 'begar-offert', 'quote-requested' => 'offert-begard', 'save' => 'spara', 'savedcarts' => 'sparade-varukorgar'],
        'tr' => ['area' => 'is-ortagi-paneli', 'request' => 'is-ortagi-ol', 'invitation' => 'davet', 'quotes' => 'teklifler', 'orders' => 'siparisler', 'customers' => 'musteriler', 'company' => 'firma', 'new' => 'yeni', 'customer-pdf' => 'musteri-pdf', 'activity' => 'etkinlik', 'customer-area' => 'musteri-paneli', 'company-request' => 'firma-hesabi-talebi', 'approvals' => 'onaylar', 'addresses' => 'adresler', 'edit' => 'duzenle', 'agents' => 'yapay-zeka-ajanlari', 'security' => 'hesap-guvenligi', 'checkout' => 'siparisi-tamamla', 'checkout-or-quote' => 'siparis-veya-teklif', 'payment' => 'odeme', 'quote' => 'teklif', 'request-quote' => 'teklif-iste', 'quote-requested' => 'teklif-istendi', 'save' => 'kaydet', 'savedcarts' => 'kayitli-sepetler'],
    ];

    /** @var array<string, array<string, string>> Lowercase tag => the complete words of that language, once asked for */
    protected array $complete = [];

    public function __construct(protected Languages $languages)
    {
    }

    /**
     * @param string $languageTag A language tag (de-DE) or code (de); '' for the current language
     * @return array<string, string> The address words of that language, logical name => word. Complete: what
     *                               the language does not name is the English word.
     */
    #[LegacyName('ConfigboxCommerce2Partner::getPathWords')]
    public function getAll(string $languageTag = ''): array
    {
        $tag = $this->toTag($languageTag);

        return $this->complete[$tag] ??= $this->build($tag);
    }

    /**
     * For building an address: the word a language uses for one of the logical names.
     *
     * @param string $key A logical name (see WORDS): quotes, orders, customers, new, pdf ...
     * @param string $languageTag A language tag or code; '' for the current language
     * @return string The word; $key itself for a name the map does not know (apply, save, accept ...)
     */
    #[LegacyName('ConfigboxCommerce2Partner::getPathWord')]
    public function get(string $key, string $languageTag = ''): string
    {
        $tag = $this->toTag($languageTag);

        return ($this->complete[$tag] ??= $this->build($tag))[$key] ?? $key;
    }

    /**
     * For reading an address: the logical name a word of it stands for. The language's own word and the
     * English word are both understood (old links keep working).
     *
     * @param string $word A word of the address
     * @param string $languageTag A language tag or code; '' for the current language
     * @return string The logical name; $word itself for a word the map does not know (a number, a form target)
     */
    #[LegacyName('ConfigboxCommerce2Partner::getPathKey')]
    public function getKey(string $word, string $languageTag = ''): string
    {
        $key = \array_search($word, $this->getAll($languageTag), true);

        foreach ($this->getFallbacks($languageTag) as $words) {
            if ($key !== false) {
                break;
            }
            $key = \array_search($word, $words, true);
        }

        return ($key === false) ? $word : (string) $key;
    }

    /**
     * For reading the FIRST word of an address: whether it is the word of a logical name - the language's own
     * or the English one. Unlike getKey() it does not let an unknown word through, so the logical name itself
     * (/request, /area) is not an address unless it is also the word.
     *
     * @param string $word A word of the address
     * @param string $key A logical name (see WORDS)
     * @param string $languageTag A language tag or code; '' for the current language
     */
    #[LegacyName('ConfigboxCommerce2Partner::isPathWord')]
    public function isWord(string $word, string $key, string $languageTag = ''): bool
    {
        if ($word === '') {
            return false;
        }

        if ($word === $this->get($key, $languageTag)) {
            return true;
        }

        foreach ($this->getFallbacks($languageTag) as $words) {
            if (($words[$key] ?? null) === $word) {
                return true;
            }
        }

        // English as get() spells it: a word missing in the English row is the logical name
        return $word === $this->get($key, 'en');
    }

    /**
     * For reading an address: the words besides the language's own that still lead to the same place - the
     * language code's row under a full-tag row (fr for fr-CA), then English.
     *
     * @return list<array<string, string>> Word lists, logical name => word, in the order they are tried
     */
    protected function getFallbacks(string $languageTag): array
    {
        $tag = $this->toTag($languageTag);
        $code = \substr($tag, 0, 2);

        $lists = [];

        if ($tag !== $code && isset(static::WORDS[$tag], static::WORDS[$code])) {
            $lists[] = static::WORDS[$code];
        }

        $lists[] = static::WORDS['en'];

        return $lists;
    }

    /**
     * @return string The tag in small letters; the current language's for ''
     */
    protected function toTag(string $languageTag): string
    {
        return \strtolower(($languageTag === '') ? $this->languages->getLanguageTag() : $languageTag);
    }

    /**
     * @param string $tag A language tag or code in small letters
     * @return array<string, string> The words of the full tag's row, then the code's, then English
     */
    protected function build(string $tag): array
    {
        $code = \substr($tag, 0, 2);

        // A language written differently per country (pt-PT, pt-BR, fr-CA) has a row under its full tag; it
        // may name only the words that differ from the language code's row
        $words = ($tag !== $code) ? (static::WORDS[$tag] ?? []) : [];
        $words += static::WORDS[$code] ?? [];

        return $words + static::WORDS['en'];
    }
}
