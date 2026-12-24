<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Config;
use Magento\Framework\App\ResourceConnection;
use Zend_Db_Expr;

final class AdaptiveUsage
{
    private const MAX_ROWS = 10000;

    public function __construct(private readonly ResourceConnection $resource, private readonly Config $eav)
    {
    }

    /** @return array<int, array<string, int>> Priorities by exact category and then attribute code. */
    public function priorities(int $store, string $firstDay, string $today, int $minimum): array
    {
        $selected = $this->rows($store, $firstDay, $today);
        if (!$selected || count($selected) > self::MAX_ROWS) {
            return [];
        }
        $uses = [];
        foreach ($selected as $row) {
            $category = (int) $row['category_id'];
            // Count each attribute once when multiple options were selected.
            $attributes = [];
            foreach (explode(',', $row['selection']) as $pair) {
                $id = (int) explode(':', $pair, 2)[0];
                if ($id > 0) {
                    $attributes[$id] = true;
                }
            }
            foreach (array_keys($attributes) as $id) {
                $uses[$category][$id] = ($uses[$category][$id] ?? 0) + (int) $row['verified_uses'];
            }
        }
        unset($selected);
        $priorities = $codes = [];
        foreach ($uses as $category => $counts) {
            $eligible = [];
            foreach ($counts as $id => $count) {
                if ($count >= $minimum) {
                    $code = $this->attributeCode($id, $codes);
                    if ($code !== null) {
                        $eligible[$code] = $count;
                    }
                }
            }
            if (count($eligible) < 2) {
                continue;
            }
            // Persist comparable priorities so pure volume changes leave listing caches intact.
            $volumes = array_unique(array_values($eligible), SORT_NUMERIC);
            sort($volumes, SORT_NUMERIC);
            $ranks = array_flip($volumes);
            foreach ($eligible as $code => $count) {
                $priorities[$category][$code] = $ranks[$count] + 1;
            }
            ksort($priorities[$category], SORT_STRING);
        }
        ksort($priorities, SORT_NUMERIC);
        return $priorities;
    }

    private function rows(int $store, string $firstDay, string $today): array
    {
        $connection = $this->resource->getConnection();
        $query = $connection->select()
            ->from($this->resource->getTableName(Usage::SETS), [
                'category_id', 'selection', 'verified_uses' => new Zend_Db_Expr('SUM(verified_uses)'),
            ])
            ->where('store_id = ?', $store)
            ->where('day >= ?', $firstDay)
            ->where('day < ?', $today)
            ->where('verified_uses > ?', 0)
            ->group(['category_id', 'selection'])
            ->limit(self::MAX_ROWS + 1);
        return $connection->fetchAll($query);
    }

    private function attributeCode(int $id, array &$codes): ?string
    {
        if (!array_key_exists($id, $codes)) {
            $attribute = $this->eav->getAttribute(Product::ENTITY, $id);
            $codes[$id] = $attribute instanceof Attribute
                && (int) $attribute->getId() === $id
                && Attributes::supports($attribute)
                ? (string) $attribute->getAttributeCode()
                : null;
        }
        return $codes[$id];
    }
}
