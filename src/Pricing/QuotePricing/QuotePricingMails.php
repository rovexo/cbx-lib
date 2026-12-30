<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use Commerce2QuoteService;
use ConfigboxMailHelper;
use KenedoNotFoundException;
use KenedoPlatform;
use KenedoTimeHelper;
use KenedoView;
use KText;
use Rovexo\CbxCore\Access\Website\StaffPage;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Commerce\DocumentLinks;

/**
 * Writes the e-mails about a quote: to the people who price it ("waits for your prices"), and to the person who
 * asked ("has its prices", "declined", "please make a few changes").
 *
 * A mail is composed in the language and time zone that are set when it is asked for
 * (ConfigboxApprovalRecipients::notify() sets the recipient's). Its HTML comes from the view commerce2quotemail -
 * a template per mail, overridable - in the store's e-mail frame; the text says the same, plain.
 *
 * A mail is the array ConfigboxMailHelper takes: kind, quoteId, subject, html (the whole framed mail), text.
 * Nothing is sent here (QuotePricingNotifications).
 *
 * @see docs/technical/com_configbox_emails.md
 */
class QuotePricingMails
{
    /** The mails about a quote: to the people who price it, and to the person who asked */
    public const MAIL_REQUESTED = 'requested';
    public const MAIL_RELEASED = 'released';
    public const MAIL_DECLINED = 'declined';
    public const MAIL_RETURNED = 'returned';

    /** What a template may read and a mail may leave out: property of ConfigboxViewCommerce2Quotemail => its empty value */
    protected const VIEW_DEFAULTS = ['intro' => '', 'facts' => [], 'lines' => [], 'storeMessage' => '', 'nextText' => '', 'footer' => ''];

    public function __construct(
        protected QuotePricingDetails $details,
        protected QuotePricingLinks $links,
        protected DocumentLinks $documentLinks,
        protected StaffPage $staffPage
    ) {
    }

    /**
     * The mail about a quote request, for one person - in the language and time zone notify() set.
     *
     * @param object $recipient As QuotePricingRecipients gives them
     * @return array{kind: string, quoteId: int, subject: string, html: string, text: string}
     * @throws KenedoNotFoundException for a quote that is not there
     */
    #[LegacyName('ConfigboxQuotePricing::composeRequestMail')]
    public function composeRequest(int $quoteId, object $recipient): array
    {
        $detail = $this->details->getDetail($quoteId);

        if ($detail === null) {
            throw new KenedoNotFoundException('There is no quote with ID ' . $quoteId . '.');
        }

        $quote = $detail['quote'];
        $number = (new Row(\get_object_vars($quote)))->string('quote_number');
        $url = $this->links->getStorefrontUrl($this->links->getPageLink($quoteId));

        // An admin user of a back office with accounts of its own (Magento) prices in the back office's quote screen
        $platform = KenedoPlatform::p();

        if (!empty((new Row(\get_object_vars($recipient)))->raw('backOffice')) && \method_exists($platform, 'getBackOfficeUrl')) {
            $backOfficeUrl = $platform->getBackOfficeUrl('index.php?option=com_configbox&controller=quotes&task=edit&id=' . $quoteId);

            if (\is_scalar($backOfficeUrl) && (string) $backOfficeUrl !== '') {
                // Where the staff sign in on the website, they price there
                $url = $this->staffPage->getMailUrl($recipient, (string) $backOfficeUrl, $this->links->getPageLink($quoteId));
            }
        }

        $subject = \sprintf(KText::_('QUOTE_PRICING_MAIL_SUBJECT', 'Quote %s waits for your prices'), $number);

        $partner = \is_object($detail['partner']) ? new Row(\get_object_vars($detail['partner'])) : null;
        $requestedAt = $detail['requestedAt'];

        $facts = \array_filter([
            KText::_('QUOTE_PRICING_FACT_QUOTE', 'Quote') => $number,
            KText::_('QUOTE_PRICING_FACT_CUSTOMER', 'Customer') => $detail['customerName'],
            KText::_('QUOTE_PRICING_FACT_PARTNER', 'Sales partner') => ($partner !== null) ? \trim($partner->string('company_name') . (!empty($partner->raw('partner_code')) ? ' (' . $partner->string('partner_code') . ')' : '')) : '',
            KText::_('QUOTE_PRICING_FACT_MANAGER', 'Regional sales manager') => $detail['managerName'],
            KText::_('QUOTE_PRICING_FACT_REQUESTED', 'Requested') => (\is_string($requestedAt) && $requestedAt !== '') ? KenedoTimeHelper::getFormatted($requestedAt) : '',
        ], static fn (string $value): bool => $value !== '');

        $text = \sprintf(KText::_('QUOTE_PRICING_MAIL_INTRO', 'Quote %s waits for your prices.'), $number) . "\n\n";

        foreach ($facts as $label => $value) {
            $text .= $label . ': ' . $value . "\n";
        }

        $text .= "\n";

        foreach ($detail['lines'] as $line) {
            $text .= '- ' . $line['quantity'] . ' x ' . $line['title'] . (($line['code'] !== '') ? ' (' . $line['code'] . ')' : '') . "\n";
        }

        $button = KText::_('QUOTE_PRICING_MAIL_BUTTON', 'Set the prices');
        $footer = KText::_('QUOTE_PRICING_MAIL_FOOTER', 'Others may have been told as well - whoever releases the prices first decides. The page asks you to sign in first if needed and then shows this quote.');
        $text .= "\n" . $button . ': ' . $url . "\n\n" . $footer;

        return $this->compose(self::MAIL_REQUESTED, $quote, $text, [
            'subject' => $subject,
            'facts' => $facts,
            'lines' => $detail['lines'],
            'buttonUrl' => $url,
            'buttonLabel' => $button,
            'footer' => $footer,
        ]);
    }

