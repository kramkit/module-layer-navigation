<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\AllProducts\RouteSuffix;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class Settings
{
    private const PATH = 'kramkit_navigation/brands/';

    public function __construct(private readonly ScopeConfigInterface $config, private readonly Config $navigation)
    {
    }

    public function prefix(): string
    {
        $value = $this->value('route_prefix');
        return \KramKit\LayerNavigation\Model\AllProducts\Config::isRouteKey($value) ? $value : 'brands';
    }

    public function directoryPage(): string
    {
        return $this->value('directory_page');
    }

    public function directoryPath(): string
    {
        return $this->prefix() . $this->suffix();
    }

    public function landingPath(string $slug): string
    {
        return $this->prefix() . '/' . $slug . $this->suffix();
    }

    public function landingSlug(string $path): ?string
    {
        $prefix = $this->prefix() . '/';
        $suffix = $this->suffix();
        $pattern = '~^' . preg_quote($prefix, '~') . '([a-z0-9-]+-[1-9][0-9]*)' . preg_quote($suffix, '~') . '$~D';
        return preg_match($pattern, $path, $parts) === 1 ? $parts[1] : null;
    }

    private function suffix(): string
    {
        return RouteSuffix::normalize($this->value('url_suffix'));
    }

    public function enabled(): bool
    {
        return $this->navigation->isEnabled() && $this->flag('enabled');
    }

    public function linkLabel(): string
    {
        $label = $this->value('link_label');
        return $label !== '' ? $label : (string) __('Brands');
    }

    public function menuPosition(): string
    {
        return $this->value('menu_position') === 'first' ? 'first' : 'last';
    }

    public function excludeEmptySitemap(): bool
    {
        return $this->value('exclude_empty_sitemap') !== '0';
    }

    public function popupEnabled(): bool
    {
        return $this->enabled() && $this->flag('popup') && $this->flag('show_menu');
    }

    public function popupShowsEmpty(): bool
    {
        $value = $this->value('popup_empty');
        return $value === '' ? $this->flag('show_empty') : $value === '1';
    }

    public function logoDimensions(string $placement): array
    {
        return [
            $this->dimension($placement . '_logo_width', $placement === 'popup' ? 120 : 100),
            $this->dimension($placement . '_logo_height', $placement === 'popup' ? 80 : 60),
        ];
    }

    public function showsProductTitle(bool $showsLogo): bool
    {
        $value = $this->value('show_product_title');
        return $value === '' ? $this->flag('show_product_logo') && !$showsLogo : $value === '1';
    }

    public function flag(string $field): bool
    {
        return $this->value($field) === '1';
    }

    public function attributeCode(?int $storeId = null): string
    {
        $code = $this->value('attribute', $storeId);
        return preg_match('/^[a-z][a-z0-9_]{0,59}$/D', $code) ? $code : '';
    }

    public function moreLimit(): int
    {
        $value = (int) $this->value('more_limit');
        return $value > 0 ? min($value, 12) : 7;
    }

    public function sortMode(): string
    {
        $mode = $this->value('sort');
        return $mode !== '' ? $mode : 'position';
    }

    public function usesOpenSearch(): bool
    {
        return $this->config->getValue('catalog/search/engine', ScopeInterface::SCOPE_STORE) === 'opensearch';
    }

    public function tooltip(string $location, array $brand): array
    {
        if (!$this->flag('tooltip_' . $location)) {
            return [];
        }
        return Text::tooltip($this->tooltipTemplate(), $brand);
    }

    public function tooltipTemplate(): string
    {
        return $this->value('tooltip_template') ?: '{short_description}';
    }

    public function relatedTitleTemplate(): string
    {
        return $this->value('more_title') ?: (string) __('More from %1', '{brand_name}');
    }

    public function relatedTitle(array $brand): string
    {
        $template = $this->value('more_title');
        $title = Text::render($template, $brand);
        return $title !== '' ? $title : (string) __('More from %1', $brand['label']);
    }

    public function metadata(?int $storeId = null): array
    {
        try {
            return Metadata::decode($this->value('metadata', $storeId));
        } catch (\InvalidArgumentException) {
            return [];
        }
    }

    public function bucketLimit(): int
    {
        $limit = (int) $this->value('bucket_limit');
        return $limit > 0 && $limit <= 500 ? $limit : 500;
    }

    private function value(string $field, ?int $storeId = null): string
    {
        return trim((string) $this->config->getValue(self::PATH . $field, ScopeInterface::SCOPE_STORE, $storeId));
    }

    private function dimension(string $field, int $default): int|string
    {
        $value = $this->value($field);
        if (str_starts_with($field, 'listing_') && preg_match('/^(?:[1-9]|[1-9][0-9]|100)%$/D', $value)) {
            return $value;
        }
        return ctype_digit($value) && (int) $value > 0 && (int) $value <= 800 ? (int) $value : $default;
    }
}
