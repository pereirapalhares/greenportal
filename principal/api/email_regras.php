<?php
declare(strict_types=1);

/*
 * Administração › Regras de e-mail — gravações e consultas da tela (migração 428.1, 28/11/2026). POST JSON {acao, ...} com o
 * cabeçalho X-CSRF-Token (o mesmo token das telas de administração da NC). Gravação só por procedures; leitura por views e pela
 * prévia (sp_email_regra_previa, que não grava nada). Permissões do menu ADMINISTRACAO_EMAILS_REGRAS.
 *   salvar   {codigo, evento, nome, ativo, dias, repetir, escalar, para_padrao, para_secundario, para_lista, para_grupo, tipos, destinos:[{tipo,codigo}]}
 *   ativar   {codigo, ativo}
 *   excluir  {codigo}                 só regras novas (as do legado e dos lembretes de NC só se desligam)
 *   previa   {codigo}                 quem receberia hoje: resumo, por pessoa e as primeiras linhas
 *   destinos {termo, tipo}            usuários ativos, grupos e listas para os destinatários extras
 *   modelo   {codigo, assunto, texto} o e-mail como sai para a pessoa com mais itens na prévia (HTML, nada é enviado; 428.3)
 *   428.6 — regras personalizadas (só o ADMINISTRADOR cria, altera, liga/desliga e exclui):
 *   salvar   {..., evento: PERSONALIZADA, definicao: {fonte, logica, condicoes, para, prazo, detalhe}}
 *   testar   {definicao}              quantos itens e pessoas a definição pega hoje e os primeiros itens (não grava nada)
 *   valores  {fonte, campo}           os valores que existem no campo (para escolher na condição)
 */

