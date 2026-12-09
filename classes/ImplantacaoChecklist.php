<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/MigracaoCrud.php';
require_once __DIR__ . '/MenuCatalogoService.php';
require_once __DIR__ . '/SmtpConfiguracao.php';
require_once __DIR__ . '/IaConfiguracao.php';

/*
 * Checklist de implantação de cliente novo (migração 471, 09/12/2026; reunião com o Ricardo de 07/12).
 * Somente leitura: confere, no banco de cada empresa e no universal, os passos de uma implantação e diz OK, PARCIAL ou
 * PENDENTE, com o número que comprova e a tela que resolve. Não grava nada.
 * Leitura por sp_crud_select (MigracaoCrud); a existência de tabelas/views vem do information_schema.
 */
final class ImplantacaoChecklist
{
    private static function tem(PDO $p, string $t): bool { return MigracaoCrud::existe($p, $t); }
    private static function sel(PDO $p, string $t, array $f = [], int $max = 0): array { return self::tem($p, $t) ? array_map(static fn($r) => array_change_key_case($r), MigracaoCrud::selecionar($p, $t, $f, $max)) : []; }
    private static function passo(string $chave, string $titulo, string $sit, string $detalhe, ?string $tela): array
    {
        return ['chave' => $chave, 'titulo' => $titulo, 'situacao' => $sit, 'detalhe' => $detalhe, 'tela' => $tela];
    }
    private static function faixa(int $feito, int $total): string { return $total <= 0 ? 'PENDENTE' : ($feito >= $total ? 'OK' : ($feito > 0 ? 'PARCIAL' : 'PENDENTE')); }

    /** Empresas (banco => dados do universal) */
    public static function empresas(PDO $u, array $bancos): array
    {
        $o = [];
        foreach ($bancos as $b) {
            $e = null;
            foreach (self::sel($u, 'empresa', ['banco_dados' => $b], 5) as $r) { $e = $r; break; }
            $o[$b] = ['banco' => $b, 'codempresa' => (int)($e['codempresa'] ?? 0), 'nome' => (string)($e['nome_fantasia'] ?? $e['razao_social'] ?? $e['nome'] ?? $b), 'status' => (string)($e['status'] ?? '')];
        }
        return $o;
    }

