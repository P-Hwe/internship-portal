<?php
declare(strict_types=1);

namespace Tests\Unit;

use CompanyForm;
use Paginator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Funções de formatação e validação do config.php usadas em formulários e telas. */
final class HelpersTest extends TestCase
{
    public static function money(): array
    {
        return [
            'brasileiro' => ['1.500,50', 1500.5],
            'com R$' => ['R$ 2.000,00', 2000.0],
            'ponto decimal' => ['1500.50', 1500.5],
            'inteiro' => ['900', 900.0],
            'vazio' => ['', null],
            'texto' => ['abc', null],
            'negativo' => ['-5', null],
        ];
    }

    #[DataProvider('money')]
    public function testParseMoney(string $in, ?float $expected): void
    {
        self::assertSame($expected, parse_dinheiro($in));
    }

    public function testMoneyAndPhoneFormatting(): void
    {
        self::assertSame('R$ 1.500,50', dinheiro(1500.5));
        self::assertSame('A combinar', dinheiro(null));
        self::assertSame('11 90000-1234', fone_fmt('(11) 90000-1234'));
        self::assertSame('11 2000-1234', fone_fmt('1120001234'));
    }

    public function testSummaryUsesFirstThreeLinesAndCutsOnWordBoundary(): void
    {
        self::assertSame('Um. Dois. Três.', resumo_da_descricao("Um.\n\nDois.\nTrês.\nQuatro."));
        $long = resumo_da_descricao(str_repeat('palavra ', 60), 3, 50);
        self::assertLessThanOrEqual(51, mb_strlen($long));
        self::assertStringEndsWith('…', $long);
        self::assertStringNotContainsString('palavr…', $long, 'Não corta no meio da palavra');
    }

    public function testInitialsHandleAccents(): void
    {
        self::assertSame('ÉS', iniciais('élio  silva'));
        self::assertSame('V', iniciais('Verde'));
    }

    public function testUploadUrlOnlyAcceptsFilesInsideUploads(): void
    {
        self::assertSame(BASE_URL . 'public/uploads/logos/abc123.png', url_upload('public/uploads/logos/abc123.png'));
        self::assertNull(url_upload('public/uploads/../../.env'));
        self::assertNull(url_upload('public/uploads/logos/x.php'));
        self::assertNull(url_upload('https://evil.example/x.png'));
        self::assertNull(url_upload(null));
    }

    public function testCleanPostTrimsAndDropsNonStrings(): void
    {
        self::assertSame(['a' => 'x', 'dias' => ['seg', 'ter']], limpar_post(['a' => '  x ', 'dias' => [' seg', '', 'ter ', ['nested']]]));
    }

    public function testRemainingDaysText(): void
    {
        self::assertSame('Último dia', dias_txt(0));
        self::assertSame('1 dia restante', dias_txt(1));
        self::assertSame('Encerrada há 3 dias', dias_txt(-3));
    }

    public function testStrongPassword(): void
    {
        self::assertTrue(CompanyForm::passwordStrong('abc12345'));
        self::assertFalse(CompanyForm::passwordStrong('12345678'), 'só números');
        self::assertFalse(CompanyForm::passwordStrong('abcdefgh'), 'só letras');
        self::assertFalse(CompanyForm::passwordStrong('ab1'), 'curta');
    }

    public function testPaginatorClampsPage(): void
    {
        self::assertSame([0, 1, 1], Paginator::calc(0, 5, 10), 'Sem itens: página 1');
        self::assertSame([20, 3, 3], Paginator::calc(25, 99, 10), 'Página além do fim vira a última');
        self::assertSame([0, 1, 3], Paginator::calc(25, -4, 10));
    }
}
