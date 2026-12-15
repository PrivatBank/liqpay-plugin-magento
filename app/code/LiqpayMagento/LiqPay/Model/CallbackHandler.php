<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     Volodymyr Konstanchuk http://konstanchuk.com
 * @copyright  Copyright (c) 2017 The authors
 * @license    http://www.opensource.org/licenses/mit-license.html  MIT License
 */

namespace LiqpayMagento\LiqPay\Model;

use LiqpayMagento\LiqPay\Helper\Data as Helper;
use LiqpayMagento\LiqPay\Sdk\LiqPay;
use Magento\Sales\Model\Order;

/**
 * Single entry point for every LiqPay request that carries "data" and "signature"
 * (server_url POST, result_url POST and the REST endpoint).
 *
 * The signature is ALWAYS verified before an order status may be changed. A
 * request with an invalid signature never touches the order and is logged.
 * This is the shared, canonical implementation so that all payment scenarios
 * behave identically.
 */
class CallbackHandler
{
    /**
     * Signature of the "data" payload is invalid, or the public key does not match.
     */
    const RESULT_INVALID_SIGNATURE = 'invalid_signature';

    /**
     * Order referenced by the payload does not exist.
     */
    const RESULT_ORDER_NOT_FOUND = 'order_not_found';

    /**
     * Order exists but is not paid by the LiqPay payment method.
     */
    const RESULT_FOREIGN_PAYMENT = 'foreign_payment';

    /**
     * Signature is valid but LiqPay sent a status that is not in the mapping table;
     * the order state is intentionally left untouched.
     */
    const RESULT_UNKNOWN_STATUS = 'unknown_status';

    /**
     * The order status has been resolved and persisted.
     */
    const RESULT_UPDATED = 'updated';

    /**
     * @var Order
     */
    protected $_order;

    /**
     * @var LiqPay
     */
    protected $_liqPay;

    /**
     * @var Helper
     */
    protected $_helper;

    /**
     * @var OrderPaymentProcessor
     */
    protected $_orderPaymentProcessor;

    public function __construct(
        Order $order,
        LiqPay $liqPay,
        Helper $helper,
        OrderPaymentProcessor $orderPaymentProcessor
    ) {
        $this->_order = $order;
        $this->_liqPay = $liqPay;
        $this->_helper = $helper;
        $this->_orderPaymentProcessor = $orderPaymentProcessor;
    }

    /**
     * Verify the signature and, if valid, apply the LiqPay status to the order.
     *
     * This method CHANGES the order state in the database (through
     * OrderPaymentProcessor) only after a successful signature validation.
     *
     * @param string $data base64 "data" field as received from LiqPay
     * @param string $signature signature field as received from LiqPay
     * @return array {
     *     result:  one of the RESULT_* constants,
     *     order:   Order|null the affected order (loaded even on a foreign/unknown case),
     *     status:  string|null the LiqPay status from the payload,
     *     resolved: array|null the resolved Magento state/status mapping
     * }
     */
    public function handle($data, $signature)
    {
        $decodedData = $this->_liqPay->getDecodedData($data);
        if (!is_array($decodedData)) {
            $this->_helper->getLogger()->error(
                'LiqPay callback: unable to decode the "data" parameter.'
            );
            return $this->buildResult(self::RESULT_INVALID_SIGNATURE);
        }

        $orderId = $decodedData['order_id'] ?? null;
        $receivedPublicKey = $decodedData['public_key'] ?? null;
        $status = $decodedData['status'] ?? null;

        // ALWAYS CHECK the signature from the LiqPay server!!!!
        // DON'T delete this block, be careful of fraud!!!
        if (!$this->_helper->securityOrderCheck($data, $receivedPublicKey, $signature)) {
            $this->_helper->getLogger()->error(
                'LiqPay callback: security check failed, the order status is not changed.',
                ['order_id' => $orderId]
            );
            return $this->buildResult(self::RESULT_INVALID_SIGNATURE, null, $status);
        }

        if (empty($orderId)) {
            $this->_helper->getLogger()->error(
                'LiqPay callback: there is no "order_id" in the decoded data.'
            );
            return $this->buildResult(self::RESULT_ORDER_NOT_FOUND, null, $status);
        }

        $order = $this->_order->loadByIncrementId($orderId);
        if (!$order->getId()) {
            $this->_helper->getLogger()->error(
                'LiqPay callback: order not found.',
                ['order_id' => $orderId]
            );
            return $this->buildResult(self::RESULT_ORDER_NOT_FOUND, null, $status);
        }

        if (!$this->_helper->checkOrderIsLiqPayPayment($order)) {
            $this->_helper->getLogger()->error(
                'LiqPay callback: the order is paid by another payment method, the status is not changed.',
                ['order_id' => $orderId]
            );
            return $this->buildResult(self::RESULT_FOREIGN_PAYMENT, $order, $status);
        }

        $decoded = $decodedData;
        $paidDetails = [];
        if (!empty($decoded['sender_phone'])) {
            $paidDetails[] = __('Sender phone: %1.', $decoded['sender_phone']);
        }
        if (!empty($decoded['amount'])) {
            $paidDetails[] = __('Amount: %1.', $decoded['amount']);
        }
        if (!empty($decoded['currency'])) {
            $paidDetails[] = __('Currency: %1.', $decoded['currency']);
        }

        $extraDetails = [];
        if (!empty($decoded['transaction_id'])) {
            $extraDetails[] = __('LiqPay transaction id %1.', $decoded['transaction_id']);
        }

        $resolved = $this->_orderPaymentProcessor->process($order, $status, [
            'paid_details'               => $paidDetails,
            'extra_details'              => $extraDetails,
            'notify_customer_on_unknown' => true,
        ]);

        if ($resolved === null) {
            // Unknown status: the state is left untouched, just log it for the merchant.
            $this->_helper->getLogger()->error(
                'LiqPay callback: unexpected status from LiqPay server.',
                ['order_id' => $orderId, 'status' => $status]
            );
            return $this->buildResult(self::RESULT_UNKNOWN_STATUS, $order, $status);
        }

        $this->_helper->getLogger()->info(
            'LiqPay callback: order status updated successfully.',
            [
                'order_id'      => $orderId,
                'liqpay_status' => $status,
                'state'         => $resolved['state'],
                'status'        => $resolved['status'],
            ]
        );

        return $this->buildResult(self::RESULT_UPDATED, $order, $status, $resolved);
    }

    /**
     * @param string $result
     * @param Order|null $order
     * @param string|null $status
     * @param array|null $resolved
     * @return array
     */
    protected function buildResult($result, $order = null, $status = null, $resolved = null)
    {
        return [
            'result'   => $result,
            'order'    => $order,
            'status'   => $status,
            'resolved' => $resolved,
        ];
    }
}
