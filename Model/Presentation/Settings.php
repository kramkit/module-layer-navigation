<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Presentation;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class Settings
{
    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function placement(): string
    {
        return $this->option('presentation/placement', ['sidebar', 'top', 'both'], 'sidebar');
    }

    public function categoryAnchor(): string
    {
        return $this->option('category_tree/anchor', ['root', 'current', 'children'], 'current');
    }

    public function categoryMode(): string
    {
        return $this->option('category_tree/mode', ['single', 'multi'], 'single');
    }

    public function categoryDisplay(): string
    {
        return $this->option('category_tree/display', ['fold', 'flyout'], 'fold');
    }

    public function usesIndexedTree(): bool
    {
        return $this->flag('category_tree/enabled')
            && ($this->categoryMode() === 'multi' || $this->flag('category_tree/counts'))
            && $this->config->getValue('catalog/search/engine', ScopeInterface::SCOPE_STORE) === 'opensearch';
    }

    public function categoryCountLimit(): int
    {
        return $this->bounded('category_tree/count_limit', 500, 2000);
    }

    public function categoryView(): string
    {
        return $this->option('category_links/view', ['off', 'labels', 'images'], 'off');
    }

    public function flag(string $path): bool
    {
        return $this->value($path) === '1';
    }

    public function showCategoryLabels(): bool
    {
        return $this->value('category_links/show_labels') !== '0';
    }

    public function depth(): int
    {
        return $this->bounded('category_tree/depth', 2, 8);
    }

    public function imageSize(): int
    {
        return $this->bounded('category_links/image_size', 100, 600);
    }

    public function pageSize(): int
    {
        return $this->bounded('category_links/page_size', 4, 12);
    }

    /** @return list<int> */
    public function excludedIds(): array
    {
        preg_match_all('/(?:^|[\s,])([1-9][0-9]*)(?=$|[\s,])/', $this->value('category_tree/exclude'), $matches);
        return array_values(array_unique(array_map('intval', $matches[1])));
    }

    private function option(string $path, array $options, string $default): string
    {
        $value = $this->value($path);
        return in_array($value, $options, true) ? $value : $default;
    }

    private function bounded(string $path, int $default, int $max): int
    {
        $value = $this->value($path);
        return ctype_digit($value) && (int) $value > 0 ? min((int) $value, $max) : $default;
    }

    private function value(string $path): string
    {
        return trim((string) $this->config->getValue('kramkit_navigation/' . $path, ScopeInterface::SCOPE_STORE));
    }
}
