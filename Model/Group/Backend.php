<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Group;

use InvalidArgumentException;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

class Backend extends Value
{
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly Catalog $catalog,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    public function beforeSave(): static
    {
        $value = $this->getValue();
        try {
            if ($this->getPath() === Rules::PATH . 'enabled' && in_array($value, ['0', '1', 0, 1], true)) {
                $this->setValue((string) $value);
            } elseif ($this->getPath() === Rules::PATH . 'groups' && ($value === null || is_string($value))) {
                $value = trim((string) $value);
                if (strlen($value) > 24000) {
                    throw new InvalidArgumentException('groups');
                }
                $records = Rules::decode($value);
                if ($value !== $this->getOldValue()) {
                    $this->validateMembership($records);
                }
                $this->setValue($value === '' ? '{}' : $value);
            } else {
                throw new InvalidArgumentException('groups');
            }
        } catch (InvalidArgumentException $error) {
            throw new LocalizedException(__('Invalid option group "%1".', $error->getMessage()), $error);
        }
        return parent::beforeSave();
    }

    private function validateMembership(array $records): void
    {
        if ($records === []) {
            return;
        }
        $catalog = $this->catalog->attributes(array_keys($records));
        foreach ($records as $attribute => $groups) {
            $options = array_keys($catalog[$attribute]['options'] ?? []);
            foreach ($groups as $id => $group) {
                if ($group['enabled'] && array_diff($group['members'], $options) !== []) {
                    throw new InvalidArgumentException("$id.members");
                }
            }
        }
    }
}