    /** Passos da empresa. $pt: rótulos em PT/EN/ES pela função $L(pt, en, es). */
    public static function passos(PDO $u, PDO $p, array $empresa, callable $L): array
    {
        $o = [];
        // 1. Empresa no cadastro central
        $st = strtoupper($empresa['status']);
        $o[] = self::passo('empresa', $L('Empresa cadastrada e ativa', 'Company registered and active', 'Empresa registrada y activa'), $st === 'ATIVA' ? 'OK' : ($st !== '' ? 'PARCIAL' : 'PENDENTE'),
            $L('Situação no cadastro central: ', 'Status in the central register: ', 'Situación en el registro central: ') . ($st ?: '—'), null);
        // 2. Módulos contratados
        $mods = array_filter(self::sel($u, 'vw_empresa_modulos_situacao', ['codempresa' => $empresa['codempresa']], 200), static fn($r) => (int)($r['ativo'] ?? 0) === 1);
        $o[] = self::passo('modulos', $L('Módulos contratados ligados', 'Contracted modules enabled', 'Módulos contratados activados'), $mods ? 'OK' : 'PENDENTE',
            count($mods) . $L(' módulo(s) ligado(s)', ' module(s) enabled', ' módulo(s) activado(s)'), 'seguranca_modulos_empresa.php');
        // 3. Unidades
        $un = self::sel($p, 'unidades', [], 5000);
        $legais = array_filter($un, static fn($r) => strtoupper(trim((string)($r['usado_em_manutencao_legal'] ?? ''))) === 'SIM');
        $base = $legais ?: $un;
        $o[] = self::passo('unidades', $L('Unidades cadastradas', 'Units registered', 'Unidades registradas'), $un ? ($legais ? 'OK' : 'PARCIAL') : 'PENDENTE',
            count($un) . $L(' unidade(s); ', ' unit(s); ', ' unidad(es); ') . count($legais) . $L(' marcada(s) para o Módulo Legal', ' marked for the Legal Module', ' marcada(s) para el Módulo Legal'), 'administracao_unidades.php');
        // 4. Usuários e perfis
        $perfis = []; foreach (self::sel($p, 'perfis', [], 1000) as $r) $perfis[(int)$r['codperfil']] = strtoupper((string)$r['codigo']);
        $usuarios = array_filter(self::sel($p, 'usuarios', ['ativo' => 1], 20000), static fn($r) => ($perfis[(int)($r['codperfil'] ?? 0)] ?? '') !== 'ADMINISTRADOR');
        $semPerfil = count(array_filter($usuarios, static fn($r) => !isset($perfis[(int)($r['codperfil'] ?? 0)])));
        $o[] = self::passo('usuarios', $L('Usuários cadastrados com perfil', 'Users registered with a profile', 'Usuarios registrados con perfil'), !$usuarios ? 'PENDENTE' : ($semPerfil ? 'PARCIAL' : 'OK'),
            count($usuarios) . $L(' usuário(s) ativo(s); ', ' active user(s); ', ' usuario(s) activo(s); ') . $semPerfil . $L(' sem perfil', ' without profile', ' sin perfil'), 'seguranca_usuarios.php');
        // 5. Perfis padrão
        $padrao = array_intersect($perfis, ['PADRAO_ADM_EMPRESA', 'PADRAO_GESTOR', 'PADRAO_USUARIO']);
        $usamPadrao = count(array_filter($usuarios, static fn($r) => isset($padrao[(int)($r['codperfil'] ?? 0)])));
        $o[] = self::passo('perfis_padrao', $L('Perfis padrão aplicados (3 níveis)', 'Standard profiles applied (3 levels)', 'Perfiles estándar aplicados (3 niveles)'), count($padrao) === 3 ? 'OK' : ($padrao ? 'PARCIAL' : 'PENDENTE'),
            count($padrao) . $L(' de 3 perfis; ', ' of 3 profiles; ', ' de 3 perfiles; ') . $usamPadrao . $L(' usuário(s) usando', ' user(s) using them', ' usuario(s) usándolos'), 'seguranca_perfis_padrao.php');
        // 6. Grupos (equipes)
        $comGrupo = [];
        foreach (self::sel($p, 'vw_responsabilidade_grupoxusuario', [], 50000) as $r) $comGrupo[(int)($r['codusuario'] ?? 0)] = true;
        $nGrupo = count(array_filter($usuarios, static fn($r) => isset($comGrupo[(int)$r['codusuario']])));
        $o[] = self::passo('grupos', $L('Usuários nos grupos (equipes)', 'Users in groups (teams)', 'Usuarios en grupos (equipos)'), self::faixa($nGrupo, count($usuarios)),
            $nGrupo . $L(' de ', ' of ', ' de ') . count($usuarios) . $L(' usuário(s) em algum grupo', ' user(s) in a group', ' usuario(s) en algún grupo'), 'seguranca_grupos.php');
        // 7. Questionário de aplicabilidade
        $resp = [];
        foreach (['ml_aplicab_resposta', 'ml_aplicab_resposta_chave'] as $t) foreach (self::sel($p, $t, [], 50000) as $r) $resp[(int)$r['codunidade']] = true;
        $nResp = count(array_filter($base, static fn($r) => isset($resp[(int)$r['codunidade']])));
        $o[] = self::passo('questionario', $L('Questionário de aplicabilidade respondido', 'Applicability questionnaire answered', 'Cuestionario de aplicabilidad respondido'), self::faixa($nResp, count($base)),
            $nResp . $L(' de ', ' of ', ' de ') . count($base) . $L(' unidade(s) com respostas', ' unit(s) with answers', ' unidad(es) con respuestas'), 'modulolegal_questionario_aplicabilidade.php');
        // 8. Levantamento de leis (requisitos por unidade)
        $leis = MigracaoCrud::existe($p, 'legislacaoxempresa') ? MigracaoCrud::contarPor($p, 'legislacaoxempresa', 'codunidade') : [];
        $nLeis = count(array_filter($base, static fn($r) => (int)($leis[(string)(int)$r['codunidade']] ?? 0) > 0));
        $o[] = self::passo('levantamento', $L('Levantamento de leis feito', 'Legal survey done', 'Levantamiento de leyes hecho'), self::faixa($nLeis, count($base)),
            $nLeis . $L(' de ', ' of ', ' de ') . count($base) . $L(' unidade(s) com requisitos legais; ', ' unit(s) with legal requirements; ', ' unidad(es) con requisitos legales; ') . array_sum($leis) . $L(' requisito(s)', ' requirement(s)', ' requisito(s)'), 'modulolegal_requisitoslegais.php');
        // 9. Responsáveis dos requisitos
        // 09/12/2026: o responsável pode estar na situação do requisito (legado, legislacaoxsituacao.CODUSUARIO — caso da Crown)
        // ou nas atribuições (responsabilidade_atribuicoes, inclusive por grupo); vw_ml_requisito_responsaveis (migração 358) junta os dois.
        $totalReq = array_sum($leis);
        if (self::tem($p, 'vw_ml_requisito_responsaveis')) {
            // só os requisitos atuais (lei ligada à unidade): a situação guarda também leis que já saíram da unidade
            $atuais = [];
            foreach (self::sel($p, 'legislacaoxempresa', [], 500000) as $r) $atuais[(int)$r['codlegislacao'] . ':' . (int)$r['codunidade']] = true;
            $comResp = [];
            foreach (self::sel($p, 'vw_ml_requisito_responsaveis', [], 500000) as $r) { $k = (int)$r['codlegislacao'] . ':' . (int)$r['codunidade']; if (isset($atuais[$k])) $comResp[$k] = true; }
            $nResp = count($comResp); $totalReq = count($atuais);
            $o[] = self::passo('responsaveis', $L('Responsáveis atribuídos', 'Responsibles assigned', 'Responsables asignados'), self::faixa($nResp, $totalReq),
                $nResp . $L(' de ', ' of ', ' de ') . $totalReq . $L(' requisito(s) com responsável (na situação ou por atribuição)', ' requirement(s) with a responsible (in the status or by assignment)', ' requisito(s) con responsable (en la situación o por asignación)'), 'modulolegal_requisitoslegais.php');
        } else {
            $resps = self::tem($p, 'responsabilidade_atribuicoes') ? count(self::sel($p, 'responsabilidade_atribuicoes', [], 100000)) : 0;
            $o[] = self::passo('responsaveis', $L('Responsáveis atribuídos', 'Responsibles assigned', 'Responsables asignados'), $resps > 0 ? 'OK' : 'PENDENTE',
                $resps . $L(' atribuição(ões) de responsabilidade', ' responsibility assignment(s)', ' asignación(es) de responsabilidad'), 'requisito_responsabilidades.php');
        }
        // 10. Perfis de atribuições (quem executa / aprova)
        $sit = self::sel($p, 'vw_perfil_atribuicoes_situacao', [], 20000);
        $devem = array_filter($sit, static fn($r) => (int)($r['aplicar_questionario'] ?? 1) === 1 && strtoupper((string)($r['perfil_codigo'] ?? '')) !== 'ADMINISTRADOR');
        $vig = count(array_filter($devem, static fn($r) => !empty($r['vigente_codperfilatrib'])));
        $aprov = count(array_unique(array_map(static fn($r) => (int)$r['codusuario'], array_filter(self::sel($p, 'vw_resp_auto_candidatos', [], 50000), static fn($r) => strtoupper((string)($r['papel'] ?? '')) === 'APROVA'))));
        $o[] = self::passo('atribuicoes', $L('Perfis de atribuições aprovados', 'Responsibility profiles approved', 'Perfiles de atribuciones aprobados'), self::faixa($vig, count($devem)),
            $vig . $L(' de ', ' of ', ' de ') . count($devem) . $L(' usuário(s) com perfil vigente; ', ' user(s) with a current profile; ', ' usuario(s) con perfil vigente; ') . $aprov . $L(' aprovam algum pilar (encaminhamento dos potenciais da IA)', ' approve some pillar (AI potentials routing)', ' aprueban algún pilar (envío de los potenciales de IA)'), 'perfil_atribuicoes_gestao.php');
        // 11. IA (vw_ia_config é uma linha; IaConfiguracao guarda em cache por requisição: limpa antes de cada empresa)
        IaConfiguracao::limparCache();
        $ia = IaConfiguracao::ler($p);
        $instalada = !empty($ia['INSTALADA']);
        $ligada = (int)($ia['IA_LIGADA'] ?? 0) === 1;
        $o[] = self::passo('ia', $L('Inteligência artificial configurada', 'Artificial intelligence configured', 'Inteligencia artificial configurada'), !$instalada ? 'PENDENTE' : ($ligada ? 'OK' : 'PARCIAL'),
            !$instalada ? $L('sem configuração de IA nesta empresa', 'no AI configuration in this company', 'sin configuración de IA en esta empresa') : ($ligada ? $L('ligada', 'on', 'encendida') : $L('desligada', 'off', 'apagada')) . ($ia['AGENTES_DESLIGADOS'] ? $L(' · agentes desligados: ', ' · agents off: ', ' · agentes apagados: ') . implode(', ', $ia['AGENTES_DESLIGADOS']) : ''), 'administracao_consumo_ia.php');
        // 12. E-mail (servidor SMTP, comum a todas as empresas)
        $envSmtp = SmtpConfiguracao::aplicar(GreenPortalDatabase::env());   // tela Configuração do e-mail ou .env
        $temSmtp = trim((string)($envSmtp['SMTP_HOST'] ?? '')) !== '' && !SmtpConfiguracao::desligado();
        $o[] = self::passo('email', $L('Alertas por e-mail (SMTP)', 'E-mail alerts (SMTP)', 'Alertas por e-mail (SMTP)'), $temSmtp ? 'OK' : 'PENDENTE',
            $temSmtp ? $L('servidor configurado (vale para todas as empresas)', 'server configured (for all companies)', 'servidor configurado (para todas las empresas)') : $L('servidor de e-mail não configurado ou desligado', 'e-mail server not configured or off', 'servidor de e-mail no configurado o apagado'), 'administracao_emails.php');
        return $o;
    }
}
