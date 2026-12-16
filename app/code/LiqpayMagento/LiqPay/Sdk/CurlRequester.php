<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     PrivatBank
 * @copyright  Copyright (c) 2026 PrivatBank
 */

namespace LiqpayMagento\LiqPay\Sdk;

class CurlRequester
{
    /**
     * @var int|null
     */
    private $_server_response_code;

    /**
     * @param string $url
     * @param string $postfields
     * @param int $timeout
     * @return string
     */
    public function make_curl_request($url, $postfields, $timeout = 15)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postfields);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $server_output = curl_exec($ch);
        $this->_server_response_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($server_output === false) {
            $server_output = json_encode(['error' => 'Invalid URL or connection timeout']);
        }
        return $server_output;
    }

    /**
     * @return int|null
     */
    public function get_response_code()
    {
        return $this->_server_response_code;
    }
}
