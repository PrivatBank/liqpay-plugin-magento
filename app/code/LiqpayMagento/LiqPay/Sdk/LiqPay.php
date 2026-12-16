<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     PrivatBank
 * @copyright  Copyright (c) 2026 PrivatBank
 *
 * LIQPAY API       https://www.liqpay.ua/documentation/en
 */

namespace LiqpayMagento\LiqPay\Sdk;

use LiqpayMagento\LiqPay\Helper\Data as Helper;

/**
 * LiqPay API client. Keys are read from the module configuration on demand.
 */
class LiqPay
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

    const API_URL      = 'https://www.liqpay.ua/api/';
    const CHECKOUT_URL = 'https://www.liqpay.ua/api/3/checkout';

    protected $_supportedCurrencies = ['EUR', 'USD', 'UAH'];

    protected $_supportedLangs = ['uk', 'ru', 'en'];

    protected $_button_translations = [
        'ru' => 'Оплатить',
        'uk' => 'Сплатити',
        'en' => 'Pay',
    ];

    /**
     * @var Helper
     */
    protected $_helper;

    /**
     * @var CurlRequester
     */
    protected $_curlRequester;

    /**
     * @var int|null
     */
    protected $_server_response_code = null;

    public function __construct(
        Helper $helper,
        CurlRequester $curlRequester
    ) {
        $this->_helper = $helper;
        $this->_curlRequester = $curlRequester;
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

    /**
     * Call API method.
     *
     * @param string $path
     * @param array $params
     * @param int $timeout
     * @return mixed
     * @throws \InvalidArgumentException
     */
    public function api($path, $params = [], $timeout = 5)
    {
        $params = $this->check_required_params($this->prepareParams($params));
        $privateKey = $this->getPrivateKey();
        $data = $this->encode_params($params);
        $signature = $this->str_to_sign($privateKey . $data . $privateKey);
        $postfields = http_build_query([
            'data' => $data,
            'signature' => $signature,
        ]);

        $serverOutput = $this->_curlRequester->make_curl_request(self::API_URL . $path, $postfields, $timeout);
        if ($serverOutput == null) {
            return ['error' => 'Invalid URL or connection timeout'];
        }
        $this->_server_response_code = $this->_curlRequester->get_response_code();
        return json_decode($serverOutput);
    }

    /**
     * Last API response HTTP code.
     *
     * @return int|null
     */
    public function get_response_code()
    {
        return $this->_server_response_code;
    }

    /**
     * Build the checkout form (HTML) for the payer redirect.
     *
     * @param array $params
     * @return string
     * @throws \InvalidArgumentException
     */
    public function cnb_form($params)
    {
        $language = 'uk';
        if (isset($params['language']) && in_array($params['language'], $this->_supportedLangs)) {
            $language = $params['language'];
        }

        $params = $this->cnb_params($this->prepareParams($params));
        $privateKey = $this->getPrivateKey();
        $data = $this->encode_params($params);
        $signature = $this->str_to_sign($privateKey . $data . $privateKey);

        return sprintf('
            <form method="POST" action="%s" accept-charset="utf-8">
                %s
                %s
                <script type="text/javascript" src="https://static.liqpay.ua/libjs/sdk_button.js"></script>
                <sdk-button label="%s" background="#77CC5D" onClick="submit()"></sdk-button>
            </form>
            ',
            self::CHECKOUT_URL,
            sprintf('<input type="hidden" name="%s" value="%s" />', 'data', $data),
            sprintf('<input type="hidden" name="%s" value="%s" />', 'signature', $signature),
            $this->_button_translations[$language]
        );
    }

    /**
     * Raw checkout data for a custom form.
     *
     * @param array $params
     * @return array
     * @throws \InvalidArgumentException
     */
    public function cnb_form_raw($params)
    {
        $params = $this->cnb_params($this->prepareParams($params));

        return [
            'url' => self::CHECKOUT_URL,
            'data' => $this->encode_params($params),
            'signature' => $this->cnb_signature($params),
        ];
    }

    /**
     * @param array $params
     * @return string
     * @throws \InvalidArgumentException
     */
    public function cnb_signature($params)
    {
        $params = $this->cnb_params($params);
        $privateKey = $this->getPrivateKey();

        return $this->str_to_sign($privateKey . $this->encode_params($params) . $privateKey);
    }

    /**
     * @param string $str
     * @return string
     */
    public function str_to_sign($str)
    {
        return base64_encode(sha1($str, true));
    }

    public function getDecodedData($data)
    {
        return json_decode(base64_decode($data), true, 1024);
    }

    /**
     * @return string
     * @throws \InvalidArgumentException
     */
    protected function getPublicKey()
    {
        $key = $this->_helper->getPublicKey();
        if (empty($key)) {
            throw new \InvalidArgumentException('public_key is empty');
        }
        return $key;
    }

    /**
     * @return string
     * @throws \InvalidArgumentException
     */
    protected function getPrivateKey()
    {
        $key = $this->_helper->getPrivateKey();
        if (empty($key)) {
            throw new \InvalidArgumentException('private_key is empty');
        }
        return $key;
    }

    protected function check_required_params($params)
    {
        $params['public_key'] = $this->getPublicKey();

        if (!isset($params['version'])) {
            throw new \InvalidArgumentException('version is null');
        }

        if (!isset($params['action'])) {
            throw new \InvalidArgumentException('action is null');
        }
        return $params;
    }

    protected function cnb_params($params)
    {
        $params = $this->check_required_params($params);

        if (!isset($params['amount'])) {
            throw new \InvalidArgumentException('amount is null');
        }

        if (!isset($params['currency'])) {
            throw new \InvalidArgumentException('currency is null');
        }
        if (!in_array($params['currency'], $this->_supportedCurrencies)) {
            throw new \InvalidArgumentException('currency is not supported');
        }

        if (!isset($params['description'])) {
            throw new \InvalidArgumentException('description is null');
        }

        return $params;
    }

    protected function encode_params($params)
    {
        return base64_encode(json_encode($params));
    }
}
