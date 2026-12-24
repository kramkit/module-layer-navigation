<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

use InvalidArgumentException;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

final class LegacyPaths
{
    public function __construct(private readonly ScopeConfigInterface $scope)
    {
    }

    public static function decode(string $input): array
    {
        if (strlen($input) > 60000) {
            throw new InvalidArgumentException('legacy');
        }
        $map = [];
        foreach (preg_split('/\R/', trim($input)) as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $pair = array_map('trim', explode('=>', $line));
            if (count($pair) !== 2 || !Syntax::base($pair[0]) || !self::target($pair[1])) {
                throw new InvalidArgumentException('legacy #' . ($index + 1));
            }
            $origin = rawurldecode($pair[0]);
            if (isset($map[$origin]) || $origin === rawurldecode($pair[1])) {
                throw new InvalidArgumentException('legacy #' . ($index + 1));
            }
            $map[$origin] = $pair[1];
        }
        if (array_intersect(array_map('rawurldecode', $map), array_keys($map))) {
            throw new InvalidArgumentException('legacy');
        }
        return $map;
    }

    private static function target(string $path): bool
    {
        return strlen($path) <= 1800 && !str_contains($path, '..') && !str_contains($path, '//')
            && preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_.~+,%\/-]*$/uD', $path) === 1
            && !preg_match('/%(?![0-9a-f]{2})|%(?:2f|5c|25|00|0a|0d)/i', $path);
    }

    public function targetPath(string $path): ?string
    {
        if (!str_starts_with($path, '/') || !Syntax::base(substr($path, 1))) {
            return null;
        }
        $rules = $this->scope->getValue(Syntax::PATH . 'legacy', ScopeInterface::SCOPE_STORE);
        if (
            !$rules || !$this->scope->isSetFlag(Syntax::PATH . 'enabled', ScopeInterface::SCOPE_STORE)
            || !$this->scope->isSetFlag('kramkit_navigation/general/enabled', ScopeInterface::SCOPE_STORE)
        ) {
            return null;
        }
        try {
            return self::decode((string) $rules)[rawurldecode(substr($path, 1))] ?? null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
