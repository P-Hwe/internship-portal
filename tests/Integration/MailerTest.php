<?php
declare(strict_types=1);

namespace Tests\Integration;

use Database;
use Mailer;
use Tests\Support\DatabaseTestCase;

final class MailerTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        putenv('MAIL_REDIRECT_TO');
        putenv('MAIL_DRIVER');
        putenv('SMTP_HOST');
        parent::tearDown();
    }

    private function lastMailFile(): string
    {
        $files = glob(ROOT_PATH . '/storage/mail/*.html') ?: [];
        sort($files);
        return (string) file_get_contents((string) end($files));
    }

    public function testRedirectSendsEverythingToOneAddressAndMasksTheRealOne(): void
    {
        putenv('MAIL_REDIRECT_TO=caixa@teste.test');
        self::assertTrue(Mailer::send('fulano@empresa.test', 'Vaga aprovada', '<p>oi</p>'));
        $mail = $this->lastMailFile();
        self::assertStringContainsString('Para: caixa@teste.test', $mail);
        self::assertStringContainsString('[para f***@empresa.test] Vaga aprovada', $mail);
        self::assertStringNotContainsString('fulano@empresa.test', $mail, 'O destinatário real não pode aparecer');
        self::assertSame('caixa@teste.test', Database::val('SELECT destinatario FROM emails_log ORDER BY id DESC LIMIT 1'));
    }

    public function testInvalidRedirectIsIgnored(): void
    {
        putenv('MAIL_REDIRECT_TO=nao-e-email');
        self::assertNull(Mailer::redirectTo());
        Mailer::send('fulano@empresa.test', 'Assunto', '<p>oi</p>');
        self::assertStringContainsString('Para: fulano@empresa.test', $this->lastMailFile());
    }

    public function testLongAccentedSubjectIsFoldedAndDecodesBack(): void
    {
        $s = '[para r***@ifsp.edu.br] Vaga editada aguarda nova aprovação: Estágio em Análise e Desenvolvimento de Sistemas – manhã';
        $enc = Mailer::assunto($s);
        foreach (explode("\r\n", $enc) as $i => $line) {
            self::assertLessThanOrEqual(76 - ($i === 0 ? 9 : 0), strlen($line), 'Linha do assunto longa demais: ' . $line);
        }
        self::assertSame($s, mb_decode_mimeheader($enc));
    }

    public function testPlainTextVersionKeepsTextAndLinks(): void
    {
        $html = Mailer::layout('Vaga aprovada', '<p>A vaga <strong>Estágio &amp; TI</strong> foi aprovada.</p>', ['Ver vaga no site', 'https://vagas.test/vaga/1']);
        $t = Mailer::texto($html);
        self::assertStringNotContainsString('<', $t);
        self::assertStringContainsString('A vaga Estágio & TI foi aprovada.', $t);
        self::assertStringContainsString('Ver vaga no site: https://vagas.test/vaga/1', $t);
    }

    public function testBodyHasTextAndHtmlAlternatives(): void
    {
        [$type, $body] = Mailer::corpo('<p>Olá, mundo</p>');
        self::assertMatchesRegularExpression('/^multipart\/alternative; boundary="(b[0-9a-f]{24})"$/', $type);
        preg_match('/boundary="([^"]+)"/', $type, $m);
        self::assertSame(2, substr_count($body, "--{$m[1]}\r\nContent-Type: "));
        self::assertStringContainsString('text/plain; charset=UTF-8', $body);
        self::assertStringContainsString('text/html; charset=UTF-8', $body);
        self::assertStringEndsWith("--{$m[1]}--\r\n", $body);
        self::assertStringContainsString(base64_encode('Olá, mundo'), str_replace("\r\n", '', $body));
    }

    public function testSmtpFailureIsReportedAndLogged(): void
    {
        putenv('MAIL_DRIVER=smtp');
        putenv('SMTP_HOST=127.0.0.1');
        putenv('SMTP_PORT=1');
        self::assertFalse(Mailer::send('fulano@empresa.test', 'Assunto', '<p>oi</p>'));
        putenv('SMTP_PORT');
        self::assertSame(1, Mailer::$failures);
        self::assertStringContainsString('não conectou', (string) Mailer::$lastError);
        self::assertSame('falha', Database::val('SELECT status FROM emails_log ORDER BY id DESC LIMIT 1'));
    }
}