require_once dirname(__DIR__, 2) . '/classes/TransactionSecurity.php';
require_once dirname(__DIR__, 2) . '/classes/NaoConformidadeAdministracao.php';
require_once dirname(__DIR__, 2) . '/classes/EmailsRegras.php';
require_once dirname(__DIR__, 2) . '/classes/EmailsFontes.php';
require_once dirname(__DIR__, 2) . '/classes/EmailFilaService.php';
require_once dirname(__DIR__, 2) . '/classes/SmtpConfiguracao.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$t = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('emails.regras.api.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
$responder = static function (array $r, int $http = 200): never { http_response_code($http); echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $responder(['ok' => false, 'erro' => $t('metodo', 'Método não permitido.', 'Method not allowed.', 'Método no permitido.')], 405);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['autenticado'])) $responder(['ok' => false, 'erro' => $t('sessao', 'Sessão expirada. Entre novamente no portal.', 'Session expired. Sign in again.', 'Sesión expirada. Ingrese nuevamente.')], 401);
if (!NaoConformidadeAdministracao::csrfValido($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) $responder(['ok' => false, 'erro' => $t('csrf', 'A tela expirou: recarregue a página.', 'The page expired: reload it.', 'La pantalla expiró: recargue la página.')], 403);

$d = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($d)) $responder(['ok' => false, 'erro' => $t('req', 'Requisição inválida.', 'Invalid request.', 'Solicitud inválida.')], 400);
$acao = (string)($d['acao'] ?? '');
$codigo = (int)($d['codigo'] ?? 0);
$regras = ['salvar' => $codigo > 0 ? 'pode_editar' : 'pode_incluir', 'ativar' => 'pode_editar', 'excluir' => 'pode_excluir', 'previa' => 'pode_visualizar', 'destinos' => 'pode_visualizar', 'modelo' => 'pode_visualizar', 'testar' => 'pode_visualizar', 'valores' => 'pode_visualizar'];
if (!isset($regras[$acao])) $responder(['ok' => false, 'erro' => $t('acao', 'Ação inválida.', 'Invalid action.', 'Acción inválida.')], 400);
$pdo = TenantContext::connect(GreenPortalDatabase::env(), $_SESSION);
if (!UsuarioSessao::atualizar($pdo, $_SESSION)) $responder(['ok' => false, 'erro' => $t('sessao', 'Sessão expirada. Entre novamente no portal.', 'Session expired. Sign in again.', 'Sesión expirada. Ingrese nuevamente.')], 401);
if (empty(PermissaoTransacao::obter(EmailsRegras::MENU)[$regras[$acao]])) $responder(['ok' => false, 'erro' => $t('permissao', 'Você não tem permissão para esta ação.', 'You are not allowed to do this.', 'No tiene permiso para esta acción.')], 403);
$usuario = (int)($_SESSION['usuario']['codusuario'] ?? 0);
$A = NaoConformidadeAdministracao::class;
$sn = static fn(string $k): int => !empty($d[$k]) ? 1 : 0;
// 428.6: regra personalizada — só o ADMINISTRADOR; a definição é limpa aqui e validada de novo pela procedure (lista branca do catálogo)
$admin = strtoupper(trim((string)($_SESSION['usuario']['codigo_perfil'] ?? ''))) === 'ADMINISTRADOR';
$soAdmin = static function () use ($admin, $responder, $t): void {
    if (!$admin) $responder(['ok' => false, 'erro' => $t('so_admin', 'Somente o ADMINISTRADOR cria e altera regras personalizadas.', 'Only the ADMINISTRATOR creates and changes custom rules.', 'Solo el ADMINISTRADOR crea y modifica reglas personalizadas.')], 403);
};
$definicao = static function (mixed $x): string {
    $x = is_array($x) ? $x : [];
    $txt = static fn($v, int $n = 60): string => mb_substr(trim((string)$v), 0, $n);
    $conds = [];
    foreach (array_slice(is_array($x['condicoes'] ?? null) ? $x['condicoes'] : [], 0, 20) as $c) {
        if (!is_array($c)) continue;
        $v = is_array($c['valor'] ?? null) ? $c['valor'] : [];
        $conds[] = ['campo' => $txt($c['campo'] ?? '', 40), 'op' => $txt($c['op'] ?? '', 10),
            'valor' => ['tipo' => in_array($v['tipo'] ?? 'FIXO', ['FIXO', 'HOJE', 'CAMPO'], true) ? ($v['tipo'] ?? 'FIXO') : 'FIXO', 'v' => $txt($v['v'] ?? '', 300),
                'dias' => max(-3650, min(3650, (int)($v['dias'] ?? 0))), 'campo' => $txt($v['campo'] ?? '', 40),
                'lista' => array_values(array_map(static fn($i) => mb_substr(trim((string)$i), 0, 200), array_slice(is_array($v['lista'] ?? null) ? $v['lista'] : [], 0, 100)))]];
    }
    $lst = static fn($k) => array_values(array_unique(array_map(static fn($i) => mb_substr(trim((string)$i), 0, 40), array_slice(is_array($x[$k] ?? null) ? $x[$k] : [], 0, 40))));
    return json_encode(['fonte' => $txt($x['fonte'] ?? '', 30), 'logica' => ($x['logica'] ?? 'E') === 'OU' ? 'OU' : 'E', 'condicoes' => $conds,
        'para' => $lst('para'), 'prazo' => $txt($x['prazo'] ?? '', 40), 'detalhe' => $lst('detalhe')], JSON_UNESCAPED_UNICODE);
};
$eventoDe = static function (int $cod) use ($pdo, $A): string {
    if ($cod < 1) return '';
    return (string)($A::ler($pdo, 'vw_email_regras', ['codregra' => $A::exato($cod)], 1)[0]['evento'] ?? '');
};
if (in_array($acao, ['salvar', 'ativar', 'excluir'], true) && ($eventoDe($codigo) === 'PERSONALIZADA' || ($acao === 'salvar' && $codigo === 0 && ($d['evento'] ?? '') === 'PERSONALIZADA'))) $soAdmin();
if (in_array($acao, ['testar', 'valores'], true)) $soAdmin();

