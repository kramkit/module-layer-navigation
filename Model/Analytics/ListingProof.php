<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Analytics;

use Magento\Framework\Encryption\EncryptorInterface;
use Throwable;

/** Bind one usage receipt to the nonempty listing Magento actually rendered. */
final class ListingProof
{
    private const MAX_AGE = 300;
    private const MAX_LENGTH = 8192;

    public function __construct(private readonly EncryptorInterface $encryptor)
    {
    }

    public function issue(int $store, int $category, array $applied): string
    {
        $choices = [];
        foreach ($applied as $code => $values) {
            if (!is_string($code) || !preg_match('/^[a-z][a-z0-9_]{0,59}$/D', $code)) {
                continue;
            }
            foreach ($values as $value) {
                if (ctype_digit((string) $value) && (int) $value > 0) {
                    $choices[$code][] = (int) $value;
                }
            }
        }
        if (!$choices) {
            return '';
        }
        try {
            $payload = base64_encode(json_encode([
                'issued' => time(), 'receipt' => bin2hex(random_bytes(16)), 'choices' => $choices,
            ], JSON_THROW_ON_ERROR));
            $proof = $payload . '.' . $this->signature($store, $category, $payload);
            return strlen($proof) <= self::MAX_LENGTH ? $proof : '';
        } catch (Throwable) {
            // Ranking is optional. A missing signing key must not block a listing.
            return '';
        }
    }

    public function receipt(mixed $proof, int $store, int $category, mixed $selection): ?string
    {
        if (
            !is_string($proof) || $proof === '' || strlen($proof) > self::MAX_LENGTH
            || !is_array($selection) || !$selection || count($selection) > 32
        ) {
            return null;
        }
        [$payload, $signature] = array_pad(explode('.', $proof, 2), 2, '');
        try {
            if ($signature === '' || !hash_equals($this->signature($store, $category, $payload), $signature)) {
                return null;
            }
            $data = json_decode(base64_decode($payload, true), true, 5, JSON_THROW_ON_ERROR);
            $age = time() - $data['issued'];
            if ($age < 0 || $age > self::MAX_AGE) {
                return null;
            }
            foreach ($selection as $item) {
                $code = $item['attribute'] ?? null;
                if (!is_string($code) || !in_array($item['option'] ?? null, $data['choices'][$code] ?? [], true)) {
                    return null;
                }
            }
            return $data['receipt'];
        } catch (Throwable) {
            return null;
        }
    }

    private function signature(int $store, int $category, string $payload): string
    {
        return $this->encryptor->hash("kramkit-navigation:listing:v1:$store:$category:$payload");
    }
}
