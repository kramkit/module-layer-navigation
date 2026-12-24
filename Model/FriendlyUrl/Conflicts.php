<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;

final class Conflicts
{
    private array $routes = [];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function exists(Codec $codec, string $base, string $candidate): bool
    {
        if ($base === $candidate) {
            return false;
        }
        $store = (int) $this->stores->getStore()->getId();
        $prefix = $codec->prefix($base);
        if (!isset($this->routes[$store][$prefix])) {
            $this->routes[$store][$prefix] = $this->find($prefix, $store);
        }
        return isset($this->routes[$store][$prefix][$this->key($candidate)]);
    }

    private function find(string $prefix, int $store): array
    {
        $connection = $this->resource->getConnection();
        $like = addcslashes($prefix, '\\_%') . '%';
        $rewrites = $connection->select()
            ->from($this->resource->getTableName('url_rewrite'), ['request_path'])
            ->where('store_id = ?', $store)
            ->where('request_path LIKE ?', $like);
        $cms = $connection->select()
            ->from(['p' => $this->resource->getTableName('cms_page')], ['identifier'])
            ->join(['s' => $this->resource->getTableName('cms_page_store')], 'p.page_id = s.page_id', [])
            ->where('s.store_id IN (?)', [0, $store])
            ->where('p.is_active = ?', 1)
            ->where('p.identifier LIKE ?', $like);
        $paths = [...$connection->fetchCol($rewrites), ...$connection->fetchCol($cms)];
        $keys = array_map($this->key(...), $paths);
        return array_fill_keys($keys, true);
    }

    private function key(string $path): string
    {
        return mb_strtolower(rawurldecode(rtrim($path, '/')));
    }
}
