<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Scroll;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class Settings
{
    public const PATH = 'kramkit_navigation/scroll/';
    public const MODES = ['off', 'button', 'auto', 'auto_to_button', 'button_to_auto'];
    public const STYLES = ['inline', 'sticky', 'off'];
    public const APPEARANCES = ['neutral', 'accent', 'contrast'];
    public const MARKERS = ['plain', 'pill'];

    public function __construct(private readonly ScopeConfigInterface $scope)
    {
    }

    public function mode(bool $mobile): string
    {
        return $this->choice($mobile ? 'mobile' : 'desktop', self::MODES, 'off');
    }

    public function configuration(): array
    {
        $extras = [];
        foreach (Customization::FIELDS as $key) {
            $value = $this->value($key);
            $extras[$key] = Customization::valid($key, $value) ? $value : '';
        }
        return $extras + [
            'desktop' => $this->mode(false),
            'mobile' => $this->mode(true),
            'transition' => max(1, min(8, (int) ($this->value('transition') ?: '3'))),
            'markers' => $this->flag('page_markers', true),
            'counter' => $this->flag('show_counter', true),
            'appearance' => $this->choice('appearance', self::APPEARANCES, 'neutral'),
            'markerStyle' => $this->choice('marker_style', self::MARKERS, 'plain'),
            'desktopInfo' => $this->choice('desktop_info', self::STYLES, 'inline'),
            'mobileInfo' => $this->choice('mobile_info', self::STYLES, 'inline'),
            'previous' => $this->value('previous_label') ?: (string) __('Load previous products'),
            'next' => $this->value('next_label') ?: (string) __('Load more products'),
        ];
    }

    private function choice(string $key, array $values, string $fallback): string
    {
        $value = $this->value($key);
        return in_array($value, $values, true) ? $value : $fallback;
    }

    private function flag(string $key, bool $fallback): bool
    {
        return match ($this->value($key)) {
            '0' => false,
            '1' => true,
            default => $fallback,
        };
    }

    private function value(string $key): string
    {
        $value = $this->scope->getValue(self::PATH . $key, ScopeInterface::SCOPE_STORE);
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
