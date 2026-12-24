<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Management;

use KramKit\LayerNavigation\Api\Data\RecordInterface;
use Magento\Framework\Api\AbstractSimpleObject;

class Record extends AbstractSimpleObject implements RecordInterface
{
    public function getKey(): string
    {
        return (string) $this->_get('key');
    }

    public function setKey(string $key): RecordInterface
    {
        return $this->setData('key', $key);
    }

    public function getPayload(): string
    {
        return (string) $this->_get('payload');
    }

    public function setPayload(string $payload): RecordInterface
    {
        return $this->setData('payload', $payload);
    }
}