    /**
     * The mail that tells the person who asked that the quote has its prices: the totals, how long the offer
     * stands, a button to the quote.
     *
     * @param object $quote The #__cbx_quote row, released
     * @return array{kind: string, quoteId: int, subject: string, html: string, text: string}
     */
    #[LegacyName('ConfigboxQuotePricing::composeReleaseMail')]
    public function composeRelease(object $quote): array
    {
        $row = new Row(\get_object_vars($quote));
        $number = $row->string('quote_number');
        $url = $this->getDocumentUrl($row);

        $subject = \sprintf(KText::_('QUOTE_RELEASED_MAIL_SUBJECT', 'Your quote %s has its prices'), $number);
        $intro = \sprintf(KText::_('QUOTE_RELEASED_MAIL_INTRO', 'We have priced your quote %s. You can look at it now and accept it.'), $number);

        // The amounts in the quote's own currency; the validity is a calendar day, shown as it is stored.
        $facts = [
            KText::_('QUOTE_RELEASED_MAIL_TOTAL_NET', 'Total, net') => $this->formatAmount($row->float('total_net'), $quote),
            KText::_('QUOTE_RELEASED_MAIL_TOTAL_GROSS', 'Total, including tax') => $this->formatAmount($row->float('total_gross'), $quote),
        ];

        if (!empty($row->raw('valid_until')) && \substr($row->string('valid_until'), 0, 4) !== '0000') {
            $facts[KText::_('QUOTE_RELEASED_MAIL_VALID_UNTIL', 'Valid until')] = KenedoTimeHelper::getFormattedOnly($row->string('valid_until'), 'date');
        }

        $button = KText::_('QUOTE_DECLINE_MAIL_BUTTON', 'Open the quote');

        $text = $intro . "\n\n";

        foreach ($facts as $label => $value) {
            $text .= $label . ': ' . $value . "\n";
        }

        $text .= "\n" . $button . ': ' . $url;

        return $this->compose(self::MAIL_RELEASED, $quote, $text, [
            'subject' => $subject,
            'intro' => $intro,
            'facts' => $facts,
            'buttonUrl' => $url,
            'buttonLabel' => $button,
        ]);
    }

