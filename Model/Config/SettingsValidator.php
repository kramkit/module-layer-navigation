<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Config;

use KramKit\LayerNavigation\Model\Source\Counts;
use KramKit\LayerNavigation\Model\Source\Interaction;
use KramKit\LayerNavigation\Model\Source\MultiMode;
use KramKit\LayerNavigation\Model\Source\Sort;
use Magento\Config\Model\Config\Source\Yesno;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Eav\Model\Validator\Attribute\Code;
use Magento\Framework\Exception\LocalizedException;

final class SettingsValidator
{
    private const PATH = 'kramkit_navigation/general/';

    public function __construct(
        private readonly Yesno $yesNo,
        private readonly MultiMode $multiMode,
        private readonly Counts $counts,
        private readonly Sort $sort
    ) {
    }

    public function normalize(string $path, mixed $value): string
    {
        return match ($path) {
            'kramkit_navigation/interaction/desktop',
            'kramkit_navigation/interaction/mobile' => $this->option(
                $path,
                $value,
                (new Interaction())->toOptionArray()
            ),
            'kramkit_navigation/interaction/shortcuts',
            'kramkit_navigation/range/price_multi',
            'kramkit_navigation/special/select_variant',
            'kramkit_navigation/special/salable_quantity',
            'kramkit_navigation/special/kk_stock',
            'kramkit_navigation/special/kk_new',
            'kramkit_navigation/special/kk_sale',
            'kramkit_navigation/special/kk_rating' => $this->option($path, $value, $this->yesNo->toOptionArray()),
            'kramkit_navigation/interaction/scroll' => $this->option(
                $path,
                $value,
                (new \KramKit\LayerNavigation\Model\Source\ScrollTarget())->toOptionArray()
            ),
            self::PATH . 'enabled', self::PATH . 'swatches' => $this->option(
                $path,
                $value,
                $this->yesNo->toOptionArray()
            ),
            self::PATH . 'multi_mode' => $this->option($path, $value, $this->multiMode->toOptionArray()),
            self::PATH . 'show_counts' => $this->option($path, $value, $this->counts->toOptionArray()),
            self::PATH . 'sort' => $this->option($path, $value, $this->sort->toOptionArray()),
            self::PATH . 'search_threshold', self::PATH . 'visible_limit' => $this->nonNegativeInteger($path, $value),
            self::PATH . 'multi_attributes' => $this->attributeCodes($value),
            default => throw new LocalizedException(__('Invalid navigation setting "%1".', $path)),
        };
    }

    private function option(string $path, mixed $value, array $options): string
    {
        $allowed = array_map('strval', array_column($options, 'value'));
        if ((is_string($value) || is_int($value)) && in_array((string) $value, $allowed, true)) {
            return (string) $value;
        }

        throw new LocalizedException(__('Choose a valid option for "%1".', $path));
    }

    private function nonNegativeInteger(string $path, mixed $value): string
    {
        if ((is_string($value) || is_int($value)) && ctype_digit((string) $value)) {
            $digits = ltrim((string) $value, '0');
            $digits = $digits === '' ? '0' : $digits;
            if ((string) (int) $digits === $digits) {
                return $digits;
            }
        }

        throw new LocalizedException(__('Enter a whole number from 0 to %1 for "%2".', PHP_INT_MAX, $path));
    }

    private function attributeCodes(mixed $value): string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return '';
        }

        $codes = is_string($value) ? explode(',', $value) : $value;
        if (!is_array($codes)) {
            throw new LocalizedException(__('Enter a list of valid product attribute codes.'));
        }

        $normalized = [];
        foreach ($codes as $code) {
            $code = is_string($code) ? trim($code) : '';
            if (
                strlen($code) > Attribute::ATTRIBUTE_CODE_MAX_LENGTH
                || !preg_match(Code::VALIDATION_RULE_PATTERN, $code)
            ) {
                throw new LocalizedException(__('Enter a list of valid product attribute codes.'));
            }
            $normalized[] = $code;
        }

        return implode(',', array_unique($normalized));
    }
}
