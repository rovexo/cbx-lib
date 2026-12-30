<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Views\Admin;

use CbSettings;
use ConfigboxDomPdfHelper;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Code128;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrder;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelFiles;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelPaper;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Package;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\PickList;
use Rovexo\CbxCore\Sales\Views\PdfDocumentView;

/**
 * The papers of the dispatch as PDF. One template each: `picklist`, `slip` (one parcel), `handover`, `label` (one
 * parcel); `styles` is shared.
 */
#[LegacyName('ConfigboxViewAdmindispatchpapers')]
class DispatchPapersView extends DispatchScreen
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admindispatchpapers';

    public const PICK_LIST = 'picklist';
    public const SLIPS = 'slips';
    public const HAND_OVER = 'handover';
    public const LABELS = 'labels';

    public string $paper = self::PICK_LIST;

    /** @var list<DispatchOrder> For the pick list */
    public array $orders = [];

    /** @var list<array{order: DispatchOrder, package: Package, position: int, of: int}> For the other papers */
    public array $parcels = [];

    /** @var array{order: DispatchOrder, package: Package, position: int, of: int} For the parts `slip` and `label` */
    public array $parcel;

    /** @var bool Labels: whether each is followed by its packing slip */
    public bool $withSlips = false;

    /** @var bool Whether the pages have the size of a label (10 x 15 cm), not of a sheet */
    public bool $isSmall = false;

    /** The store's letterhead and styles */
    public PdfDocumentView $pdfDocument;

    public Code128 $barcode;

    /** What the store writes under every packing slip */
    public string $slipText = '';

    public function prepareTemplateVars(): void
    {
        parent::prepareTemplateVars();
        $document = KenedoView::getView(PdfDocumentView::class);
        \assert($document instanceof PdfDocumentView);
        $this->pdfDocument = $document->setStore();
        $this->barcode = Cbx::get(Code128::class);
        $text = CbSettings::getInstance()->get('dispatch_slip_text');
        $this->slipText = \is_scalar($text) ? \trim((string) $text) : '';
        $this->isSmall = $this->paper === self::LABELS && $this->getPaper() !== LabelPaper::SHEET;
    }

    public function getPdf(): string
    {
        $html = $this->getHtml();

        return ConfigboxDomPdfHelper::getPdf(\is_string($html) ? $html : '');
    }

    public function getFileName(): string
    {
        return $this->paper . '-' . \date('Y-m-d') . '.pdf';
    }

    /**
     * @return list<array{line: \Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchLine, pieces: int, orders: array<string, int>}>
     */
    public function getPickItems(): array
    {
        return Cbx::get(PickList::class)->getItems($this->orders);
    }

    /** @return string Path of the parcel's label, '' where the picture is gone */
    public function getLabelPath(Package $package): string
    {
        return Cbx::get(LabelFiles::class)->getPath($package->labelFile);
    }

    /**
     * @return array<int, int> Line id => pieces in the order's other parcels of the same dispatch
     */
    public function getOtherPieces(): array
    {
        $items = [];
        $current = $this->parcel['package'];
        foreach ($this->parcel['order']->packages as $index => $package) {
            $isCurrent = ($package->id > 0) ? $package->id === $current->id : $package === $current;
            if ($isCurrent || ($package->state === Package::HANDED_OVER && $current->state !== Package::HANDED_OVER)) {
                continue;
            }
            foreach ($package->items as $lineId => $pieces) {
                $items[$lineId] = ($items[$lineId] ?? 0) + $pieces;
            }
        }

        return $items;
    }

    /** @return string What the labels are printed on: '' (label paper) or 'a4'. The first parcel's account says it */
    protected function getPaper(): string
    {
        $account = ($this->parcels !== []) ? ($this->features->getLabelAccounts()[$this->parcels[0]['package']->accountId] ?? null) : null;

        return ($account !== null) ? $account->get(LabelPaper::FIELD) : '';
    }
}