    /**
     * The mail that tells the person who asked that the store declined the quote, or sent it back for changes -
     * with what the store wrote.
     *
     * @param object $quote The #__cbx_quote row, declined or returned
     * @return array{kind: string, quoteId: int, subject: string, html: string, text: string}
     */
    #[LegacyName('ConfigboxQuotePricing::composeDeclineMail')]
    public function composeDecline(object $quote): array
    {
        $row = new Row(\get_object_vars($quote));
        $number = $row->string('quote_number');
        $returned = ($row->raw('status') === Commerce2QuoteService::DECLINE_RETURN);
        $url = $this->getDocumentUrl($row);

        $subject = $returned
            ? \sprintf(KText::_('QUOTE_RETURNED_MAIL_SUBJECT', 'Your quote %s - please make a few changes'), $number)
            : \sprintf(KText::_('QUOTE_DECLINED_MAIL_SUBJECT', 'Your quote request %s'), $number);

        $intro = $returned
            ? \sprintf(KText::_('QUOTE_RETURNED_MAIL_INTRO', 'We looked at your quote request %s and need a few changes before we can price it. This is what we wrote:'), $number)
            : \sprintf(KText::_('QUOTE_DECLINED_MAIL_INTRO', 'We looked at your quote request %s and cannot offer it. This is what we wrote:'), $number);

        $next = $returned
            ? KText::_('QUOTE_RETURNED_MAIL_NEXT', 'Open the quote and choose Amend: change what is needed and ask for prices again. The quote keeps its number.')
            : KText::_('QUOTE_DECLINED_MAIL_NEXT', 'You can copy the quote into a new request at any time and change it there.');

        $button = KText::_('QUOTE_DECLINE_MAIL_BUTTON', 'Open the quote');
        $message = $row->string('store_message');

        $text = $intro . "\n\n" . $message . "\n\n" . $next . "\n\n" . $button . ': ' . $url;

        return $this->compose($returned ? self::MAIL_RETURNED : self::MAIL_DECLINED, $quote, $text, [
            'subject' => $subject,
            'intro' => $intro,
            'storeMessage' => $message,
            'nextText' => $next,
            'buttonUrl' => $url,
            'buttonLabel' => $button,
        ]);
    }

    /**
     * One mail about a quote: its HTML from the view commerce2quotemail (a template per mail, overridable), in the
     * store's e-mail frame.
     *
     * @param string $kind One of the MAIL_ constants
     * @param object $quote The #__cbx_quote row
     * @param string $text The mail as plain text
     * @param array{subject: string}&array<string, mixed> $viewVars What the template needs: property of ConfigboxViewCommerce2Quotemail => value
     * @return array{kind: string, quoteId: int, subject: string, html: string, text: string}
     */
    protected function compose(string $kind, object $quote, string $text, array $viewVars): array
    {
        $view = KenedoView::getView('ConfigboxViewCommerce2Quotemail');

        // The view is one object for the whole request: nothing of the mail before stays on it
        foreach (['kind' => $kind, 'quote' => $quote] + $viewVars + self::VIEW_DEFAULTS as $name => $value) {
            $this->handToView($view, $name, $value);
        }

        $view->prepareTemplateVars();

        $html = $view->getViewOutput(($kind === self::MAIL_RETURNED) ? 'declined' : $kind);
        $framed = ConfigboxMailHelper::frame($html);

        return [
            'kind' => $kind,
            'quoteId' => (new Row(\get_object_vars($quote)))->int('id'),
            'subject' => $viewVars['subject'],
            'html' => \is_scalar($framed) ? (string) $framed : '',
            'text' => $text,
        ];
    }

    /**
     * Sets what a template reads. The view's class is found by its name (a store may have its own), so its
     * properties are not known here.
     */
    protected function handToView(KenedoView $view, string $name, mixed $value): void
    {
        $view->{$name} = $value;
    }

    /**
     * An amount of the quote in the quote's own currency, as the templates print it: through cbdocprice(), which a
     * store may have defined as its own before the component did.
     */
    protected function formatAmount(float $amount, object $quote): string
    {
        $formatted = \cbdocprice($amount, $quote);

        return \is_scalar($formatted) ? (string) $formatted : '';
    }

    /**
     * @param Row $quote The quote's row
     * @return string Where the person who asked finds the quote, in full
     */
    protected function getDocumentUrl(Row $quote): string
    {
        return $this->links->getStorefrontUrl($this->documentLinks->getForParty('quote', $quote->int('id'), '', $quote->int('author_party_id')));
    }
}
