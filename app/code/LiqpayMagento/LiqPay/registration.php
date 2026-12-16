<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     PrivatBank
 * @copyright  Copyright (c) 2026 PrivatBank
 */

use \Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(
    ComponentRegistrar::MODULE,
    'LiqpayMagento_LiqPay',
    __DIR__
);