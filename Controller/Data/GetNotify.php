<?php

namespace PayU\PaymentGateway\Controller\Data;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Webapi\Exception;
use Magento\Payment\Gateway\Command\CommandException;
use Magento\Sales\Api\Data\OrderInterface;
use PayU\PaymentGateway\Api\OrderByExtOrderIdResolverInterface;
use PayU\PaymentGateway\Api\OrderPaymentResolverInterface;
use PayU\PaymentGateway\Api\PayUConfigInterface;
use PayU\PaymentGateway\Model\PayUSupportedMethods;

class GetNotify implements HttpPostActionInterface, CsrfAwareActionInterface
{
    private PayUConfigInterface $payUConfig;
    private NotifyOrderProcessor $notifyOrderProcessor;
    private NotifyRefundProcessor $notifyRefundProcessor;
    private RawFactory $resultRawFactory;
    private RequestInterface $request;
    private OrderPaymentResolverInterface $paymentResolver;
    private OrderByExtOrderIdResolverInterface $extOrderIdResolver;

    public function __construct(
        RawFactory            $resultRawFactory,
        RequestInterface      $request,
        NotifyOrderProcessor  $notifyOrderProcessor,
        NotifyRefundProcessor $notifyRefundProcessor,
        PayUConfigInterface   $payUConfig,
        OrderPaymentResolverInterface $paymentResolver,
        OrderByExtOrderIdResolverInterface $extOrderIdResolver
    )
    {
        $this->resultRawFactory = $resultRawFactory;
        $this->request = $request;
        $this->notifyOrderProcessor = $notifyOrderProcessor;
        $this->notifyRefundProcessor = $notifyRefundProcessor;
        $this->payUConfig = $payUConfig;
        $this->paymentResolver = $paymentResolver;
        $this->extOrderIdResolver = $extOrderIdResolver;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->resultRawFactory->create();

        try {
            $rawBody = trim($this->request->getContent());
            $storeId = $this->initPayUConfig();
            $payUResultData = \OpenPayU_Order::consumeNotification($rawBody);
            $response = $payUResultData->getResponse();
            if (isset($response->order)) {
                $orderRetrieved = $response->order;
                if ($orderRetrieved->status === \OpenPayuOrderStatus::STATUS_PENDING) {
                    return $result;
                }
                $payment = $this->paymentResolver->getByTransactionTxnId($orderRetrieved->orderId);
                if ($payment === null) {
                    throw new CommandException(__('Payment does not exist'));
                }
                $this->validateOrder($payment->getOrder(), $storeId);
                $this->notifyOrderProcessor->process(
                    $orderRetrieved->status,
                    $orderRetrieved->orderId,
                    $orderRetrieved->totalAmount,
                    $this->getPaymentId($response)
                );
            } else if (isset($response->refund)) {
                $refundRetrieved = $response->refund;
                $order = $this->extOrderIdResolver->resolve($response->extOrderId);
                if (!$order) {
                    throw new CommandException(__('Order does not exist'));
                }
                $this->validateOrder($order, $storeId);
                $this->notifyRefundProcessor->process($refundRetrieved->status, $response->extOrderId);
            }
        } catch (\Exception $exception) {
            $result
                ->setHttpResponseCode(Exception::HTTP_BAD_REQUEST)
                ->setContents($exception->getMessage());
        }

        return $result;
    }

    /**
     * @param \stdClass $response
     *
     * @return null|string
     */
    private function getPaymentId($response)
    {
        if (property_exists($response, 'properties') && is_array($response->properties)) {
            foreach ($response->properties as $property) {
                if ($property->name === 'PAYMENT_ID') {
                    return $property->value;
                }
            }
        }

        return null;
    }

    private function validateOrder(OrderInterface $order, int $storeId): void
    {
        if ((int)$order->getStoreId() !== $storeId) {
            throw new CommandException(__('Order belongs to a different store'));
        }

        $payment = $order->getPayment();
        if (!$payment || !is_string($payment->getMethod())
            || !PayUSupportedMethods::isSupported($payment->getMethod())
        ) {
            throw new CommandException(__('Order payment method is not supported'));
        }
    }

    private function initPayUConfig(): int
    {
        $type = trim(strip_tags($this->request->getParam('type', '')));
        $store = (int)trim(strip_tags($this->request->getParam('store', '')));

        if (!PayUSupportedMethods::isSupported($type)) {
            throw new \Exception('Unknown type [' . $type . '].');
        }

        $this->payUConfig->setDefaultConfig($type, $store);

        return $store;
    }

    /**
     * @inheritdoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @inheritdoc
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
