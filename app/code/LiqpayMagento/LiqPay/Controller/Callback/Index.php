<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     Volodymyr Konstanchuk http://konstanchuk.com
 * @copyright  Copyright (c) 2017 The authors
 * @license    http://www.opensource.org/licenses/mit-license.html  MIT License
 */

namespace LiqpayMagento\LiqPay\Controller\Callback;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\CsrfAwareActionInterface;
use LiqpayMagento\LiqPay\Model\CallbackHandler;
use Psr\Log\LoggerInterface;

/**
 * server_url endpoint (LiqPay server-to-server POST).
 *
 * The signature is always verified by the shared CallbackHandler before any
 * change to the order; requests with an invalid signature are rejected and
 * never change the order state.
 */
class Index extends Action implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @var LoggerInterface
     */
    protected $_logger;

    /**
     * @var JsonFactory
     */
    protected $_resultJsonFactory;

    /**
     * @var CallbackHandler
     */
    protected $_callbackHandler;

    public function __construct(
        Context $context,
        LoggerInterface $logger,
        JsonFactory $resultJsonFactory,
        CallbackHandler $callbackHandler
    ) {
        $this->_logger = $logger;
        $this->_resultJsonFactory = $resultJsonFactory;
        $this->_callbackHandler = $callbackHandler;
        parent::__construct($context);
    }

    public function execute()
    {
        $request = $this->getRequest();
        $data = $request->getPost('data');
        $signature = $request->getPost('signature');

        // smee.io перекодовує application/x-www-form-urlencoded в JSON при релеї,
        // тож для локального тестування через smee.io/ngrok додатково пробуємо сирий JSON-body.
        if (empty($data) || empty($signature)) {
            $decodedBody = json_decode((string)$request->getContent(), true);
            if (is_array($decodedBody)) {
                $data = $data ?: ($decodedBody['data'] ?? null);
                $signature = $signature ?: ($decodedBody['signature'] ?? null);
            }
        }

        if (empty($data) || empty($signature)) {
            $this->_logger->error('LiqPay callback: missing required parameters "data" and "signature".');
            return $this->errorResponse('Missing required parameters.', 400);
        }

        try {
            $result = $this->_callbackHandler->handle($data, $signature);
        } catch (\Exception $e) {
            $this->_logger->critical($e);
            return $this->errorResponse('Internal error.', 500);
        }

        switch ($result['result']) {
            case CallbackHandler::RESULT_INVALID_SIGNATURE:
                return $this->errorResponse('Signature is not valid.', 403);
            case CallbackHandler::RESULT_ORDER_NOT_FOUND:
            case CallbackHandler::RESULT_FOREIGN_PAYMENT:
                return $this->errorResponse('Order not found.', 400);
            default:
                $resultJson = $this->_resultJsonFactory->create();
                return $resultJson->setData(['status' => 'success']);
        }
    }

    /**
     * @param string $message
     * @param int $httpCode
     * @return Json
     */
    protected function errorResponse($message, $httpCode)
    {
        $resultJson = $this->_resultJsonFactory->create();
        $resultJson->setHttpResponseCode($httpCode);
        return $resultJson->setData(['status' => 'error', 'message' => $message]);
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
