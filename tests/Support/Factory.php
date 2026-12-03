<?php
declare(strict_types=1);

namespace Tests\Support;

use Admin;
use Auth;
use Cnpj;
use Company;
use CompanyMember;
use Database;
use Status;

/** Cria registros direto no banco para montar cenários (sem passar pelos formulários). */
final class Factory
{
    public const PASSWORD = 'senha-teste-123';
    private static int $seq = 0;

    public static function admin(array $o = []): array
    {
        $n = ++self::$seq;
        $id = Admin::create($o['nome'] ?? "Admin $n", $o['email'] ?? "admin$n@test.local", $o['senha'] ?? self::PASSWORD, $o['papel'] ?? 'raiz', (bool) ($o['trocar_senha'] ?? false));
        if (isset($o['ativo'])) Admin::setActive($id, (bool) $o['ativo']);
        return Admin::findById($id);
    }

    /** Empresa com o responsável (usuário principal). Por padrão: aprovada e com convênio anexado. */
    public static function company(array $o = []): array
    {
        $n = ++self::$seq;
        $status = $o['status'] ?? Status::E_APROVADA;
        $email = $o['email'] ?? "rh$n@empresa$n.test";
        $hash = Auth::hash($o['senha'] ?? self::PASSWORD);
        $id = Database::insert('empresas', [
            'cnpj' => Cnpj::complete(str_pad((string) (10000000 + $n), 8, '0', STR_PAD_LEFT) . '0001'),
            'razao_social' => "Empresa $n Ltda", 'nome' => $o['nome'] ?? "Empresa $n", 'descricao' => 'Empresa de teste com descrição longa o bastante.',
            'segmento' => 'Serviços', 'porte' => 'Pequena empresa', 'endereco' => 'Rua A, 1 - Centro, Guarulhos/SP - CEP 07011-000',
            'cep' => '07011000', 'logradouro' => 'Rua A', 'numero' => '1', 'bairro' => 'Centro', 'cidade' => 'Guarulhos', 'uf' => 'SP',
            'responsavel' => $o['responsavel'] ?? "Responsável $n", 'cargo' => 'RH', 'telefone' => '1120000000',
            'email' => $email, 'email_contato' => $o['email_contato'] ?? null, 'site' => $o['site'] ?? null, 'linkedin' => $o['linkedin'] ?? null,
            'senha_hash' => $hash, 'termo_arquivo' => $o['termo_arquivo'] ?? null, 'termos_aceitos_em' => Database::now(),
            'status' => $status, 'aprovacao_vista' => 1, 'criado_em' => Database::now(),
            'avaliado_em' => $status === Status::E_PENDENTE ? null : Database::now(),
            'convenio_arquivo' => array_key_exists('convenio_arquivo', $o) ? $o['convenio_arquivo'] : ($status === Status::E_APROVADA ? 'convenio-teste.pdf' : null),
            'convenio_assinado_em' => $status === Status::E_APROVADA ? Database::now() : null,
        ]);
        CompanyMember::createPrincipal($id, $o['responsavel'] ?? "Responsável $n", $email, $hash);
        return Company::porId($id);
    }

    /** Usuário extra da empresa (gestor ou recrutador) com senha conhecida e sem troca obrigatória. */
    public static function member(int $companyId, string $role = CompanyMember::MEMBER, array $o = []): array
    {
        $n = ++self::$seq;
        [$id] = CompanyMember::create($companyId, $o['nome'] ?? "Pessoa $n", $o['email'] ?? "pessoa$n@empresa.test", $role, null);
        Database::update('empresa_usuarios', $id, ['senha_hash' => Auth::hash($o['senha'] ?? self::PASSWORD), 'trocar_senha' => 0] + (isset($o['ativo']) ? ['ativo' => (int) $o['ativo']] : []));
        return CompanyMember::find($id) ?? Database::one('SELECT * FROM empresa_usuarios WHERE id = :i', ['i' => $id]);
    }

    /** Vaga direto no banco. Por padrão: aprovada e no ar (publicada hoje, encerra em 20 dias). */
    public static function job(int $companyId, array $o = []): array
    {
        $n = ++self::$seq;
        $id = Database::insert('vagas', [
            'codigo' => sprintf('VG-TEST-%05d', $n), 'empresa_id' => $companyId,
            'titulo' => $o['titulo'] ?? "Vaga de teste $n", 'tipo' => $o['tipo'] ?? 'Estágio', 'area' => $o['area'] ?? 'Administração',
            'modalidade' => $o['modalidade'] ?? 'Presencial', 'local' => 'Guarulhos/SP', 'bolsa' => $o['bolsa'] ?? 1500.00,
            'carga_horas_dia' => 6, 'carga_dias' => 'seg,ter,qua,qui,sex', 'carga_turno' => 'manha', 'carga_horaria' => '6h/dia · Seg a Sex · Manhã',
            'descricao' => $o['descricao'] ?? "Descrição da vaga de teste número $n com detalhes suficientes.", 'requisitos' => "Cursando ADS",
            'data_publicacao' => $o['data_publicacao'] ?? date('Y-m-d'), 'data_limite' => $o['data_limite'] ?? date('Y-m-d', strtotime('+20 days')),
            'contato' => 'vagas@empresa.test', 'destaque' => (int) ($o['destaque'] ?? 0),
            'status' => $o['status'] ?? Status::V_APROVADA, 'versao' => 1, 'criado_em' => Database::now(),
        ]);
        return \Vaga::porId($id);
    }

    /** Dados válidos do formulário de vaga (para JobForm e para o POST do painel). */
    public static function jobForm(array $o = []): array
    {
        return $o + [
            'titulo' => 'Estágio em Desenvolvimento Web', 'tipo' => 'Estágio', 'area' => 'Tecnologia da Informação', 'area_outra' => '',
            'modalidade' => 'Híbrido', 'local' => 'Guarulhos/SP',
            'descricao' => "Você vai apoiar o time de produto.\nVai programar em PHP e JavaScript.\nTerceira linha.",
            'requisitos' => "Cursando ADS\nLógica de programação", 'requisitos_desejaveis' => 'Git', 'beneficios' => 'Vale-transporte', 'atividades' => 'Corrigir bugs',
            'remuneracao_tipo' => 'valor', 'bolsa' => '1.800,00', 'carga_horas_dia' => '6', 'dias' => ['seg', 'ter', 'qua', 'qui', 'sex'],
            'carga_turno' => 'tarde', 'data_publicacao' => date('Y-m-d'), 'data_limite' => date('Y-m-d', strtotime('+30 days')),
            'link_plataforma' => '', 'link_candidatura' => '', 'link_site' => '', 'link_linkedin' => '', 'contato' => 'vagas@empresa.test',
        ];
    }

    /** Arquivo PDF mínimo (o tipo é reconhecido pelo conteúdo, como no Upload). */
    public static function pdfFile(): string
    {
        $f = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($f, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        return $f;
    }
}
