<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Controllers\Admin;

use Closure;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Http\FileResponse;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierProblem;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Customs;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchFeatures;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchForm;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrder;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrders;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\HandOver;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelFiles;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelPlan;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Labels;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Package;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Packages;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Packing;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\PackingSuggestion;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Pickups;
use Rovexo\CbxCore\Sales\Views\Admin\DispatchCustomsView;
use Rovexo\CbxCore\Sales\Views\Admin\DispatchLabelsView;
use Rovexo\CbxCore\Sales\Views\Admin\DispatchPackView;
use Rovexo\CbxCore\Sales\Views\Admin\DispatchPapersView;

/**
 * Dispatch: packs orders, prints their papers, buys labels and hands parcels over.
 */
#[LegacyName('ConfigboxControllerAdmindispatch')]
class DispatchController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admindispatch';

    /** Orders at a time: papers and carriers' prices for more would keep the browser waiting too long */
    protected const MOST = 100;

    /**
     * @param string $task
     * @return bool
     */
    public function isAuthorized($task = '')
    {
        return Cbx::get(DispatchFeatures::class)->isForCurrentUser() && parent::isAuthorized($task);
    }

    /** @return null */
    protected function getDefaultModel()
    {
        return null;
    }

    /** @return KenedoView */
    protected function getDefaultView()
    {
        return KenedoView::getView('ConfigboxViewAdmindispatch');
    }

    /** @return null */
    protected function getDefaultViewList()
    {
        return null;
    }

    /** @return null */
    protected function getDefaultViewForm()
    {
        return null;
    }

    /** @return array<string, string> */
    protected function getTaskGuards()
    {
        return \array_fill_keys(
            ['bulk', 'savePacking', 'unpack', 'correctAddress', 'saveCustoms', 'buyLabels', 'cancelLabel', 'handOver', 'takeBack'],
            self::GUARD_FORM
        );
    }

    /** What the list does with the ticked orders: picklist, slips, labels, ship */
    public function bulk(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();

        $orders = $this->getOrders($this->getIds('ids'));
        if ($orders === []) {
            return $this->back($this->getUrl(), KText::_('CBX_DISPATCH_TICK_ORDERS', 'Tick at least one order.'), 'error');
        }
        $ids = \array_map(static fn (DispatchOrder $order): int => $order->getId(), $orders);

        switch (KRequest::getKeyword('do', '')) {
            case 'picklist':
                Cbx::get(DispatchOrders::class)->notePickList($ids);

                return $this->sendPaper(DispatchPapersView::PICK_LIST, static function (DispatchPapersView $view) use ($orders): void {
                    $view->orders = $orders;
                });
            case 'slips':
                return $this->sendSlips($orders);
            case 'labels':
                return $this->back($this->getUrl('labels', ['ids' => \implode(',', $ids)]));
            case 'ship':
                return $this->shipAsSuggested($orders);
        }

        return $this->back($this->getUrl());
    }

    public function pack(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $view = $this->getView(DispatchPackView::class);
        $view->order = $this->findOrder();
        $this->wrapViewAndDisplay($view);
    }

    /** Every button of the packing screen: keeps what is typed, then does what the button says */
    public function savePacking(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $order = $this->findOrder();
        if ($order === null) {
            return $this->back($this->getUrl(), KText::_('CBX_DISPATCH_ORDER_GONE', 'This order is not there any more.'), 'error');
        }
        $url = $this->getUrl('pack', ['id' => $order->getId()]);
        $form = Cbx::get(DispatchForm::class);
        $packing = Cbx::get(Packing::class);
        [$do, $key] = \explode(':', (string) KRequest::getString('do', 'save') . ':');

        $order = $packing->keep($order, $form->readPackages($order, KRequest::getArray('package'), KRequest::getArray('move'), ($do === 'remove') ? $key : ''));

        try {
            switch ($do) {
                case 'add':
                    $packing->addEmpty($order);
                    break;
                case 'rest':
                    $packing->packTheRest($order);
                    break;
                case 'slips':
                    return $this->sendSlips([$order]);
                case 'packed':
                    $packing->markPacked($order);

                    return $this->back($url, KText::_('CBX_PACK_DONE', 'The parcels are packed.'));
                case 'ship':
                    if ($order->getPackages(Package::DRAFT) !== []) {
                        $packing->markPacked($order);
                    }

                    return $this->handOverPackages($this->getPackedIds($order->getId()), $this->getUrl());
                case 'buy':
                    return $this->buyForOrder($order, $url);
            }
        } catch (ValidationException $problem) {
            return $this->back($url, $problem->getMessage(), 'error');
        }

        return $this->back($url);
    }

    /** A packed parcel is opened again */
    public function unpack(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $package = $this->findPackage();
        if ($package !== null && $package->state === Package::PACKED && !$package->hasLabel()) {
            Cbx::get(Packing::class)->unpack($package);
        }

        return $this->back(($package !== null) ? $this->getUrl('pack', ['id' => $package->orderId]) : $this->getUrl());
    }

    public function correctAddress(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $order = $this->findOrder();
        if ($order === null) {
            return $this->back($this->getUrl());
        }
        $url = $this->getUrl('pack', ['id' => $order->getId()]);
        $address = \array_map(static fn (mixed $value): string => \is_scalar($value) ? (string) $value : '', KRequest::getArray('address'));
        $changes = [];
        foreach ($address as $name => $value) {
            $changes[(string) $name] = $value;
        }
        if (\trim($changes['line1'] ?? '') === '' || \trim($changes['city'] ?? '') === '') {
            return $this->back($url, KText::_('CBX_PACK_ADDRESS_INCOMPLETE', 'Street and city are needed.'), 'error');
        }
        Cbx::get(DispatchOrders::class)->correctAddress($order->getId(), $changes);

        return $this->back($url, KText::_('CBX_PACK_ADDRESS_SAVED', 'The address is saved.'));
    }

    public function customs(): void
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $view = $this->getView(DispatchCustomsView::class);
        $view->order = $this->findOrder();
        $this->wrapViewAndDisplay($view);
    }

    public function saveCustoms(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $order = $this->findOrder();
        if ($order === null) {
            return $this->back($this->getUrl());
        }
        $details = Cbx::get(DispatchForm::class)->readCustoms($order, KRequest::getArray('item'), (string) KRequest::getKeyword('contents', ''), (string) KRequest::getKeyword('non_delivery', ''));
        Cbx::get(Customs::class)->keep($order, $details, KRequest::getInt('remember', 0) === 1);
        if (!$details->isCompleteFor(\array_keys($order->getPiecesToSend()))) {
            return $this->back($this->getUrl('customs', ['id' => $order->getId()]), KText::_('CBX_CUSTOMS_INCOMPLETE', 'Every item needs a tariff number of 6 to 10 digits and the country it is made in.'), 'error');
        }

        return $this->back($this->getUrl('pack', ['id' => $order->getId()]), KText::_('CBX_CUSTOMS_SAVED', 'The customs details are saved.'));
    }

    /** Prices for several orders (ids), or the labels that are ready (ready) */
    public function labels(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $view = $this->getView(DispatchLabelsView::class);
        $ready = $this->getIds('ready');
        if ($ready !== []) {
            $view->ready = $this->getReady($ready);
        } elseif (Cbx::get(DispatchFeatures::class)->hasLabels()) {
            $view->plans = $this->plan($this->getOrders($this->getIds('ids')));
        }
        if ($view->ready === [] && $view->plans === []) {
            return $this->back($this->getUrl());
        }
        $this->wrapViewAndDisplay($view);

        return null;
    }

    public function buyLabels(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $orders = $this->getOrders($this->getIds('ids'));
        $services = KRequest::getArray('service');
        $prices = KRequest::getArray('price');
        $packing = Cbx::get(Packing::class);
        $suggestion = Cbx::get(PackingSuggestion::class);

        // The parcels are written down as they were priced, so that each label belongs to one
        $kept = [];
        foreach ($orders as $order) {
            if (isset($services[$order->getId()])) {
                $kept[] = $packing->keep($order, $suggestion->getOpenPackages($order));
            }
        }
        $bought = [];
        $problems = [];
        foreach ($this->plan($kept) as $id => $plan) {
            $service = \is_scalar($services[$id] ?? null) ? (string) $services[$id] : '';
            $price = \is_numeric($prices[$id] ?? null) ? (float) $prices[$id] : 0.0;
            $outcome = Cbx::get(Labels::class)->buy($plan, $service, $price);
            $bought = \array_merge($bought, $outcome->bought);
            if ($outcome->problem !== '') {
                $problems[] = $this->getRefusal($plan->order, $outcome->problem);
            }
        }

        return $this->afterBuying($bought, $problems, $this->getUrl('labels', ['ids' => \implode(',', \array_map(static fn (DispatchOrder $order): int => $order->getId(), $orders))]));
    }

    public function cancelLabel(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $package = $this->findPackage();
        if ($package === null) {
            return $this->back($this->getUrl());
        }
        $url = $this->getUrl('pack', ['id' => $package->orderId]);
        try {
            Cbx::get(Labels::class)->cancel($package);
        } catch (CarrierProblem $problem) {
            return $this->back($url, $problem->getMessage(), 'error');
        }

        return $this->back($url, KText::_('CBX_LABEL_CANCELLED', 'The label is cancelled. The carrier decides about the refund. Do not use the printed label.'));
    }

    /** The labels as one PDF; with slips=1 each with its packing slip */
    public function printLabels(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $ready = $this->getReady($this->getIds('packages'));
        if ($ready === []) {
            return $this->back($this->getUrl(), KText::_('CBX_LABEL_NONE', 'There is no label to print.'), 'error');
        }

        return $this->sendPaper(DispatchPapersView::LABELS, static function (DispatchPapersView $view) use ($ready): void {
            $view->parcels = $ready;
            $view->withSlips = KRequest::getInt('slips', 0) === 1;
        });
    }

    /** The customs papers of a parcel, as the carrier made them */
    public function customsPapers(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $package = $this->findPackage();
        $path = ($package !== null) ? Cbx::get(LabelFiles::class)->getPath($package->customsFile) : '';
        if ($package === null || $path === '') {
            return $this->back($this->getUrl(), KText::_('CBX_CUSTOMS_PAPERS_NONE', 'This parcel has no customs papers.'), 'error');
        }

        return $this->getResponses()->file($path, 'customs-' . $package->id . '.pdf', 'application/pdf', FileResponse::INLINE);
    }

    /** The tab "Packed": handover, list, save (typed tracking numbers), offer and book (a pick-up) */
    public function handOver(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $url = $this->getUrl('', ['tab' => 'packed']);
        $packages = Cbx::get(Packages::class);
        $numbers = KRequest::getArray('number');
        $carriers = KRequest::getArray('carrier');
        foreach ($packages->getByIds(\array_map('\intval', \array_keys($numbers))) as $package) {
            $number = \is_scalar($numbers[$package->id]) ? \trim((string) $numbers[$package->id]) : '';
            $carrier = \is_scalar($carriers[$package->id] ?? null) ? \trim((string) $carriers[$package->id]) : $package->carrier;
            if ($number !== $package->trackingNumber || $carrier !== $package->carrier) {
                Cbx::get(Packing::class)->setTracking($package, $carrier, $number);
            }
        }
        $ids = $this->getIds('packages');
        $do = KRequest::getKeyword('do', 'save');
        if ($do === 'save') {
            return $this->back($url, KText::_('CBX_DISPATCH_NUMBERS_SAVED', 'The tracking numbers are saved.'));
        }
        if ($ids === []) {
            return $this->back($url, KText::_('CBX_DISPATCH_TICK_PARCELS', 'Tick at least one parcel.'), 'error');
        }

        return match ($do) {
            'handover' => $this->handOverPackages($ids, $url),
            'list' => $this->sendPaper(DispatchPapersView::HAND_OVER, fn (DispatchPapersView $view) => $view->parcels = $this->getParcels($ids)),
            'offer', 'book' => $this->arrangePickup($packages->getByIds($ids), $do === 'book', $url),
            default => $this->back($url),
        };
    }

    /** "Handed over" was pressed too early */
    public function takeBack(): mixed
    {
        $this->isAuthorized() or $this->abortUnauthorized();
        $package = $this->findPackage();
        if ($package === null) {
            return $this->back($this->getUrl());
        }
        Cbx::get(HandOver::class)->takeBack($package);

        return $this->back($this->getUrl('', ['tab' => 'packed']), KText::_('CBX_DISPATCH_TAKEN_BACK', 'The parcel waits for the carrier again.'));
    }

    /**
     * @param list<DispatchOrder> $orders
     */
    protected function shipAsSuggested(array $orders): mixed
    {
        $packages = [];
        $problems = [];
        foreach ($orders as $order) {
            try {
                $packages = \array_merge($packages, Cbx::get(Packing::class)->packAll($order));
            } catch (ValidationException $problem) {
                $problems[] = $order->getNumber() . ': ' . $problem->getMessage();
            }
        }

        return $this->handOverPackages($packages, $this->getUrl(), $problems);
    }

    /**
     * @param list<int>    $ids
     * @param list<string> $problems What went wrong before
     */
    protected function handOverPackages(array $ids, string $url, array $problems = []): mixed
    {
        $notify = KRequest::getInt('notify', 0) === 1;
        $report = Cbx::get(HandOver::class)->run($ids, $notify);
        if ($report['mailProblems'] !== []) {
            $problems[] = \sprintf(KText::_('CBX_DISPATCH_MAIL_PROBLEM', 'No e-mail went out for %s. See the e-mails of the order.'), \implode(', ', $report['mailProblems']));
        }
        $orders = \count($report['orders']);
        $done = ($orders === 1)
            ? KText::_('CBX_DISPATCH_ONE_HANDED_OVER', '1 order is handed over.')
            : \sprintf(KText::_('CBX_DISPATCH_HANDED_OVER', '%s orders are handed over.'), $orders);

        return $this->back($url, \implode(' ', [$done, ...$problems]), ($problems !== [] || $orders === 0) ? 'warning' : '');
    }

    /**
     * @param list<Package> $packages
     */
    protected function arrangePickup(array $packages, bool $book, string $url): mixed
    {
        $packages = \array_values(\array_filter($packages, static fn (Package $package): bool => $package->hasLabel() && $package->pickupId === 0 && $package->state === Package::PACKED));
        $day = (string) KRequest::getString('pickup_day', '');
        $from = (string) KRequest::getString('pickup_from', '');
        $until = (string) KRequest::getString('pickup_until', '');
        $back = ['tab' => 'packed', 'pickup' => (string) KRequest::getString('group', ''), 'day' => $day, 'from' => $from, 'until' => $until];
        $pickups = Cbx::get(Pickups::class);
        try {
            $offer = $pickups->offer($packages, $day, $from, $until);
            // Asked anew before booking: what was shown is what is paid, or nothing is booked
            $shown = (string) KRequest::getString('pickup_price', '');
            if ($book && ($offer->price === null || ($shown !== '' && $offer->price <= (float) $shown + 0.005))) {
                $pickups->book($offer, $packages, $day, $from, $until);

                return $this->back($url, KText::_('CBX_PICKUP_BOOKED', 'The pick-up is booked.'));
            }
        } catch (CarrierProblem $problem) {
            return $this->back($this->getUrl('', $back), $problem->getMessage(), 'error');
        }

        return $this->back($this->getUrl('', $back + ['offered' => 1, 'price' => ($offer->price !== null) ? (string) $offer->price : '', 'currency' => $offer->currency]));
    }

    protected function buyForOrder(DispatchOrder $order, string $url): mixed
    {
        $plan = Cbx::get(Labels::class)->plan([$order], [$order->getId() => $order->getPackages(Package::DRAFT)], true)[$order->getId()];
        $outcome = Cbx::get(Labels::class)->buy($plan, (string) KRequest::getString('service', ''), (float) KRequest::getFloat('price', 0.0));

        return $this->afterBuying($outcome->bought, ($outcome->problem !== '') ? [$this->getRefusal($order, $outcome->problem)] : [], $url);
    }

    /**
     * @param list<int>    $bought
     * @param list<string> $problems
     */
    protected function afterBuying(array $bought, array $problems, string $url): mixed
    {
        if ($bought !== []) {
            $url = $this->getUrl('labels', ['ready' => \implode(',', $bought)]);
        }

        return $this->back($url, \implode(' ', $problems), ($problems !== []) ? 'error' : '');
    }

    protected function getRefusal(DispatchOrder $order, string $words): string
    {
        return \sprintf(KText::_('CBX_LABEL_REFUSED', 'No label for order %1$s: “%2$s”'), $order->getNumber(), $words);
    }

    /**
     * @param list<DispatchOrder> $orders
     * @return array<int, LabelPlan>
     */
    protected function plan(array $orders): array
    {
        $suggestion = Cbx::get(PackingSuggestion::class);
        $packages = [];
        foreach ($orders as $order) {
            $packages[$order->getId()] = $suggestion->getOpenPackages($order);
        }

        return Cbx::get(Labels::class)->plan($orders, $packages);
    }

    /**
     * A packing slip for every parcel of the orders that has not left.
     *
     * @param list<DispatchOrder> $orders
     */
    protected function sendSlips(array $orders): mixed
    {
        $parcels = [];
        foreach ($orders as $order) {
            $going = \array_merge($order->getPackages(Package::PACKED), Cbx::get(PackingSuggestion::class)->getOpenPackages($order));
            foreach ($going as $index => $package) {
                if ($package->items !== []) {
                    $parcels[] = ['order' => $order->withPackages(\array_merge($order->getPackages(Package::HANDED_OVER), $going)), 'package' => $package, 'position' => $index + 1, 'of' => \count($going)];
                }
            }
        }
        if ($parcels === []) {
            return $this->back($this->getUrl(), KText::_('CBX_DISPATCH_NOTHING_PACKED', 'There is nothing in the parcels yet.'), 'error');
        }

        return $this->sendPaper(DispatchPapersView::SLIPS, static fn (DispatchPapersView $view) => $view->parcels = $parcels);
    }

    /**
     * @param Closure(DispatchPapersView): mixed $fill
     */
    protected function sendPaper(string $paper, Closure $fill): FileResponse
    {
        $view = $this->getView(DispatchPapersView::class);
        $view->paper = $paper;
        $fill($view);

        // In a tab of its own, where the browser prints it
        return $this->getResponses()->download($view->getPdf(), $view->getFileName(), 'application/pdf', FileResponse::INLINE);
    }

    /**
     * @param list<int> $ids
     * @return list<array{order: DispatchOrder, package: Package, position: int, of: int}> The packages that have a label
     */
    protected function getReady(array $ids): array
    {
        return \array_values(\array_filter($this->getParcels($ids), static fn (array $parcel): bool => $parcel['package']->hasLabel()));
    }

    /**
     * @param list<int> $ids
     * @return list<array{order: DispatchOrder, package: Package, position: int, of: int}>
     */
    protected function getParcels(array $ids): array
    {
        $packages = Cbx::get(Packages::class)->getByIds($ids);
        $parcels = [];
        foreach (Cbx::get(DispatchOrders::class)->getByIds(\array_values(\array_unique(\array_map(static fn (Package $package): int => $package->orderId, $packages)))) as $order) {
            $all = $order->getPackages(Package::PACKED, Package::HANDED_OVER);
            foreach ($all as $index => $package) {
                if (\in_array($package->id, $ids, true)) {
                    $parcels[] = ['order' => $order, 'package' => $package, 'position' => $index + 1, 'of' => \count($all)];
                }
            }
        }

        return $parcels;
    }

    /** @return list<int> */
    protected function getPackedIds(int $orderId): array
    {
        return \array_values(\array_map(
            static fn (Package $package): int => $package->id,
            \array_filter(Cbx::get(Packages::class)->getOfOrder($orderId), static fn (Package $package): bool => $package->state === Package::PACKED)
        ));
    }

    /**
     * @param list<int> $ids
     * @return list<DispatchOrder>
     */
    protected function getOrders(array $ids): array
    {
        return Cbx::get(DispatchOrders::class)->getByIds(\array_slice($ids, 0, self::MOST));
    }

    protected function findOrder(): ?DispatchOrder
    {
        return Cbx::get(DispatchOrders::class)->find((int) KRequest::getInt('id', 0));
    }

    protected function findPackage(): ?Package
    {
        return Cbx::get(Packages::class)->getByIds([(int) KRequest::getInt('package', 0)])[0] ?? null;
    }

    /** @return list<int> From name[]=1&name[]=2 or name=1,2 */
    protected function getIds(string $name): array
    {
        return Cbx::get(DispatchForm::class)->readIds(KRequest::getArray($name));
    }

    /**
     * @template T of KenedoView
     * @param class-string<T> $class
     * @return T
     */
    protected function getView(string $class): KenedoView
    {
        /** @var T */
        return KenedoView::getView($class);
    }

    /**
     * @param array<string, scalar> $values
     */
    protected function getUrl(string $task = '', array $values = []): string
    {
        $query = \http_build_query((($task !== '') ? ['task' => $task] : []) + $values);

        return KLink::getRoute('index.php?option=com_configbox&controller=admindispatch' . (($query !== '') ? '&' . $query : ''), false);
    }

    /** @return null */
    protected function back(string $url, string $message = '', string $type = ''): mixed
    {
        if ($message !== '') {
            $this->setRedirect($url, $message, ($type !== '') ? $type : 'message');
        } else {
            $this->setRedirect($url);
        }

        return null;
    }
}
