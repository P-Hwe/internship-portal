<?php
declare(strict_types=1);

namespace Tests\Feature;

use Status;
use Tests\Support\Browser;
use Tests\Support\FeatureTestCase;
use Tests\Support\Factory;

/**
 * Jornada completa pelo navegador: cadastro da empresa -> convênio -> aprovação -> vaga -> mural.
 * Cada passo confere o que o usuário vê E o que ficou gravado no banco.
 */
final class CompanyJourneyTest extends FeatureTestCase
{
    private function registration(array $o = []): array
    {
        return $o + [
            'cnpj' => '11.222.333/0001-81', 'razao_social' => 'Verde Ágil Tecnologia Ltda', 'nome' => 'Verde Ágil',
            'segmento' => 'Tecnologia da Informação', 'porte' => 'Pequena empresa',
            'descricao' => 'Empresa de tecnologia que desenvolve sistemas para o varejo e recebe estagiários.',
            'site' => 'verdeagil.example', 'linkedin' => '', 'link_principal' => 'site',
            'cep' => '07011-000', 'logradouro' => 'Rua das Flores', 'numero' => '100', 'complemento' => 'Sala 2', 'bairro' => 'Centro', 'cidade' => 'Guarulhos', 'uf' => 'SP',
            'responsavel' => 'Marina Souza', 'cargo' => 'Analista de RH', 'telefone' => '(11) 98877-6655', 'celular' => '', 'email_contato' => '',
            'email' => 'rh@verdeagil.example', 'senha' => 'senha-forte-1', 'senha2' => 'senha-forte-1', 'aceite_termos' => '1', 'aceite_privacidade' => '1',
            'termo' => new \CURLFile(Factory::pdfFile(), 'application/pdf', 'termo.pdf'),
        ];
    }

    public function testRegistrationRejectsAFakePdfAndSavesNothing(): void
    {
        $fake = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($fake, '<?php echo "pwned";');
        $res = (new Browser())->post('/empresa/cadastro', $this->registration(['termo' => new \CURLFile($fake, 'application/pdf', 'termo.pdf')]), '/empresa/cadastro');
        self::assertSame(200, $res->status);
        self::assertStringContainsString('Formato não permitido', $res->body);
        self::assertSame(0, (int) \Database::val('SELECT COUNT(*) FROM empresas'));
    }

    public function testRegistrationValidation(): void
    {
        $b = new Browser();
        $cases = [
            'CNPJ inválido' => [['cnpj' => '11.222.333/0001-82'], 'CNPJ inválido'],
            'senha fraca' => [['senha' => '12345678', 'senha2' => '12345678'], 'letras e números'],
            'sem aceite' => [['aceite_termos' => ''], 'aceitar os termos'],
            'UF inválida' => [['uf' => 'XX'], 'Escolha o estado'],
            'LinkedIn falso' => [['linkedin' => 'https://evil.example/x'], 'LinkedIn da empresa'],
        ];
        foreach ($cases as $name => [$bad, $message]) {
            $res = $b->post('/empresa/cadastro', $this->registration($bad), '/empresa/cadastro');
            self::assertSame(200, $res->status, $name);
            self::assertStringContainsString('ui-alert-danger', $res->body, $name);
            self::assertStringContainsString($message, $res->body, $name);
        }
        self::assertSame(0, (int) \Database::val('SELECT COUNT(*) FROM empresas'));
    }

