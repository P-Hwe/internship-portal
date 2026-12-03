<?php
declare(strict_types=1);

namespace Tests\Unit;

use Cnpj;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CnpjTest extends TestCase
{
    public static function valid(): array
    {
        return [
            'numérico com máscara' => ['11.222.333/0001-81'],
            'numérico sem máscara' => ['11222333000181'],
            'alfanumérico oficial (IN RFB 2.229/2024)' => ['12.ABC.345/01DE-35'],
            'alfanumérico em minúsculas' => ['12abc34501de35'],
        ];
    }

    #[DataProvider('valid')]
    public function testAcceptsValidCnpj(string $cnpj): void
    {
        self::assertTrue(Cnpj::isValid($cnpj));
    }

    public static function invalid(): array
    {
        return [
            'dígito verificador errado' => ['11.222.333/0001-82'],
            'DV alfanumérico errado' => ['12.ABC.345/01DE-36'],
            'letra no DV' => ['12.ABC.345/01DE-3A'],
            'todos iguais' => ['00.000.000/0000-00'],
            'curto' => ['1122233300018'],
            'vazio' => [''],
        ];
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalidCnpj(string $cnpj): void
    {
        self::assertFalse(Cnpj::isValid($cnpj));
    }

    public function testCompleteGeneratesCheckDigitsThatValidate(): void
    {
        $full = Cnpj::complete('K7P2M9Q1R0AB');
        self::assertSame(14, strlen($full));
        self::assertTrue(Cnpj::isValid($full));
    }

    public function testCleanAndFormat(): void
    {
        self::assertSame('12ABC34501DE35', Cnpj::clean('12.abc.345/01de-35'));
        self::assertSame('11.222.333/0001-81', Cnpj::format('11222333000181'));
        self::assertSame('123', Cnpj::format('123'), 'Valor incompleto volta sem máscara');
    }
}
