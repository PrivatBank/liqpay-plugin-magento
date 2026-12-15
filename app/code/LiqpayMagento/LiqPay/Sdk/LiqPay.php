<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     Volodymyr Konstanchuk http://konstanchuk.com
 * @copyright  Copyright (c) 2017 The authors
 * @license    http://www.opensource.org/licenses/mit-license.html  MIT License
 */

namespace LiqpayMagento\LiqPay\Sdk;

/** extends official LiqPay Sdk */
class LiqPay extends \LiqPay
{
    const VERSION = '3';
    const TEST_MODE_SURFIX_DELIM = '-';

    // success
    const STATUS_SUCCESS           = 'success';
    const STATUS_WAIT_COMPENSATION = 'wait_compensation';
    const STATUS_SUBSCRIBED        = 'subscribed';
    const STATUS_WAIT_RESERVE      = 'wait_reserve';
    // processing
    const STATUS_PROCESSING  = 'processing';

    // failure
    const STATUS_FAILURE      = 'failure';
    const STATUS_ERROR        = 'error';
    const STATUS_CANCELED     = 'canceled';
    const STATUS_UNSUBSCRIBED = 'unsubscribed';

    // wait
    const STATUS_WAIT_SECURE          = 'wait_secure';
    const STATUS_WAIT_ACCEPT          = 'wait_accept';
    const STATUS_WAIT_CARD            = 'wait_card';
    const STATUS_HOLD_WAIT            = 'hold_wait';
    const STATUS_CASH_WAIT            = 'cash_wait';
    const STATUS_INVOICE_WAIT         = 'invoice_wait';
    const STATUS_WAIT_LC              = 'wait_lc';
    const STATUS_WAIT_LC_ARBITRATION  = 'wait_lc_arbitration';
    const STATUS_WAIT_QR              = 'wait_qr';
    const STATUS_WAIT_SENDER          = 'wait_sender';

    // verification required from the payer side
    const STATUS_TRY_AGAIN              = 'try_again';
    const STATUS_RECEIVER_VERIFY        = 'receiver_verify';
    const STATUS_P24_VERIFY             = 'p24_verify';
    const STATUS_PHONE_VERIFY           = 'phone_verify';
    const STATUS_CVV_VERIFY             = 'cvv_verify';
    const STATUS_SENDERAPP_VERIFY       = 'senderapp_verify';
    const STATUS_SENDER_VERIFY          = 'sender_verify';
    const STATUS_SENDER_VERIFY_3DS_INFO = 'sender_verify_3ds_info';
    const STATUS_3DS_VERIFY             = '3ds_verify';

    // reversed
    const STATUS_REVERSED    = 'reversed';
    
    // sandbox
    const STATUS_SANDBOX     = 'sandbox';

    protected $_helper;

    public function __construct(
        \LiqpayMagento\LiqPay\Helper\Data $helper
    )
    {
        $this->_helper = $helper;
        if ($helper->isEnabled()) {
            $publicKey = $helper->getPublicKey();
            $privateKey = $helper->getPrivateKey();
            parent::__construct($publicKey, $privateKey);
        }
    }

    protected function prepareParams($params)
    {
//        if (!isset($params['sandbox'])) {
//            $params['sandbox'] = (int)$this->_helper->isTestMode();
//        }
        if (!isset($params['version'])) {
            $params['version'] = static::VERSION;
        }
        if (!isset($params['integration_meta'])) {
            $params['integration_meta'] = $this->_helper->getIntegrationMeta();
        }
//        if (isset($params['order_id']) && $this->_helper->isTestMode()) {
//            $surfix = $this->_helper->getTestOrderSurfix();
//            if (!empty($surfix)) {
//                $params['order_id'] .= self::TEST_MODE_SURFIX_DELIM . $surfix;
//            }
//        }
        return $params;
    }

    public function getHelper()
    {
        return $this->_helper;
    }

    public function getSupportedCurrencies()
    {
        return $this->_supportedCurrencies;
    }

    public function api($path, $params = array(), $timeout = 5)
    {
        $params = $this->prepareParams($params);
        return parent::api($path, $params, $timeout);
    }

    public function cnb_form($params)
    {
        $params = $this->prepareParams($params);
        return parent::cnb_form($params);
    }

    public function getDecodedData($data)
    {
        return json_decode(base64_decode($data), true, 1024);
    }

    public function checkSignature($signature, $data)
    {
        $privateKey = $this->_helper->getPrivateKey();
        $generatedSignature = base64_encode(sha1($privateKey . $data . $privateKey, 1));
        
        return $signature == $generatedSignature;
    }
}
