<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    #[DataProvider('modes')]
    public function testSelectionModes(string $mode, string $codes, bool $expected): void
    {
        $config = $this->config(['multi_mode' => $mode, 'multi_attributes' => $codes]);
        self::assertSame($expected, $config->isMultiselect('color'));
    }

    public static function modes(): array
    {
        return [
            ['all', '', true],
            ['selected', 'size,color', true],
            ['selected', 'base_color', false],
            ['selected', '', false],
            ['none', 'color', false],
            ['invalid', 'color', false],
        ];
    }

    public function testLimitsAndCountInheritance(): void
    {
        $config = $this->config(['visible_limit' => '-4', 'search_threshold' => '7', 'show_counts' => 'inherit']);
        self::assertSame(0, $config->visibleLimit());
        self::assertSame(7, $config->searchThreshold());
        self::assertTrue($config->showCounts(true));
        self::assertFalse($config->showCounts(false));
        self::assertTrue($this->config(['show_counts' => 'yes'])->showCounts(false));
        self::assertFalse($this->config(['show_counts' => 'no'])->showCounts(true));
    }

    private function config(array $values): Config
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(static function ($path, $scope) use ($values) {
            self::assertSame(ScopeInterface::SCOPE_STORE, $scope);
            if ($path === 'kramkit_navigation/profiles/attributes') {
                return $values['profiles'] ?? null;
            }
            self::assertStringStartsWith('kramkit_navigation/general/', $path);
            return $values[basename($path)] ?? null;
        });
        return new Config($scope);
    }
}
