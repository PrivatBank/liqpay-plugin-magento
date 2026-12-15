<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     Volodymyr Konstanchuk http://konstanchuk.com
 * @copyright  Copyright (c) 2017 The authors
 * @license    http://www.opensource.org/licenses/mit-license.html  MIT License
 */

namespace LiqpayMagento\LiqPay\Model;

use LiqpayMagento\LiqPay\Api\LiqPayCallbackInterface;
use LiqpayMagento\LiqPay\Helper\Data as Helper;
use Magento\Framework\App\RequestInterface;

/**
 * REST endpoint (/V1/liqpay/callback).
 *
 * Delegates to the shared CallbackHandler so that the signature is always
 * verified before the order status may change, exactly like the server_url
 * and result_url POST flows.
 */
class LiqPayCallback implements LiqPayCallbackInterface
{
    /**
     * @var Helper
     */
    protected $_helper;

    /**
     * @var RequestInterface
     */
    protected $_request;

    /**
     * @var CallbackHandler
     */
    protected $_callbackHandler;

    public function __construct(
        Helper $helper,
        RequestInterface $request,
        CallbackHandler $callbackHandler
    )
    {
        $this->_helper = $helper;
        $this->_request = $request;
        $this->_callbackHandler = $callbackHandler;
    }

    public function callback()
    {
        $post = $this->_request->getParams();
        if (!(isset($post['data']) && isset($post['signature']))) {
            $this->_helper->getLogger()->error(__('In the response from LiqPay server there are no POST parameters "data" and "signature"'));
            return null;
        }

        try {
            $this->_callbackHandler->handle($post['data'], $post['signature']);
        } catch (\Exception $e) {
            $this->_helper->getLogger()->critical($e);
        }

        return null;
    }
}
