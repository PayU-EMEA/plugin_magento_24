<?php

namespace PayU\PaymentGateway\Setup\Patch\Data;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class EncryptCredentials implements DataPatchInterface
{
    private const PATHS = [
        'payment/payu/second_key',
        'payment/payu/client_secret',
        'payment/payu/sandbox_second_key',
        'payment/payu/sandbox_client_secret',
    ];

    private ModuleDataSetupInterface $moduleDataSetup;
    private EncryptorInterface $encryptor;

    public function __construct(
        ModuleDataSetupInterface $moduleDataSetup,
        EncryptorInterface $encryptor
    ) {
        $this->moduleDataSetup = $moduleDataSetup;
        $this->encryptor = $encryptor;
    }

    public function apply()
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');
        $select = $connection->select()
            ->from($table, ['config_id', 'value'])
            ->where('path IN (?)', self::PATHS);

        foreach ($connection->fetchAll($select) as $row) {
            $value = (string)$row['value'];
            if ($value === '' || preg_match('/^\d+:\d+:/', $value) === 1) {
                continue;
            }

            $connection->update(
                $table,
                ['value' => $this->encryptor->encrypt($value)],
                ['config_id = ?' => $row['config_id'], 'value = ?' => $value]
            );
        }

        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
