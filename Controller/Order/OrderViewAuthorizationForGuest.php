<?php
namespace PayU\PaymentGateway\Controller\Order;

use Magento\Sales\Controller\AbstractController\OrderViewAuthorization;
use PayU\PaymentGateway\Model\GuestOrderToken;

class OrderViewAuthorizationForGuest extends OrderViewAuthorization
{
    /**
     * @var \Magento\Framework\App\RequestInterface
     */
    protected $request;

    private GuestOrderToken $guestOrderToken;

    /**
     * @param \Magento\Customer\Model\Session $customerSession
     * @param \Magento\Sales\Model\Order\Config $orderConfig
     * @param \Magento\Framework\App\RequestInterface $request
     * @param GuestOrderToken $guestOrderToken
     */
    public function __construct(
        \Magento\Customer\Model\Session $customerSession,
        \Magento\Sales\Model\Order\Config $orderConfig,
        \Magento\Framework\App\RequestInterface $request,
        GuestOrderToken $guestOrderToken
    ) {
        $this->request = $request;
        $this->guestOrderToken = $guestOrderToken;

        parent::__construct($customerSession, $orderConfig);
    }
    /**
     * {@inheritdoc}
     */
    public function canView(\Magento\Sales\Model\Order $order)
    {
        $requestHash = $this->request->getParam('hash', null);

        $availableStatuses = $this->orderConfig->getVisibleOnFrontStatuses();

        if ($order->getCustomerId() === null
            && $this->customerSession->getCustomerId() === null
            && $requestHash !== null
            && in_array($order->getStatus(), $availableStatuses, true)
            && $this->guestOrderToken->validate($order, $requestHash)
        ) {
            return true;
        }

        return parent::canView($order);
    }
}
