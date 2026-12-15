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

/**
 * Single source of truth for the LiqPay status -> Magento order state/status mapping.
 *
 * Magento state and status values are intentionally kept as plain strings so that
 * the class stays free of any dependency and can be used from any context.
 */
class OrderStatusResolver
{
    /**
     * Comment added to the order history when LiqPay sends a status we do not know about.
     */
    const UNKNOWN_STATUS_MESSAGE = 'Unexpected status from LiqPay server: %1';

    /**
     * LiqPay status => ['state' => Magento order state, 'status' => Magento order status,
     *                   'message' => order history comment]
     *
     * @var array
     */
    protected $_map = [
        // paid
        LiqPay::STATUS_SUCCESS => [
            'state'   => 'complete',
            'status'  => 'complete',
            'message' => 'Payment successful.',
        ],
        LiqPay::STATUS_SANDBOX => [
            'state'   => 'complete',
            'status'  => 'complete',
            'message' => 'Test payment successful (sandbox).',
        ],
        LiqPay::STATUS_SUBSCRIBED => [
            'state'   => 'complete',
            'status'  => 'complete',
            'message' => 'Subscription created.',
        ],
        LiqPay::STATUS_WAIT_RESERVE => [
            'state'   => 'complete',
            'status'  => 'complete',
            'message' => 'Payment successful, the money is reserved for a refund.',
        ],
        LiqPay::STATUS_WAIT_COMPENSATION => [
            'state'   => 'complete',
            'status'  => 'complete',
            'message' => 'Payment successful, waiting for the compensation batch.',
        ],

        // processing
        LiqPay::STATUS_PROCESSING => [
            'state'   => 'processing',
            'status'  => 'processing',
            'message' => 'The payment is being processed by LiqPay.',
        ],

        // canceled
        LiqPay::STATUS_CANCELED => [
            'state'   => 'canceled',
            'status'  => 'canceled',
            'message' => 'Payment canceled.',
        ],
        LiqPay::STATUS_UNSUBSCRIBED => [
            'state'   => 'canceled',
            'status'  => 'canceled',
            'message' => 'Subscription canceled.',
        ],
        LiqPay::STATUS_FAILURE => [
            'state'   => 'canceled',
            'status'  => 'canceled',
            'message' => 'Payment failed.',
        ],
        LiqPay::STATUS_ERROR => [
            'state'   => 'canceled',
            'status'  => 'canceled',
            'message' => 'Liqpay error.',
        ],

        // refunded
        LiqPay::STATUS_REVERSED => [
            'state'   => 'closed',
            'status'  => 'closed',
            'message' => 'Payment refunded.',
        ],

        // held
        LiqPay::STATUS_HOLD_WAIT => [
            'state'   => 'holded',
            'status'  => 'holded',
            'message' => 'The amount is held, waiting for the confirmation of the write-off.',
        ],

        // an action of the payer is required
        LiqPay::STATUS_TRY_AGAIN => [
            'state'   => 'pending_payment',
            'status'  => 'pending_payment',
            'message' => 'Payment failed, the payer can try to pay again.',
        ],
        LiqPay::STATUS_RECEIVER_VERIFY => [
            'state'   => 'pending_payment',
            'status'  => 'pending_payment',
            'message' => 'Waiting for the receiver to submit the additional data.',
        ],
        LiqPay::STATUS_P24_VERIFY => [
            'state'   => 'pending_payment',
            'status'  => 'pending_payment',
            'message' => 'Waiting for the payer to log in to Privat24.',
        ],
        LiqPay::STATUS_PHONE_VERIFY => [
            'state'   => 'pending_payment',
            'status'  => 'pending_payment',
            'message' => 'Waiting for the payer to confirm the phone number.',
        ],
        LiqPay::STATUS_CVV_VERIFY => [
            'state'   => 'pending_payment',
            'status'  => 'pending_payment',
            'message' => 'Waiting for the payer to enter the card CVV code.',
        ],
        LiqPay::STATUS_SENDERAPP_VERIFY => [
            'state'   => 'pending_payment',
            'status'  => 'pending_payment',
            'message' => 'Waiting for the payer to confirm the payment in the mobile application.',
        ],
        LiqPay::STATUS_SENDER_VERIFY => [
            'state'   => 'pending_payment',
            'status'  => 'pending_payment',
            'message' => 'Waiting for the payer to submit the additional data.',
        ],
        LiqPay::STATUS_SENDER_VERIFY_3DS_INFO => [
            'state'   => 'pending_payment',
            'status'  => 'pending_payment',
            'message' => 'Waiting for the payer to submit the additional data for the 3DS verification.',
        ],
        LiqPay::STATUS_3DS_VERIFY => [
            'state'   => 'pending_payment',
            'status'  => 'pending_payment',
            'message' => 'Waiting for the 3DS verification of the payer.',
        ],

        // waiting for an external event
        LiqPay::STATUS_CASH_WAIT => [
            'state'   => 'new',
            'status'  => 'pending',
            'message' => 'Waiting for the cash payment in a self-service terminal.',
        ],
        LiqPay::STATUS_INVOICE_WAIT => [
            'state'   => 'new',
            'status'  => 'pending',
            'message' => 'The invoice has been created, waiting for the payment.',
        ],
        LiqPay::STATUS_WAIT_ACCEPT => [
            'state'   => 'new',
            'status'  => 'pending',
            'message' => 'Waiting for accepting from the buyer side.',
        ],
        LiqPay::STATUS_WAIT_CARD => [
            'state'   => 'new',
            'status'  => 'pending',
            'message' => 'Waiting for setting refund card number into your Liqpay shop.',
        ],
        LiqPay::STATUS_WAIT_SECURE => [
            'state'   => 'new',
            'status'  => 'pending',
            'message' => 'Waiting for verification from the Liqpay side.',
        ],
        LiqPay::STATUS_WAIT_LC => [
            'state'   => 'new',
            'status'  => 'pending',
            'message' => 'The letter of credit has been created, waiting for the delivery confirmation.',
        ],
        LiqPay::STATUS_WAIT_LC_ARBITRATION => [
            'state'   => 'new',
            'status'  => 'pending',
            'message' => 'The letter of credit is under arbitration on the LiqPay side.',
        ],
        LiqPay::STATUS_WAIT_QR => [
            'state'   => 'new',
            'status'  => 'pending',
            'message' => 'Waiting for the payer to scan the QR code.',
        ],
        LiqPay::STATUS_WAIT_SENDER => [
            'state'   => 'new',
            'status'  => 'pending',
            'message' => 'Waiting for the payment confirmation in the Privat24 application.',
        ],
    ];

    /**
     * Resolve a LiqPay status into the Magento order state, status and history comment.
     *
     * @param string|null $liqPayStatus
     * @return array|null ['state' => string, 'status' => string, 'message' => string]
     *                    or null when the status is unknown
     */
    public function resolve($liqPayStatus)
    {
        if (!is_string($liqPayStatus) || !isset($this->_map[$liqPayStatus])) {
            return null;
        }
        return $this->_map[$liqPayStatus];
    }

    /**
     * Whether the given LiqPay status is present in the mapping table.
     *
     * @param string|null $liqPayStatus
     * @return bool
     */
    public function isKnown($liqPayStatus)
    {
        return $this->resolve($liqPayStatus) !== null;
    }

    /**
     * Whether the given LiqPay status means that the money has been received.
     *
     * @param string|null $liqPayStatus
     * @return bool
     */
    public function isPaid($liqPayStatus)
    {
        $resolved = $this->resolve($liqPayStatus);
        return $resolved !== null && $resolved['state'] === 'complete';
    }

    /**
     * The whole mapping table, LiqPay status => ['state', 'status', 'message'].
     *
     * @return array
     */
    public function getMap()
    {
        return $this->_map;
    }
}
