<?php
declare(strict_types=1);

/*
 * Implantação do Meu plano da semana em todas as empresas (02/12/2026).
 *
 * Simulação (padrão, não grava nada): para cada empresa do universal mostra
 *   - se o banco já tem a migração 435, a IA ligada, o modelo e o piloto;
 *   - os usuários que o serviço atende (ativos, que entraram no portal nos últimos 30 dias, sem fornecedor externo)
 *     e as pendências de cada um (as mesmas de Minhas pendências);
 *   - uma estimativa de custo da IA: por semana (um plano por usuário) e o máximo do mês (um plano por usuário em cada dia útil,
 *     se as pendências mudarem todo dia). Tokens estimados pelas chamadas reais da Crown em 02/12
 *     (entrada ≈ 490 + 59 por pendência, saída ≈ 45 + 14 por pendência, até 30 pendências) × preço do modelo × R$ 6,57 por US$
 *     (cotação com acréscimo das mesmas chamadas).
 *
 * --aplicar: roda a migração 435 nos bancos que ainda não têm (o plano já nasce para todos e sem e-mail) e, com --todos, tira o
 *            piloto onde houver (plano para todos os usuários). Com o e-mail do plano ligado em alguma empresa, desliga.
 *
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\plano-semana-implantacao-20261202.php [--aplicar] [--todos] [--banco=gatlas_dbp[,outro]] [--detalhe]
 *   --detalhe  lista as pendências de cada usuário (sem isso, só os totais por empresa)
 */

date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/UsuarioSessao.php';
require_once dirname(__DIR__) . '/classes/PermissaoTransacao.php';
require_once dirname(__DIR__) . '/classes/IaConfiguracao.php';
require_once dirname(__DIR__) . '/classes/PlanoSemana.php';
require_once dirname(__DIR__) . '/classes/UsuarioImagem.php';

$args = $argv ?? [];
$aplicar = in_array('--aplicar', $args, true);
$todos = in_array('--todos', $args, true);
$detalhe = in_array('--detalhe', $args, true);
$soBancos = null;
foreach ($args as $a) if (str_starts_with($a, '--banco=')) $soBancos = array_values(array_filter(array_map('trim', explode(',', strtolower(substr($a, 8))))));

const BRL_POR_USD = 6.57;
const MODELO_PADRAO = 'gpt-4o';
$rel = ['modo' => $aplicar ? 'APLICAR' . ($todos ? ' (plano para todos)' : '') : 'SIMULACAO (nada é gravado)', 'empresas' => [], 'total' => []];
$env = GreenPortalDatabase::env();
$precos = [];
try { $precos = IaConfiguracao::precosVigentes(); } catch (Throwable) {}
$preco = static function (string $modelo) use ($precos): array {
    $p = $precos[$modelo] ?? $precos[MODELO_PADRAO] ?? ['entrada' => 2.5, 'saida' => 10.0];
    return [(float)$p['entrada'], (float)$p['saida']];
};
$custoPlano = static function (int $qtd, string $modelo) use ($preco): float {
    if ($qtd <= 0) return 0.0; // sem pendências o plano sai sem chamar a IA
    $n = min(30, $qtd);
    [$pe, $ps] = $preco($modelo);
    return ((490 + 59 * $n) * $pe + (45 + 14 * $n) * $ps) / 1e6 * BRL_POR_USD;
};
$resetPermissoes = static function (): void {
    try { $p = new ReflectionProperty(PermissaoTransacao::class, 'modulosPermitidos'); $p->setValue(null, []); } catch (Throwable) {}
};

