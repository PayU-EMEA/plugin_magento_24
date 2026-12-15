<?php
namespace PayU\PaymentGateway\Model;

use Magento\Framework\App\DeploymentConfig;
use Magento\Sales\Model\Order;
use RuntimeException;

class GuestOrderToken
{
    private DeploymentConfig $deploymentConfig;

    public function __construct(DeploymentConfig $deploymentConfig)
    {
        $this->deploymentConfig = $deploymentConfig;
    }

    public function generate(Order $order): string
    {
        $keys = $this->getKeys();
        if (!$keys) {
            throw new RuntimeException('The deployment crypt key is not configured.');
        }

        return $this->sign($order, $keys[count($keys) - 1]);
    }

    public function validate(Order $order, $token): bool
    {
        if (!is_string($token)) {
            return false;
        }

        foreach ($this->getKeys() as $key) {
            if (hash_equals($this->sign($order, $key), $token)) {
                return true;
            }
        }

        return false;
    }

    private function getKeys(): array
    {
        return preg_split(
            '/\s+/',
            trim((string) $this->deploymentConfig->get('crypt/key')),
            -1,
            PREG_SPLIT_NO_EMPTY
        );
    }

    private function sign(Order $order, string $key): string
    {
        return hash_hmac(
            'sha256',
            $order->getCustomerEmail() . '|' . $order->getId() . '|' . $order->getCreatedAt(),
            $key
        );
    }
}