    public function testFullJourneyFromRegistrationToTheJobBoard(): void
    {
        $root = Factory::admin(['email' => 'coord@test.local']);
        $company = new Browser();
        $admin = new Browser();
        $student = new Browser();

        // 1. Cadastro
        $res = $company->post('/empresa/cadastro', $this->registration(), '/empresa/cadastro', true);
        self::assertStringContainsString('Cadastro enviado', $res->body);
        $row = \Database::one("SELECT * FROM empresas WHERE cnpj = '11222333000181'");
        self::assertSame(Status::E_PENDENTE, $row['status']);
        self::assertSame('https://verdeagil.example', $row['site']);
        self::assertSame('11988776655', $row['telefone']);
        self::assertFileExists(ROOT_PATH . '/storage/termos/' . $row['termo_arquivo']);
        $id = (int) $row['id'];
        self::assertSame(1, (int) \Database::val("SELECT COUNT(*) FROM emails_log WHERE destinatario = 'coord@test.local'"), 'Coordenação foi avisada');

        // 2. Empresa pendente não publica
        self::assertSame(302, $company->get('/painel/vagas/nova')->status);
        self::assertSame(404, $student->get('/empresa/' . $id)->status);

        // 3. Admin não aprova sem convênio; anexa o convênio; aprova
        $admin->loginAdmin($root['email']);
        self::assertStringContainsString('Verde Ágil', $admin->get('/admin/aprovacoes')->body);
        self::assertSame(200, $admin->get('/admin/termo/' . $id)->status);
        $admin->post('/admin/acao', ['tipo' => 'empresa', 'acao' => 'aprovar', 'id' => $id, 'ret' => 'admin'], '/admin');
        self::assertSame(Status::E_PENDENTE, $this->row('empresas', $id)['status'], 'Sem convênio não aprova');
        $admin->post('/admin/empresas/' . $id . '/convenio', ['convenio' => new \CURLFile(Factory::pdfFile(), 'application/pdf', 'convenio.pdf')], '/admin');
        self::assertNotNull($this->row('empresas', $id)['convenio_arquivo']);
        $admin->post('/admin/acao', ['tipo' => 'empresa', 'acao' => 'aprovar', 'id' => $id, 'ret' => 'admin'], '/admin');
        self::assertSame(Status::E_APROVADA, $this->row('empresas', $id)['status']);

        // 4. Empresa publica uma vaga: vai para análise e não aparece no mural
        $company->post('/painel/vagas/nova', Factory::jobForm(['titulo' => 'Estágio em Suporte de TI']), '/painel');
        $job = \Database::one("SELECT * FROM vagas WHERE titulo = 'Estágio em Suporte de TI'");
        self::assertSame(Status::V_AGUARDANDO, $job['status']);
        self::assertSame(410, $student->get('/vaga/' . $job['id'])->status);
        self::assertStringNotContainsString('Estágio em Suporte de TI', $student->get('/')->body);

        // 5. Rejeitar exige motivo; aprovar coloca no ar
        $admin->post('/admin/acao', ['tipo' => 'vaga', 'acao' => 'rejeitar', 'id' => $job['id'], 'motivo' => 'x', 'ret' => 'admin'], '/admin');
        self::assertSame(Status::V_AGUARDANDO, $this->row('vagas', (int) $job['id'])['status']);
        $admin->post('/admin/acao', ['tipo' => 'vaga', 'acao' => 'aprovar', 'id' => $job['id'], 'ret' => 'admin'], '/admin');
        self::assertSame(Status::V_APROVADA, $this->row('vagas', (int) $job['id'])['status']);
        self::assertStringContainsString('Estágio em Suporte de TI', $student->get('/')->body);
        $page = $student->get('/vaga/' . $job['id']);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Verde Ágil', $page->body);

        // 6. Editar a vaga aprovada tira do ar até nova aprovação
        $company->post('/painel/vagas/' . $job['id'] . '/editar', Factory::jobForm(['titulo' => 'Estágio em Suporte e Redes']), '/painel');
        $edited = $this->row('vagas', (int) $job['id']);
        self::assertSame(Status::V_AGUARDANDO, $edited['status']);
        self::assertSame(2, (int) $edited['versao']);
        self::assertSame(410, $student->get('/vaga/' . $job['id'])->status);

        // 7. Encerrar: só aprovadas; vira histórico público
        $admin->post('/admin/acao', ['tipo' => 'vaga', 'acao' => 'aprovar', 'id' => $job['id'], 'ret' => 'admin'], '/admin');
        $company->post('/painel/vagas/' . $job['id'] . '/encerrar', ['id' => $job['id']], '/painel');
        self::assertSame(Status::V_ENCERRADA, $this->row('vagas', (int) $job['id'])['status']);
        self::assertStringNotContainsString('Estágio em Suporte e Redes', $student->get('/')->body);
        self::assertStringContainsString('Estágio em Suporte e Redes', $student->get('/encerradas')->body);
    }

    public function testBlockingACompanyTakesItsJobsOfflineAndLogsItOut(): void
    {
        $root = Factory::admin();
        $c = Factory::company(['email' => 'rh@alfa.test']);
        $job = Factory::job((int) $c['id'], ['titulo' => 'Vaga da Alfa']);
        $company = new Browser();
        $company->loginCompany('rh@alfa.test');
        $admin = new Browser();
        $admin->loginAdmin($root['email']);

        $admin->post('/admin/acao', ['tipo' => 'empresa', 'acao' => 'bloquear', 'id' => $c['id'], 'motivo' => 'Teste de bloqueio', 'ret' => 'admin'], '/admin');
        self::assertSame(Status::E_BLOQUEADA, $this->row('empresas', (int) $c['id'])['status']);
        self::assertSame(302, $company->get('/painel')->status, 'Sessão da empresa cai na hora');
        self::assertSame(410, (new Browser())->get('/vaga/' . $job['id'])->status, 'Vaga existe mas está indisponível');
        self::assertStringNotContainsString('Vaga da Alfa', (new Browser())->get('/')->body);

        $admin->post('/admin/acao', ['tipo' => 'empresa', 'acao' => 'desbloquear', 'id' => $c['id'], 'ret' => 'admin'], '/admin');
        self::assertSame(200, (new Browser())->get('/vaga/' . $job['id'])->status);
    }

    public function testCsvExportNeutralizesFormulas(): void
    {
        $root = Factory::admin();
        $c = Factory::company();
        Factory::job((int) $c['id'], ['titulo' => '=HYPERLINK("http://x")']);
        $admin = new Browser();
        $admin->loginAdmin($root['email']);
        $csv = $admin->get('/admin/exportar?tipo=vagas')->body;
        self::assertStringStartsWith("\xEF\xBB\xBFCódigo;Título", $csv);
        self::assertStringContainsString("'=HYPERLINK", $csv);
        self::assertDoesNotMatchRegularExpression('/;"?=HYPERLINK/', $csv);
    }
}