try {
    $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $empresas = [];
    foreach ($u->query("SELECT codempresa, codigo, nome, banco_dados FROM empresa WHERE banco_dados IS NOT NULL AND banco_dados <> '' ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $b = strtolower(trim((string)$e['banco_dados']));
        if ($soBancos !== null && !in_array($b, $soBancos, true)) continue;
        $empresas[$b] ??= $e;
    }
} catch (Throwable $e) {
    echo json_encode(['erro' => 'universal: ' . $e->getMessage()], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(1);
}

// 1) aplicar: migração 435 onde falta
$semMigracao = [];
foreach ($empresas as $banco => $emp) {
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$emp['banco_dados'], 'GPT');
        if (!IaConfiguracao::ler($pdo)['INSTALADA']) $semMigracao[] = $banco;
    } catch (Throwable $e) { $rel['empresas'][(string)$emp['nome']] = ['banco' => $banco, 'erro' => $e->getMessage()]; unset($empresas[$banco]); }
}
if ($aplicar && $semMigracao) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . DIRECTORY_SEPARATOR . 'aplicar-migracao-435-ia-config-plano.php') . ' --banco=' . implode(',', $semMigracao);
    $saida = []; $cod = 0;
    exec($cmd . ' 2>&1', $saida, $cod);
    $j = json_decode(implode("\n", $saida), true);
    $rel['migracao_435'] = ['bancos' => $semMigracao, 'ok' => $cod === 0 && is_array($j) && !empty($j['ok'])];
    if (is_array($j)) {
        foreach ((array)($j['bancos'] ?? []) as $b => $info) $rel['migracao_435']['resultado'][$b] = is_array($info) ? ($info['erro'] ?? 'aplicada') : $info;
        if (!empty($j['avisos'])) $rel['migracao_435']['avisos'] = $j['avisos'];
    } else $rel['migracao_435']['saida'] = mb_substr(implode("\n", $saida), 0, 2000);
    IaConfiguracao::limparCache();
}