try {
    switch ($acao) {
        case 'salvar':
            $dest = [];
            foreach (is_array($d['destinos'] ?? null) ? $d['destinos'] : [] as $x) {
                $tp = strtoupper((string)($x['tipo'] ?? '')); $cd = (int)($x['codigo'] ?? 0);
                if (in_array($tp, ['USUARIO', 'GRUPO', 'LISTA'], true) && $cd > 0) $dest[$tp . ':' . $cd] = ['tipo' => $tp, 'codigo' => $cd];
            }
            $tipos = implode(',', array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($d['tipos'] ?? ''))), static fn(int $x) => $x > 0))));
            // 428.7: a definição (condições do construtor) vale para qualquer evento; só o ADMINISTRADOR a altera. null = a regra de evento roda
            // pelo evento (condições iguais às do evento); sem a chave "definicao" (quem não é ADMINISTRADOR) a definição gravada continua.
            $evSalvar = $codigo > 0 ? $eventoDe($codigo) : (string)($d['evento'] ?? '');
            if ($evSalvar === 'PERSONALIZADA') $defParam = $definicao($d['definicao'] ?? null);
            elseif ($admin && array_key_exists('definicao', $d)) $defParam = $d['definicao'] === null ? null : $definicao($d['definicao']);
            else $defParam = $codigo > 0 ? (($A::ler($pdo, 'vw_email_regras', ['codregra' => $A::exato($codigo)], 1)[0]['definicao'] ?? null) ?: null) : null;
            $r = $A::proc($pdo, 'sp_email_regra_salvar', [$codigo, mb_substr((string)($d['evento'] ?? ''), 0, 40), mb_substr(trim((string)($d['nome'] ?? '')), 0, 200), $sn('ativo'),
                (int)($d['dias'] ?? 0), (int)($d['repetir'] ?? 0), (int)($d['escalar'] ?? 0), $sn('para_padrao'), $sn('para_secundario'), $sn('para_lista'), $sn('para_grupo'),
                $tipos, json_encode(array_values($dest)), $usuario, mb_substr(trim((string)($d['assunto'] ?? '')), 0, 300), mb_substr(trim((string)($d['texto'] ?? '')), 0, 4000),
                $defParam])[0] ?? [];
            break;
        case 'ativar':
            $r = $A::proc($pdo, 'sp_email_regra_ativar', [$codigo, $sn('ativo'), $usuario])[0] ?? [];
            break;
        case 'excluir':
            $r = $A::proc($pdo, 'sp_email_regra_excluir', [$codigo, $usuario])[0] ?? [];
            break;
        case 'previa':
            $lim = 5000;
            $l = $A::proc($pdo, 'sp_email_regra_previa', [$codigo, $lim]);
            $pessoas = []; $itens = [];
            foreach ($l as $x) {
                $itens[$x['REGISTRO'] . '|' . $x['CHAVE']] = true;
                $k = (int)$x['CODUSUARIO'];
                $pessoas[$k] ??= ['nome' => (string)$x['NOME'], 'email' => (string)$x['EMAIL'], 'externo' => (int)$x['EXTERNO'], 'itens' => 0, 'superior' => 0];
                $pessoas[$k]['itens']++;
                if ((int)$x['SUPERIOR'] > 0) $pessoas[$k]['superior']++;
            }
            usort($pessoas, static fn($a, $b) => $b['itens'] <=> $a['itens'] ?: strcasecmp($a['nome'], $b['nome']));
            $r = ['limite' => count($l) >= $lim, 'resumo' => ['itens' => count($itens), 'avisos' => count($l), 'pessoas' => count($pessoas),
                    'sem_email' => count(array_filter($pessoas, static fn($p) => trim($p['email']) === '')), 'externos' => count(array_filter($pessoas, static fn($p) => $p['externo'] === 1)),
                    'superior' => count(array_filter($l, static fn($x) => (int)$x['SUPERIOR'] > 0))],
                'pessoas' => array_slice($pessoas, 0, 300),
                'linhas' => array_map(static fn($x) => ['nome' => (string)$x['NOME'], 'titulo' => (string)$x['TITULO'], 'texto' => (string)$x['TEXTO'], 'via' => (string)$x['VIA'],
                    'vez' => (int)$x['VEZ'], 'dias' => (int)$x['DIAS']], array_slice($l, 0, 200))];
            $responder(['ok' => true, 'resultado' => $r]);
        case 'modelo':
            // a pessoa com mais itens hoje; assunto e texto da tela (ainda não gravados) ou os da regra
            $rg = $A::ler($pdo, 'vw_email_regras', ['codregra' => $A::exato($codigo)], 1)[0] ?? null;
            if (!$rg) throw new DomainException($t('nao_achou', 'Regra não encontrada.', 'Rule not found.', 'Regla no encontrada.'));
            $l = $A::proc($pdo, 'sp_email_regra_previa', [$codigo, 5000]);
            $por = []; foreach ($l as $x) $por[(int)$x['CODUSUARIO']][] = $x;
            uasort($por, static fn($a, $b) => count($b) <=> count($a));
            $itens = $por ? reset($por) : [];
            $ass = trim((string)($d['assunto'] ?? $rg['assunto'] ?? '')) ?: (string)$rg['evento_nome'];
            $txt = trim((string)($d['texto'] ?? $rg['texto'] ?? ''));
            $env = GreenPortalDatabase::env();
            $base = rtrim(trim((string)(SmtpConfiguracao::aplicar($env)['GREENPORTAL_URL'] ?? '')), '/');
            if (!preg_match('#^https?://#i', $base)) $base = '';
            $empresa = '';
            try {
                $u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
                $q = $u->prepare('SELECT nome FROM empresa WHERE banco_dados = ? ORDER BY codempresa LIMIT 1');
                $q->execute([(string)($_SESSION['tenant']['banco_dados'] ?? '')]); $empresa = trim((string)($q->fetchColumn() ?: '')); $q->closeCursor();
            } catch (Throwable) {}
            $nome = $itens ? (string)$itens[0]['NOME'] : $t('exemplo', 'Exemplo', 'Example', 'Ejemplo');
            $sec = [['assunto' => $ass, 'texto' => $txt, 'itens' => $itens ? array_map(static fn($x) => ['titulo' => (string)$x['TITULO'], 'texto' => (string)$x['TEXTO'], 'link' => (string)$x['LINK'], 'detalhe' => (string)($x['DETALHE'] ?? '')], $itens)
                : [['titulo' => $t('ex_item', '(ninguém receberia este aviso hoje: exemplo de item)', '(nobody would receive it today: sample item)', '(nadie lo recibiría hoy: ítem de ejemplo)'), 'texto' => '', 'link' => '']]]];
            [$assunto, $corpo] = EmailsRegras::resumo($nome, $sec, $base);
            $responder(['ok' => true, 'resultado' => ['assunto' => $assunto, 'para' => $nome, 'itens' => count($itens), 'pessoas' => count($por),
                'html' => EmailFilaService::html($empresa, $assunto, $corpo)]]);
        case 'testar':
            // monta a consulta da definição (mesma procedure da prévia) e conta; nada é gravado
            $s = $pdo->prepare('CALL sp_email_personalizada_cand_def(?)');
            try { $s->execute([$definicao($d['definicao'] ?? null)]); while ($s->nextRowset()) { } $s->closeCursor(); }
            catch (PDOException $e) { if (preg_match('/1644\s+(.+)$/su', $e->getMessage(), $m)) throw new DomainException(trim($m[1]), 1644, $e); throw $e; }
            $tot = $pdo->query('SELECT COUNT(DISTINCT REGISTRO) AS itens, COUNT(DISTINCT NULLIF(CODUSUARIO, 0)) AS pessoas, SUM(CODLISTA > 0) AS com_lista, SUM(CODGRUPO > 0) AS com_grupo FROM tmp_email_cand')->fetch(PDO::FETCH_ASSOC);
            $amostra = $pdo->query("SELECT t.TITULO AS titulo, t.DETALHE AS detalhe, t.CHAVE AS prazo, GROUP_CONCAT(DISTINCT o.nome ORDER BY o.nome SEPARATOR ', ') AS para
                                      FROM tmp_email_cand t LEFT JOIN vw_email_destinos_opcoes o ON o.tipo = 'USUARIO' AND o.codigo = t.CODUSUARIO
                                     GROUP BY t.REGISTRO, t.TITULO, t.DETALHE, t.CHAVE ORDER BY t.TITULO LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
            $pdo->exec('DROP TEMPORARY TABLE IF EXISTS tmp_email_cand');
            $responder(['ok' => true, 'resultado' => ['itens' => (int)$tot['itens'], 'pessoas' => (int)$tot['pessoas'], 'com_lista' => (int)$tot['com_lista'], 'com_grupo' => (int)$tot['com_grupo'], 'amostra' => $amostra]]);
        case 'valores':
            // valores existentes de um campo de texto/lista da fonte (campo conferido no catálogo antes de entrar na consulta)
            $f = (string)($d['fonte'] ?? ''); $c = (string)($d['campo'] ?? '');
            $ok = $A::ler($pdo, 'vw_email_fontes_campos', ['fonte' => $A::exato($f), 'coluna' => $A::exato($c)], 1)[0] ?? null;
            $fo = $A::ler($pdo, 'vw_email_fontes', ['codigo' => $A::exato($f)], 1)[0] ?? null;
            if (!$ok || !$fo || !(int)$fo['disponivel'] || !in_array($ok['tipo'], ['L', 'T'], true) || !preg_match('/^[A-Z0-9_]+$/', $f . $c)) $responder(['ok' => true, 'resultado' => []]);
            $q = $pdo->query('SELECT DISTINCT `' . $c . '` AS v FROM `vw_email_fonte_' . strtolower($f) . '` WHERE `' . $c . "` IS NOT NULL AND `" . $c . "` <> '' ORDER BY 1 LIMIT 200");
            $responder(['ok' => true, 'resultado' => array_column($q->fetchAll(PDO::FETCH_ASSOC), 'v')]);
        case 'destinos':
            $termo = trim((string)($d['termo'] ?? ''));
            $tipo = in_array($d['tipo'] ?? '', ['USUARIO', 'GRUPO', 'LISTA'], true) ? (string)$d['tipo'] : 'USUARIO';
            if (mb_strlen($termo) < 2) $responder(['ok' => true, 'resultado' => []]);
            $f = ['tipo' => $A::exato($tipo), 'nome' => mb_substr($termo, 0, 60)];
            $l = $A::ler($pdo, 'vw_email_destinos_opcoes', $f, 1000);
            if ($tipo === 'USUARIO' && str_contains($termo, '@')) $l = array_merge($l, $A::ler($pdo, 'vw_email_destinos_opcoes', ['tipo' => $A::exato($tipo), 'email' => mb_substr($termo, 0, 60)], 1000));
            $u = []; foreach ($l as $x) $u[(int)$x['codigo']] = ['tipo' => $tipo, 'codigo' => (int)$x['codigo'], 'nome' => (string)$x['nome'], 'email' => (string)$x['email'], 'externo' => (int)$x['externo']];
            usort($u, static fn($a, $b) => strcasecmp($a['nome'], $b['nome']));
            $responder(['ok' => true, 'resultado' => array_slice($u, 0, 30)]);
    }
    AuditService::record($pdo, EmailsRegras::MENU, strtoupper($acao), 'SUCESSO', 'email_regras', (string)$codigo);
    $responder(['ok' => true, 'resultado' => $r]);
} catch (DomainException $e) {
    $responder(['ok' => false, 'erro' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('[email_regras] ' . $acao . ': ' . $e->getMessage());
    $responder(['ok' => false, 'erro' => $t('erro', 'Não foi possível concluir. O erro foi registrado no log.', 'Could not complete. The error was logged.', 'No fue posible concluir. El error fue registrado.')], 500);
}
