<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Analytics\ListingProof;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ListingProofTest extends TestCase
{
    public function testProofIsBoundToOneRenderedSelectionAndServerReceipt(): void
    {
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(
            static fn (string $input) => hash_hmac('sha256', $input, 'test')
        );
        $signer = new ListingProof($encryptor);
        $applied = ['color' => ['4', '5'], 'size' => ['8'], 'price' => ['0-20']];
        $proof = $signer->issue(1, 3, $applied);
        $values = [['attribute' => 'color', 'option' => 4], ['attribute' => 'size', 'option' => 8]];
        $receipt = $signer->receipt($proof, 1, 3, $values);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $receipt);
        self::assertSame($receipt, $signer->receipt($proof, 1, 3, array_reverse($values)));
        self::assertNotSame($receipt, $signer->receipt($signer->issue(1, 3, $applied), 1, 3, $values));
        self::assertNull($signer->receipt($proof, 2, 3, $values));
        self::assertNull($signer->receipt($proof, 1, 0, $values));
        self::assertNull($signer->receipt($proof, 1, 3, [['attribute' => 'color', 'option' => 8]]));
        self::assertNull($signer->receipt($proof, 1, 3, [['attribute' => 'size', 'option' => '8']]));
        self::assertNull($signer->receipt($proof, 1, 3, []));
        self::assertSame('', $signer->issue(1, 3, ['price' => ['0-20']]));
        foreach (['', null, [], 'invalid', str_repeat('a', 8193), $proof . 'x'] as $invalid) {
            self::assertNull($signer->receipt($invalid, 1, 3, $values));
        }
    }

    public function testExpiryAndSigningErrorsCannotContributeToTheDailyOrder(): void
    {
        $signer = $this->createStub(EncryptorInterface::class);
        $signer->method('hash')->willReturn('verified');
        $service = new ListingProof($signer);
        $selection = [['attribute' => 'size', 'option' => 8]];
        foreach ([time() - 301, time() + 60] as $issued) {
            $proof = base64_encode(json_encode([
                'issued' => $issued, 'receipt' => str_repeat('a', 32), 'choices' => ['size' => [8]],
            ], JSON_THROW_ON_ERROR)) . '.verified';
            self::assertNull($service->receipt($proof, 1, 3, $selection));
        }
        $offline = $this->createStub(EncryptorInterface::class);
        $offline->method('hash')->willThrowException(new RuntimeException());
        $service = new ListingProof($offline);
        self::assertSame('', $service->issue(1, 3, ['size' => [8]]));
        self::assertNull($service->receipt($proof, 1, 3, $selection));
    }
}
