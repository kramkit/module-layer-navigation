<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Config\SettingsBackend;
use KramKit\LayerNavigation\Model\Config\SettingsValidator;
use KramKit\LayerNavigation\Model\Source\Counts;
use KramKit\LayerNavigation\Model\Source\MultiMode;
use KramKit\LayerNavigation\Model\Source\Sort;
use Magento\Config\Model\Config\Source\Yesno;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    private const PATH = 'kramkit_navigation/general/';

    #[DataProvider('acceptedSettings')]
    public function testValidSettingsAreNormalized(string $field, mixed $value, string $expected): void
    {
        self::assertSame($expected, $this->validator()->normalize(self::PATH . $field, $value));
    }

    public static function acceptedSettings(): array
    {
        return [
            'enable' => ['enabled', '1', '1'],
            'disable swatches' => ['swatches', 0, '0'],
            'all attributes' => ['multi_mode', 'all', 'all'],
            'selected attributes' => ['multi_mode', 'selected', 'selected'],
            'single selection' => ['multi_mode', 'none', 'none'],
            'inherit product counts' => ['show_counts', 'inherit', 'inherit'],
            'show product counts' => ['show_counts', 'yes', 'yes'],
            'hide product counts' => ['show_counts', 'no', 'no'],
            'sort by position' => ['sort', 'position', 'position'],
            'sort by name' => ['sort', 'name', 'name'],
            'sort by count' => ['sort', 'count', 'count'],
            'disabled search' => ['search_threshold', '00', '0'],
            'visible limit' => ['visible_limit', 12, '12'],
            'largest limit' => ['visible_limit', (string) PHP_INT_MAX, (string) PHP_INT_MAX],
            'empty form value' => ['multi_attributes', '', ''],
            'empty form array' => ['multi_attributes', [], ''],
            'unset list' => ['multi_attributes', null, ''],
            'attribute form array' => ['multi_attributes', ['color', 'size', 'color'], 'color,size'],
            'comma-separated attributes' => ['multi_attributes', 'color, size_2, color', 'color,size_2'],
        ];
    }

    #[DataProvider('rejectedSettings')]
    public function testInvalidSettingsThrowMagentoValidationError(string $field, mixed $value): void
    {
        $this->expectException(LocalizedException::class);

        $this->validator()->normalize(self::PATH . $field, $value);
    }

    public static function rejectedSettings(): array
    {
        return [
            'out-of-range flag' => ['enabled', '2'],
            'boolean flag' => ['swatches', true],
            'unknown selection mode' => ['multi_mode', 'any'],
            'array setting' => ['multi_mode', ['all']],
            'unknown count setting' => ['show_counts', '1'],
            'unknown sort' => ['sort', 'label'],
            'negative number' => ['search_threshold', '-1'],
            'fractional number' => ['visible_limit', '1.5'],
            'too large for PHP integer' => ['visible_limit', PHP_INT_MAX . '0'],
            'empty required number' => ['visible_limit', ''],
            'invalid attribute code' => ['multi_attributes', 'color,1size'],
            'oversized attribute code' => ['multi_attributes', str_repeat('a', 61)],
            'embedded empty attribute code' => ['multi_attributes', 'color,,size'],
            'nested attribute array' => ['multi_attributes', ['color', ['size']]],
            'invalid attribute-list type' => ['multi_attributes', false],
            'unknown setting' => ['missing', ''],
        ];
    }

    public function testBackendNormalizesSubmittedMultiselectBeforeSave(): void
    {
        $context = $this->createStub(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createStub(ManagerInterface::class));
        $backend = new SettingsBackend(
            $context,
            new Registry(),
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(TypeListInterface::class),
            $this->validator()
        );
        $backend->setPath(self::PATH . 'multi_attributes');
        $backend->setValue(['size', 'color']);

        self::assertSame($backend, $backend->beforeSave());
        self::assertSame('size,color', $backend->getValue());
    }

    public function testShortcutsAreAStoreScopedBoolean(): void
    {
        $validator = $this->validator();
        $path = 'kramkit_navigation/interaction/shortcuts';
        self::assertSame('1', $validator->normalize($path, 1));
        self::assertSame('0', $validator->normalize($path, '0'));
        $this->expectException(LocalizedException::class);
        $validator->normalize($path, 'sometimes');
    }

    private function validator(): SettingsValidator
    {
        return new SettingsValidator(new Yesno(), new MultiMode(), new Counts(), new Sort());
    }
}