// 2) cada empresa
$tot = ['usuarios' => 0, 'pendencias' => 0, 'semana_brl' => 0.0, 'mes_max_brl' => 0.0];
foreach ($empresas as $banco => $emp) {
    $info = ['banco' => $banco];
    try {
        $pdo = GreenPortalDatabase::connect($env, (string)$emp['banco_dados'], 'GPT');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        IaConfiguracao::limparCache();
        $cfg = IaConfiguracao::ler($pdo);
        $info['migracao_435'] = $cfg['INSTALADA'] ? 'instalada' : ($aplicar ? 'NÃO instalada (ver migracao_435)' : 'falta (será aplicada)');
        $info['ia_ligada'] = $cfg['IA_LIGADA'] === 1 ? 'sim' : 'não';
        $modelo = IaConfiguracao::modelo($pdo, MODELO_PADRAO);
        $info['modelo'] = $modelo . ($cfg['MODELO'] === '' ? ' (padrão do sistema)' : '');
        $info['plano'] = $cfg['PLANO_LIGADO'] === 1 ? 'ligado' : 'DESLIGADO';
        $info['email_do_plano'] = $cfg['PLANO_EMAIL'] === 1 ? 'ligado' : 'desligado';
        $info['piloto'] = $cfg['PLANO_USUARIOS'] === '' ? 'todos os usuários' : 'só ' . $cfg['PLANO_USUARIOS'];

        if ($aplicar && $cfg['INSTALADA']) {
            if ($todos && $cfg['PLANO_USUARIOS'] !== '') {
                IaConfiguracao::salvar($pdo, 'PLANO_USUARIOS', '', 'Plano para todos os usuários (implantação de 02/12/2026)', 1, 'implantação 435');
                $info['piloto'] = 'todos os usuários (piloto ' . $cfg['PLANO_USUARIOS'] . ' retirado agora)';
            }
            if ($cfg['PLANO_EMAIL'] === 1) {
                IaConfiguracao::salvar($pdo, 'PLANO_EMAIL', '0', 'E-mail do plano desligado: só alertas no portal (decisão de 02/12/2026)', 1, 'implantação 435');
                $info['email_do_plano'] = 'desligado agora';
            }
            IaConfiguracao::limparCache();
        }

        $resetPermissoes();
        $s = $pdo->query('SELECT codusuario, userid, nome, email, ultimo_acesso FROM usuarios WHERE ativo = 1 ORDER BY codusuario');
        $usuarios = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
        $limite = date('Y-m-d H:i:s', strtotime('-30 days'));
        $info['usuarios_ativos'] = count($usuarios);
        $r = ['atendidos' => 0, 'externos' => 0, 'com_pendencias' => 0, 'pendencias' => 0, 'atrasadas' => 0, 'semana_brl' => 0.0, 'lista' => []];
        foreach ($usuarios as $usr) {
            if ((string)($usr['ultimo_acesso'] ?? '') < $limite) continue;
            $uid = (int)$usr['codusuario'];
            try {
                $idioma = UsuarioImagem::idioma($pdo, $uid) ?? 'pt';
                $_SESSION = ['autenticado' => true, 'idioma' => $idioma,
                    'tenant' => ['codempresa' => (int)$emp['codempresa'], 'codigo' => (string)$emp['codigo'], 'nome' => (string)$emp['nome'], 'banco_dados' => (string)$emp['banco_dados']],
                    'usuario' => ['codusuario' => $uid, 'userid' => (string)$usr['userid'], 'nome' => (string)$usr['nome'], 'email' => (string)($usr['email'] ?? '')]];
                if (!UsuarioSessao::atualizar($pdo, $_SESSION)) continue;
                if (PlanoSemana::externo()) { $r['externos']++; continue; }
                $itens = PlanoSemana::pendencias($pdo, $uid, false);
                $g = array_count_values(array_column($itens, 'grupo'));
                $atr = count(array_filter($itens, static fn($i) => $i['dias'] !== null && (int)$i['dias'] < 0));
                $r['atendidos']++;
                $r['pendencias'] += count($itens);
                $r['atrasadas'] += $atr;
                if ($itens) $r['com_pendencias']++;
                $r['semana_brl'] += $custoPlano(count($itens), $modelo);
                if ($detalhe) $r['lista'][] = $usr['userid'] . ' (' . $uid . '): ' . count($itens) . ' — primeiro ' . ($g['primeiro'] ?? 0)
                    . ', semana ' . ($g['semana'] ?? 0) . ', aguardando ' . ($g['aguardando'] ?? 0) . ', depois ' . ($g['depois'] ?? 0);
            } catch (Throwable $e) { $r['lista'][] = $usr['userid'] . ': ERRO ' . $e->getMessage(); }
        }
        $info['usuarios_atendidos'] = $r['atendidos'] . ' (entraram nos últimos 30 dias' . ($r['externos'] ? '; ' . $r['externos'] . ' fornecedor(es) externo(s) fora' : '') . ')';
        $info['com_pendencias'] = $r['com_pendencias'];
        $info['pendencias'] = $r['pendencias'] . ' (' . $r['atrasadas'] . ' atrasadas)';
        $info['custo_ia_estimado'] = [
            'por_semana' => 'R$ ' . number_format($r['semana_brl'], 2, ',', '.') . ' (um plano por usuário)',
            'maximo_mes' => 'R$ ' . number_format($r['semana_brl'] * 22, 2, ',', '.') . ' (um plano por usuário em cada dia útil)',
            'tipico_mes' => 'R$ ' . number_format($r['semana_brl'] * 4.3 * 2, 2, ',', '.') . ' (o semanal + cerca de uma atualização por semana)',
        ];
        if ($detalhe) $info['detalhe'] = $r['lista'];
        elseif (array_filter($r['lista'], static fn($l) => str_contains($l, 'ERRO'))) $info['erros'] = array_values(array_filter($r['lista'], static fn($l) => str_contains($l, 'ERRO')));
        $tot['usuarios'] += $r['atendidos']; $tot['pendencias'] += $r['pendencias'];
        $tot['semana_brl'] += $r['semana_brl']; $tot['mes_max_brl'] += $r['semana_brl'] * 22;
    } catch (Throwable $e) { $info['erro'] = $e->getMessage(); }
    $rel['empresas'][(string)$emp['nome']] = $info;
}
$rel['total'] = [
    'usuarios_atendidos' => $tot['usuarios'],
    'pendencias' => $tot['pendencias'],
    'custo_ia_por_semana' => 'R$ ' . number_format($tot['semana_brl'], 2, ',', '.'),
    'custo_ia_tipico_mes' => 'R$ ' . number_format($tot['semana_brl'] * 4.3 * 2, 2, ',', '.'),
    'custo_ia_maximo_mes' => 'R$ ' . number_format($tot['mes_max_brl'], 2, ',', '.'),
];
$rel['observacoes'] = [
    'Sem pendências o plano sai sem chamar a IA (custo zero).',
    'Alertas: quando o plano da semana fica pronto, cada usuário com pendências recebe "Seu plano da semana está pronto" no sino. Nenhum e-mail (EMAIL_WORKER desligado e e-mail do plano desligado).',
    'Modelo mais barato (ex.: gpt-4o-mini) custa cerca de 1/15 do gpt-4o: Administração › Consumo de IA › Configuração, por empresa.',
];
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
