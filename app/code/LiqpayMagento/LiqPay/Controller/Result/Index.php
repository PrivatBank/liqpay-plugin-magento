<?php

/**
 * LiqPay Extension for Magento 2
 *
 * @author     Volodymyr Konstanchuk http://konstanchuk.com
 * @copyright  Copyright (c) 2017 The authors
 * @license    http://www.opensource.org/licenses/mit-license.html  MIT License
 */

namespace LiqpayMagento\LiqPay\Controller\Result;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Checkout\Model\Session as CheckoutSession;
use LiqpayMagento\LiqPay\Helper\Data as Helper;
use LiqpayMagento\LiqPay\Model\CallbackHandler;
use LiqpayMagento\LiqPay\Model\OrderStatusResolver;

/**
 * result_url endpoint (the page the payer is returned to by LiqPay).
 *
 * Two scenarios, handled according to the common standard:
 *
 *  1. POST with "data" and "signature" — treated exactly like a server_url
 *     request: the signature is verified by the shared CallbackHandler and the
 *     order status is updated in the database only on a successful validation.
 *     The payer then sees a message describing the result.
 *
 *  2. Plain GET redirect (no "data"/"signature") — nothing is changed in the
 *     database. The current, actual order status is read from the database and
 *     shown to the payer.
 *
 * In both cases the payer is forwarded to the standard checkout success page.
 */
class Index extends Action implements HttpGetActionInterface, HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @var CheckoutSession
     */
    protected $_checkoutSession;

    /**
     * @var Helper
     */
    protected $_helper;

    /**
     * @var CallbackHandler
     */
    protected $_callbackHandler;

    /**
     * @var OrderStatusResolver
     */
    protected $_orderStatusResolver;

    public function __construct(
        Context $context,
        CheckoutSession $checkoutSession,
        Helper $helper,
        CallbackHandler $callbackHandler,
        OrderStatusResolver $orderStatusResolver
    ) {
        parent::__construct($context);
        $this->_checkoutSession = $checkoutSession;
        $this->_helper = $helper;
        $this->_callbackHandler = $callbackHandler;
        $this->_orderStatusResolver = $orderStatusResolver;
    }

    public function execute()
    {
        $request = $this->getRequest();
        $data = $request->getParam('data');
        $signature = $request->getParam('signature');

        if (!empty($data) && !empty($signature)) {
            $this->handlePostback($data, $signature);
        } else {
            $this->handleRedirect();
        }

        /** @var \Magento\Framework\Controller\Result\Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setPath('checkout/onepage/success');
        return $redirect;
    }

    /**
     * result_url with data/signature: verify the signature and update the order
     * in the database (shared CallbackHandler), then message the payer.
     *
     * @param string $data
     * @param string $signature
     * @return void
     */
    protected function handlePostback($data, $signature)
    {
        try {
            $result = $this->_callbackHandler->handle($data, $signature);
        } catch (\Exception $e) {
            $this->_helper->getLogger()->critical($e);
            $this->messageManager->addErrorMessage(
                __('We could not confirm your payment. Please contact us if the problem persists.')
            );
            return;
        }

        switch ($result['result']) {
            case CallbackHandler::RESULT_UPDATED:
                $this->addStatusMessage($result['status'], $result['resolved']);
                break;
            case CallbackHandler::RESULT_UNKNOWN_STATUS:
                $this->messageManager->addNoticeMessage(
                    __('Your payment is being processed. We will update your order shortly.')
                );
                break;
            case CallbackHandler::RESULT_INVALID_SIGNATURE:
            default:
                // Invalid signature or a problem with the order: nothing is changed
                // in the database (the CallbackHandler already logged the reason).
                $this->messageManager->addErrorMessage(
                    __('We could not confirm your payment. Please contact us if the problem persists.')
                );
                break;
        }
    }

    /**
     * Plain GET redirect: read the current order status from the database and
     * show it to the payer. Nothing is changed.
     *
     * @return void
     */
    protected function handleRedirect()
    {
        $order = $this->_checkoutSession->getLastRealOrder();
        if (!($order && $order->getId())) {
            return;
        }

        $state = $order->getState();
        if (in_array($state, ['complete', 'processing'], true)) {
            $this->messageManager->addSuccessMessage(__('Your payment was successful.'));
        } elseif ($state === 'canceled') {
            $this->messageManager->addErrorMessage(__('Your payment was not completed.'));
        } else {
            $this->messageManager->addNoticeMessage(
                __('Your payment is being processed. We will update your order shortly.')
            );
        }
    }

    /**
     * Build the payer-facing message from the resolved mapping of a just-applied status.
     *
     * @param string|null $liqPayStatus
     * @param array|null $resolved
     * @return void
     */
    protected function addStatusMessage($liqPayStatus, $resolved)
    {
        if (!is_array($resolved)) {
            $this->messageManager->addNoticeMessage(
                __('Your payment is being processed. We will update your order shortly.')
            );
            return;
        }

        $state = $resolved['state'];
        if ($state === 'complete') {
            $this->messageManager->addSuccessMessage(__('Your payment was successful.'));
        } elseif (in_array($state, ['canceled', 'closed'], true)) {
            $this->messageManager->addErrorMessage(__('Your payment was not completed.'));
        } else {
            $this->messageManager->addNoticeMessage(
                __('Your payment is being processed. We will update your order shortly.')
            );
        }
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
