<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     Volodymyr Konstanchuk http://konstanchuk.com
 * @copyright  Copyright (c) 2017 The authors
 * @license    http://www.opensource.org/licenses/mit-license.html  MIT License
 */

namespace LiqpayMagento\LiqPay\Helper;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Store\Model\ScopeInterface;
use LiqpayMagento\LiqPay\Model\Payment as LiqPayPayment;
use Magento\Payment\Helper\Data as PaymentHelper;


class Data extends AbstractHelper
{
    const CMS_NAME = 'magento';
    const MODULE_NAME = 'LiqpayMagento_LiqPay';

    const XML_PATH_IS_ENABLED  = 'payment/liqpaymagento_liqpay/active';
    const XML_PATH_PUBLIC_KEY  = 'payment/liqpaymagento_liqpay/public_key';
    const XML_PATH_PRIVATE_KEY = 'payment/liqpaymagento_liqpay/private_key';
    const XML_PATH_TEST_MODE = 'payment/liqpaymagento_liqpay/sandbox';
    const XML_PATH_TEST_ORDER_SURFIX = 'payment/liqpaymagento_liqpay/sandbox_order_surfix';
    const XML_PATH_DESCRIPTION = 'payment/liqpaymagento_liqpay/description';
    const XML_PATH_SERVER_URL_OVERRIDE = 'payment/liqpaymagento_liqpay/server_url_override';
    /**
     * @var PaymentHelper
     */
    protected $_paymentHelper;

    /**
     * @var ProductMetadataInterface
     */
    protected $_productMetadata;

    /**
     * @var ModuleListInterface
     */
    protected $_moduleList;

    public function __construct(Context $context,
                                PaymentHelper $paymentHelper,
                                ProductMetadataInterface $productMetadata,
                                ModuleListInterface $moduleList)
    {
        parent::__construct($context);
        $this->_paymentHelper = $paymentHelper;
        $this->_productMetadata = $productMetadata;
        $this->_moduleList = $moduleList;
    }


    public function isEnabled()
    {
        if ($this->scopeConfig->getValue(
            self::XML_PATH_IS_ENABLED,
            ScopeInterface::SCOPE_STORE
        )
        ) {
            if ($this->getPublicKey() && $this->getPrivateKey()) {
                return true;
            } else {
                $this->_logger->error(__('The LiqpayMagento\LiqPay module is turned off, because public or private key is not set'));
            }
        }
        return false;
    }

    public function isTestMode()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_TEST_MODE,
            ScopeInterface::SCOPE_STORE
        );
    }

    public function getPublicKey()
    {
        return trim($this->scopeConfig->getValue(
            self::XML_PATH_PUBLIC_KEY,
            ScopeInterface::SCOPE_STORE
        ));
    }

    public function getPrivateKey()
    {
        return trim($this->scopeConfig->getValue(
            self::XML_PATH_PRIVATE_KEY,
            ScopeInterface::SCOPE_STORE
        ));
    }

    public function getTestOrderSurfix()
    {
        return trim($this->scopeConfig->getValue(
            self::XML_PATH_TEST_ORDER_SURFIX,
            ScopeInterface::SCOPE_STORE
        ));
    }

    public function getServerUrlOverride()
    {
        return trim((string)$this->scopeConfig->getValue(
            self::XML_PATH_SERVER_URL_OVERRIDE,
            ScopeInterface::SCOPE_STORE
        ));
    }

    public function getLiqPayDescription(?\Magento\Sales\Api\Data\OrderInterface $order = null)
    {
        $description = trim($this->scopeConfig->getValue(
            self::XML_PATH_DESCRIPTION,
            ScopeInterface::SCOPE_STORE
        ));
        $params = [
            '{order_id}' => $order->getIncrementId(),
        ];
        return strtr($description, $params);
    }

    public function checkOrderIsLiqPayPayment(\Magento\Sales\Api\Data\OrderInterface $order)
    {
        $method = $order->getPayment()->getMethod();
        $methodInstance = $this->_paymentHelper->getMethodInstance($method);
        return $methodInstance instanceof LiqPayPayment;
    }

    /**
     * Verify the LiqPay callback signature.
     *
     * The signature is ALWAYS verified before an order status may be changed:
     * a request with an invalid signature must never be able to modify an
     * order (anti-fraud). There is no way to turn this check off.
     *
     * When a public key is received (server_url / result_url POST), it must match
     * the configured one as well.
     *
     * @param string $data base64 "data" field as received from LiqPay
     * @param string|null $receivedPublicKey public_key from the decoded data, if any
     * @param string $receivedSignature signature field as received from LiqPay
     * @return bool
     */
    public function securityOrderCheck($data, $receivedPublicKey, $receivedSignature)
    {
        if ($receivedPublicKey !== null && $this->getPublicKey() !== $receivedPublicKey) {
            return false;
        }

        $privateKey = $this->getPrivateKey();
        $generatedSignature = base64_encode(sha1($privateKey . $data . $privateKey, 1));

        return hash_equals($generatedSignature, (string)$receivedSignature);
    }

    /**
     * Build integration metadata that is sent along with the checkout request.
     *
     * Values are resolved dynamically from the environment:
     *  - cms_name:       fixed CMS identifier ("magento")
     *  - cms_version:    current Magento version (ProductMetadata)
     *  - plugin_version: current module version (setup_version from module.xml)
     *
     * @return array{cms_name: string, cms_version: string, plugin_version: string}
     */
    public function getIntegrationMeta()
    {
        return [
            'cms_name'       => self::CMS_NAME,
            'cms_version'    => (string)$this->_productMetadata->getVersion(),
            'plugin_version' => (string)$this->getPluginVersion(),
        ];
    }

    /**
     * Resolve the current plugin version from the module registry.
     *
     * @return string
     */
    public function getPluginVersion()
    {
        $module = $this->_moduleList->getOne(self::MODULE_NAME);
        if (is_array($module) && !empty($module['setup_version'])) {
            return (string)$module['setup_version'];
        }
        return '';
    }

    public function getLogger()
    {
        return $this->_logger;
    }
}
