<?php
declare(strict_types=1);

/*
 * Simula o "Meu perfil de atribuições" de usuários de uma empresa de TESTE (10/12/2026, teste ponta a ponta da Arno).
 *
 * O questionário PERFIL_ATRIBUICOES é sempre respondido pelo próprio usuário (a API usa a sessão). Para testar sem entrar
 * como cada um, este script monta a sessão do usuário do mesmo jeito que o login (UsuarioSessao::atualizar) e chama o mesmo
 * PerfilAtribuicoesService::enviar → sp_perfil_atrib_enviar. O envio fica PENDENTE_APROVACAO; a aprovação é feita na tela
 * Perfis de atribuições (gestão), pelo gestor ou pelo ADMINISTRADOR.
 *
 * Respostas automáticas por papel:
 *   --adm=<codusuario>     ADM DA EMPRESA: nos pilares, APROVA (senão ACOMPANHA)
 *   --gestor=<codusuario>  GESTOR: nos pilares, EXECUTA (senão APROVA); o superior dele passa a ser o ADM (quem aprova)
 *   Unidades, temas e categorias: todas; Sim/Não: Sim; escolha única: a 1ª opção; texto: "Simulação do teste (data)".
 *
 * Só para empresas de teste: recusa bancos que não tenham processo CRIADA em empresa_nova (Nova empresa).
 *
 * Uso (cmd):
 *   E:\wamp\bin\php\php8.4.15\php.exe scripts\simular-perfil-atribuicoes.php --banco=garno_dbp --adm=1000025 --gestor=1000026 --simular > C:\Temp\pa.json
 *   E:\wamp\bin\php\php8.4.15\php.exe scripts\simular-perfil-atribuicoes.php --banco=garno_dbp --adm=1000025 --gestor=1000026 > C:\Temp\pa.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PerfilAtribuicoesService.php';

$op = ['simular' => false, 'banco' => '', 'adm' => 0, 'gestor' => 0];
foreach ($argv ?? [] as $a) {
    if ($a === '--simular') $op['simular'] = true;
    elseif (preg_match('/^--banco=([a-z0-9_]+)$/i', $a, $m)) $op['banco'] = strtolower($m[1]);
    elseif (preg_match('/^--(adm|gestor)=(\d+)$/', $a, $m)) $op[$m[1]] = (int)$m[2];
}
$rel = ['ok' => true, 'modo' => $op['simular'] ? 'SIMULACAO' : 'APLICAR', 'banco' => $op['banco']];
try {
    if ($op['banco'] === '' || (!$op['adm'] && !$op['gestor'])) throw new RuntimeException('informe --banco=X e --adm=N e/ou --gestor=N');
    $env = GreenPortalDatabase::env();
    $u = PerfilAtribuicoesService::universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // só empresa de teste criada pela Nova empresa
    $proc = null;
    foreach (MigracaoCrud::selecionar($u, 'empresa_nova') as $l) { $l = array_change_key_case($l, CASE_UPPER); $d = json_decode((string)($l['DADOS'] ?? ''), true) ?: []; if (strtolower(trim((string)($d['basicos']['banco'] ?? ''))) === $op['banco'] && (string)($l['SITUACAO'] ?? '') === 'CRIADA') $proc = $l; }
    if (!$proc) throw new RuntimeException('o banco ' . $op['banco'] . ' não é de uma empresa criada pela Nova empresa (recusado)');
    $emp = null;
    foreach (MigracaoCrud::selecionar($u, 'empresa') as $l) { $l = array_change_key_case($l, CASE_LOWER); if (strtolower((string)($l['banco_dados'] ?? '')) === $op['banco']) $emp = $l; }
    if (!$emp) throw new RuntimeException('empresa do banco não encontrada no cadastro central');
    $p = GreenPortalDatabase::connect($env, $op['banco'], 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec('SET NAMES utf8mb4');
    $svc = new PerfilAtribuicoesService($p, $u);
    $usuarios = []; foreach (MigracaoCrud::selecionar($p, 'usuarios') as $l) { $l = array_change_key_case($l, CASE_LOWER); $usuarios[(int)$l['codusuario']] = $l; }

    $papel = ['adm' => ['APROVA', 'ACOMPANHA', 'EXECUTA'], 'gestor' => ['EXECUTA', 'APROVA', 'ACOMPANHA']];
    $texto = 'Simulação do teste ponta a ponta (' . date('d/m/Y') . ')';
    foreach (['adm', 'gestor'] as $quem) {
        $cod = $op[$quem]; if (!$cod) continue;
        if (!isset($usuarios[$cod])) throw new RuntimeException("usuário $cod não existe no banco");
        $s = ['autenticado' => true, 'usuario' => ['userid' => (string)$usuarios[$cod]['userid']], 'tenant' => ['codempresa' => (int)$emp['codempresa'], 'banco' => $op['banco']]];
        if (!UsuarioSessao::atualizar($p, $s)) throw new RuntimeException("não foi possível montar a sessão do usuário $cod (inativo?)");
        $sit = $svc->situacao($s);
        $q = $svc->questionarioDoUsuario($s);
        $item = ['codusuario' => $cod, 'nome' => $s['usuario']['nome'], 'perfil' => $s['usuario']['codigo_perfil'], 'aplica' => $sit['aplica'], 'situacao_antes' => $sit['ultimo_status'], 'blocos' => $q['modulos'] ?? []];
        if (!$q) throw new RuntimeException('questionário PERFIL_ATRIBUICOES indisponível');
        $resp = [];
        foreach ($q['blocos'] as $b) foreach ($b['perguntas'] as $pg) {
            $opc = array_column($pg['opcoes'], 'codigo'); $c = $pg['codigo'];
            if (str_contains($c, '.PILAR.')) {
                $esc = null; foreach ($papel[$quem] as $pref) { foreach ($opc as $o) if (str_contains(strtoupper($o), $pref)) { $esc = $o; break 2; } }
                $v = $esc ?? ($opc[0] ?? null);
                $resp[$c] = $pg['tipo'] === 'MULTIPLA_ESCOLHA' ? [$v] : $v;
            } elseif ($pg['tipo'] === 'MULTIPLA_ESCOLHA') $resp[$c] = $opc;
            elseif ($pg['tipo'] === 'SIM_NAO') $resp[$c] = 'SIM';
            elseif ($pg['tipo'] === 'UNICA_ESCOLHA') $resp[$c] = $opc[0] ?? '';
            else $resp[$c] = $texto;
            $item['respostas'][] = ['bloco' => $b['codigo'], 'pergunta' => $pg['texto'], 'resposta' => $resp[$c]];
        }
        if (!$sit['aplica']) { $item['aviso'] = 'o perfil de acesso dele não aplica o questionário (Aplicar questionário desmarcado): não enviado'; $rel['usuarios'][] = $item; continue; }
        if (!$op['simular']) {
            if ($quem === 'gestor' && $op['adm'] && (int)($usuarios[$cod]['codusuario_superior'] ?? 0) !== $op['adm']) {
                MigracaoCrud::atualizar($p, 'usuarios', ['codusuario' => $cod], ['codusuario_superior' => $op['adm']]);
                $item['superior'] = 'superior do gestor = ' . $op['adm'] . ' (o ADM aprova o perfil dele)';
            }
            $r = $svc->enviar($s, $resp);
            if (!$r['ok']) throw new RuntimeException('faltou responder: ' . implode('; ', $r['faltando']));
            $item['enviado'] = $r;
            // aviso ao aprovador (o mesmo da API): alerta no sistema
            $para = (int)($r['codgestor'] ?? 0);
            if ($para) try { MigracaoCrud::inserir($p, 'alertas', ['codusuario' => $para, 'titulo' => 'Perfil de atribuições para aprovar',
                'mensagem' => $s['usuario']['nome'] . ' enviou o perfil de atribuições para a sua aprovação.', 'link' => '/principal/perfil_atribuicoes_gestao.php?id=' . (int)$r['codperfilatrib'], 'lido' => 0]); } catch (Throwable $ea) { $item['aviso_alerta'] = $ea->getMessage(); }
        }
        $rel['usuarios'][] = $item;
    }
} catch (Throwable $e) {
    $rel['ok'] = false; $rel['erro'] = $e->getMessage();
}
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
