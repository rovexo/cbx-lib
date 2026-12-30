<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use ConfigboxDomPdfHelper;
use ConfigboxModelOrderrecord;
use ConfigboxPermissionHelper;
use ConfigboxViewQuotation;
use ConfigboxViewRecord;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function basename;
use function file_put_contents;
use function is_dir;
use function is_file;
use function is_writable;
use function mkdir;
use function uniqid;
use function unlink;

#[LegacyName('ConfigboxModelQuotation')]
class QuotationModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'quotation';

    /**
     * @param int|string $orderId
     * @return stdClass|null The quotation's row with the order's user_id, and with path (its file) and url (its download)
     */
    public function getQuotation($orderId)
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery('
            SELECT q.*, o.user_id
            FROM `#__cbx_classic_order_quotations` AS q
            LEFT JOIN `#__cbx_classic_order_records` AS o ON o.id = q.order_id
            WHERE q.order_id = '.(int) $orderId);
        $quotation = $db->loadObject();

        if (!$quotation) {
            return null;
        }

        $quotation->path = $this->getQuotationsDir().'/'.$quotation->file;
        $quotation->url = KLink::getRoute('index.php?option=com_configbox&view=quotation&order_id='.$orderId);

        return $quotation;
    }

    /**
     * @return string
     */
    public function getQuotationsDir()
    {
        return KenedoPlatform::p()->getDirDataCustomer().'/private/quotations';
    }

    /**
     * @param int|string $orderId
     * @return bool Also true where there is no quotation or no file
     */
    public function isQuotationFileRemovable($orderId)
    {
        $quotation = $this->getQuotation($orderId);

        return !$quotation || !is_file($quotation->path) || is_writable($quotation->path);
    }

    /**
     * Removes the quotation and its file.
     *
     * @param int|string $orderId
     * @return bool
     */
    public function removeQuotation($orderId)
    {
        $quotation = $this->getQuotation($orderId);

        if (!$quotation) {
            return true;
        }

        if (is_file($quotation->path) && !unlink($quotation->path)) {
            KLog::log('Could not remove quotation file for order id "'.$orderId.'" in "'.$quotation->path.'". Check folder permissions.', 'error', 'Could not remove quotation file.');

            return false;
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('DELETE FROM `#__cbx_classic_order_quotations` WHERE `order_id` = '.(int) $orderId);
        $db->query();

        return true;
    }

    /**
     * It looks if there is a quote generated already (meaning a record in the quotations table and a PDF file with the quote).
     * If it's there, this just returns quote data (and does not create the PDF again)
     * If not, it creates the quote data and the PDF.
     *
     * @param int $orderId Order record ID
     * @return stdClass Quotation data (see method getQuotation)
     * @throws Exception If anything goes wrong (order does not exist, PDF rendering fails, storing the PDF fails)
     */
    public function createQuotation($orderId)
    {

        $quotation = $this->getQuotation($orderId);

        if ($quotation) {
            return $quotation;
        }

        $orderModel = KenedoModel::getModel(ConfigboxModelOrderrecord::class);
        $orderRecord = $orderModel->getOrderRecord($orderId);

        if (!$orderRecord) {
            throw new Exception('createQuote called with an order ID that does not exist');
        }

        // Get the order record view's HTML
        $view = KenedoView::getView(ConfigboxViewRecord::class);
        $view->orderRecord = $orderRecord;
        $view->prepareTemplateVars();
        $view->showIn = 'quotation';
        $view->showChangeLinks = false;
        $view->showProductDetails = false;
        $orderRecordHtml = $view->getViewOutput();

        // Get the quotation view's HTML
        $quotationView = KenedoView::getView(ConfigboxViewQuotation::class);
        // Issued now: the date it prints and the date it is stored with are the same moment.
        $issuedOn = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
        $quotationView->orderId = $orderId;
        $quotationView->prepareTemplateVars();
        $quotationView->issuedOn = $issuedOn;
        $quotationView->orderRecordHtml = $orderRecordHtml;
        $quotationHtml = $quotationView->getViewOutput('default');

        do {
            $file = $this->getQuotationsDir().'/'.$orderId.'_'.uniqid().'.pdf';
        } while (is_file($file));

        // Store the quotation HTML for debug
        if (KenedoPlatform::p()->getDebug()) {
            $logPath = KenedoPlatform::p()->getLogPath();
            $folder = $logPath.'/configbox/quotations_html';
            if (!is_dir($folder)) {
                mkdir($folder, 0777, true);
            }
            file_put_contents($folder.'/'.basename($file).'.html', $quotationHtml);
        }

        //TODO: Replace the permission lookup with something more specific
        // Debug escape hatch: dump the quotation HTML instead of the PDF, so the layout can be
        // inspected in a browser. It replaces the whole response, so the request ends here.
        if (ConfigboxPermissionHelper::canChangeInvoices() && KRequest::getString('debug', 0) == 1) {
            echo $quotationHtml;
            KenedoPlatform::p()->endRequest();
        }

        $pdf = ConfigboxDomPdfHelper::getPdf($quotationHtml, $quotationView);

        // Create quotation folder if not there already
        if (!is_dir($this->getQuotationsDir())) {
            mkdir($this->getQuotationsDir(), 0777, true);
            file_put_contents($this->getQuotationsDir().'/.htaccess', 'deny from all');
        }

        // Write the file to the filesystem
        $succ = file_put_contents($file, $pdf);

        if ($succ === false) {
            KLog::log('Could not store quotation file for order id "'.$orderId.'" in "'.$file.'". Check folder permissions.', 'error', 'Could not store quotation file.');
            throw new Exception('Could not store quotation file for order id "'.$orderId.'" in "'.$file.'". Check folder permissions.');
        }

        $record = new stdClass();
        $record->order_id = $orderId;
        $record->created_on = $issuedOn;
        $record->created_by = KenedoPlatform::p()->getUserId();
        $record->file = basename($file);

        try {
            KenedoPlatform::getDb()->insertObject('#__cbx_classic_order_quotations', $record, 'order_id');
        } catch (Exception $e) {
            KLog::log('Could not store quotation record for order id "'.$orderId.'" because of a SQL error: "'.$e->getMessage().'".', 'error', 'Could not store quotation record.');
            throw $e;
        }

        return $this->getQuotation($orderId) ?? throw new Exception('The quotation of order '.$orderId.' was not stored.');
    }

}
