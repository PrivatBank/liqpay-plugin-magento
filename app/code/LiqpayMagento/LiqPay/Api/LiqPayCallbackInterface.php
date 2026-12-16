<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     PrivatBank
 * @copyright  Copyright (c) 2026 PrivatBank
 */

namespace LiqpayMagento\LiqPay\Api;


interface LiqPayCallbackInterface
{
    /**
     * @api
     * @return null
     */
    public function callback();
}