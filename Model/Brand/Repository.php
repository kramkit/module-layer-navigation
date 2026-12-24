<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use Magento\Framework\App\ResourceConnection;

class Repository
{
    private const TABLE = 'kramkit_navigation_brand';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function get(int $storeId, ?int $optionId = null): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE), ['option_id', 'details', 'slider'])
            ->where('store_id = ?', $storeId);
        if ($optionId !== null) {
            $select->where('option_id = ?', $optionId);
        }
        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $id = (int) $row['option_id'];
            $details = $row['details'] === null
                ? []
                : Metadata::decode('{"' . $id . '":' . $row['details'] . '}')[$id] ?? [];
            if ($row['slider'] !== null) {
                $details['show_slider'] = (bool) $row['slider'];
            }
            $result[$id] = $details;
        }
        return $result;
    }

    public function save(int $storeId, int $optionId, array $details, ?bool $slider): void
    {
        $this->resource->getConnection()->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            [
                'store_id' => $storeId,
                'option_id' => $optionId,
                'details' => json_encode((object) $details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'slider' => $slider === null ? null : (int) $slider,
            ],
            ['details', 'slider']
        );
    }

    public function setSlider(int $storeId, array $optionIds, bool $enabled): void
    {
        $rows = [];
        sort($optionIds, SORT_NUMERIC);
        foreach ($optionIds as $id) {
            $rows[] = ['store_id' => $storeId, 'option_id' => $id, 'slider' => (int) $enabled];
        }
        $this->resource->getConnection()->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            $rows,
            ['slider']
        );
    }
}
