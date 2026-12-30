<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

/**
 * One line of the check "Ready to go?" in Settings, Shipping (DeliveryReadiness): a sentence with a mark for how
 * things stand, optionally a link after it and a list that opens below it.
 *
 * A store adds lines of its own in the event onCbxDeliveryReadiness.
 */
class DeliveryCheckLine
{
    /** All is well: a check mark */
    public const STATE_OK = 'ok';

    /** Something the store owner should look at */
    public const STATE_ATTENTION = 'attention';

    /** Good to know */
    public const STATE_INFO = 'info';

    /** @var string What the line is about, unique among the lines ("methods", "uncovered", "weightless"; a store names its own) */
    public string $key = '';

    /** @var string ok | attention | info */
    public string $state = self::STATE_INFO;

    /** @var string The sentence, plain text */
    public string $text = '';

    /** @var string The words of a link after the sentence, '' for none */
    public string $linkText = '';

    /**
     * @var string Where that link leads. An address that starts with "index.php?" is a back-office address and is
     *             routed when the line is drawn; anything else is taken as it is
     */
    public string $linkUrl = '';

    /**
     * @var list<array{text: string, url: string}> What opens below the line: names, each with an address or ''.
     *                                              More than ten get a search box
     */
    public array $items = [];

    /**
     * @var string The words of the button that opens the list, after the sentence ("Show them"). '': the sentence
     *             itself is the button, as a row with a chevron
     */
    public string $itemsToggle = '';

    /** @var string The search box's label, for a list of more than ten */
    public string $itemsSearch = '';

    /** @var string A sentence under the list, '' for none */
    public string $itemsNote = '';

    /** @var string The words of a link after that sentence, '' for none */
    public string $itemsLinkText = '';

    /** @var string Where it leads, as $linkUrl */
    public string $itemsLinkUrl = '';

    public function __construct(string $key = '', string $state = self::STATE_INFO, string $text = '')
    {
        $this->key = $key;
        $this->state = $state;
        $this->text = $text;
    }

    /**
     * Adds a name to the list that opens below the line.
     */
    public function addItem(string $text, string $url = ''): void
    {
        $this->items[] = ['text' => $text, 'url' => $url];
    }
}
