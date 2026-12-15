<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     Volodymyr Konstanchuk http://konstanchuk.com
 * @copyright  Copyright (c) 2017 The authors
 * @license    http://www.opensource.org/licenses/mit-license.html  MIT License
 */

namespace LiqpayMagento\LiqPay\Model;

use LiqpayMagento\LiqPay\Sdk\LiqPay;
use Magento\Framework\DB\Transaction;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Service\InvoiceService;

/**
 * Applies a LiqPay status to an order: invoice for the paid statuses, then the
 * state/status from the mapping table, the history comment and the save.
 *
 * Single place shared by the frontend callback controller and the REST endpoint
 * so that both of them produce exactly the same order.
 */
class OrderPaymentProcessor
{
    /**
     * @var OrderStatusResolver
     */
    protected $_orderStatusResolver;

    /**
     * @var InvoiceService
     */
    protected $_invoiceService;

    /**
     * @var Transaction
     */
    protected $_transaction;

    /**
     * @var OrderRepositoryInterface
     */
    protected $_orderRepository;

    public function __construct(
        OrderStatusResolver $orderStatusResolver,
        InvoiceService $invoiceService,
        Transaction $transaction,
        OrderRepositoryInterface $orderRepository
    ) {
        $this->_orderStatusResolver = $orderStatusResolver;
        $this->_invoiceService = $invoiceService;
        $this->_transaction = $transaction;
        $this->_orderRepository = $orderRepository;
    }

    /**
     * Apply the LiqPay status to the order and persist it.
     *
     * Options:
     *  - paid_details: extra history parts appended after the invoice message,
     *                  only for the statuses that mean the money has been received;
     *  - extra_details: extra history parts appended at the very end for any status;
     *  - notify_customer_on_unknown: notification flag of the history comment
     *                  added for an unknown status (known statuses always notify).
     *
     * @param Order $order
     * @param string|null $liqPayStatus
     * @param array $options
     * @return array|null the resolved mapping, or null when the status is unknown
     */
    public function process($order, $liqPayStatus, array $options = [])
    {
        $resolved = $this->_orderStatusResolver->resolve($liqPayStatus);

        $historyMessage = [];
        if ($resolved === null) {
            // Unknown status never touches the state: the order is left as it is.
            $historyMessage[] = __(OrderStatusResolver::UNKNOWN_STATUS_MESSAGE, $liqPayStatus);
        } else {
            $historyMessage[] = __($resolved['message']);
            if ($this->_orderStatusResolver->isPaid($liqPayStatus)) {
                $historyMessage[] = $this->createInvoice($order, $liqPayStatus);
                foreach ($this->detailsOption($options, 'paid_details') as $detail) {
                    $historyMessage[] = $detail;
                }
            }
        }
        foreach ($this->detailsOption($options, 'extra_details') as $detail) {
            $historyMessage[] = $detail;
        }

        if (count($historyMessage)) {
            $notifyCustomer = $resolved !== null
                ? true
                : (bool)($options['notify_customer_on_unknown'] ?? false);
            $order->addStatusHistoryComment(implode(' ', $historyMessage))
                ->setIsCustomerNotified($notifyCustomer);
        }

        // Applied last on purpose: Invoice::register() moves the order to
        // processing, the mapping table must win over that.
        if ($resolved !== null) {
            $order->setState($resolved['state'])
                ->setStatus($resolved['status']);
        }

        $this->_orderRepository->save($order);

        return $resolved;
    }

    /**
     * Create, register and pay the invoice of an order that has been paid.
     *
     * @param Order $order
     * @param string $liqPayStatus
     * @return \Magento\Framework\Phrase the history part describing the result
     */
    protected function createInvoice($order, $liqPayStatus)
    {
        if (!$order->canInvoice()) {
            return __('Error during creation of invoice.');
        }

        $invoice = $this->_invoiceService->prepareInvoice($order);
        $invoice->register()->pay();
        $transactionSave = $this->_transaction->addObject(
            $invoice
        )->addObject(
            $invoice->getOrder()
        );
        $transactionSave->save();

        if ($liqPayStatus == LiqPay::STATUS_SANDBOX) {
            return __('Invoice #%1 created (sandbox).', $invoice->getIncrementId());
        }
        return __('Invoice #%1 created.', $invoice->getIncrementId());
    }

    /**
     * @param array $options
     * @param string $key
     * @return array
     */
    protected function detailsOption(array $options, $key)
    {
        return isset($options[$key]) && is_array($options[$key]) ? $options[$key] : [];
    }
}
