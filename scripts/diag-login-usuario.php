<?php
declare(strict_types=1);

/*
 * Diagnóstico SÓ DE LEITURA (15/12/2026): por que um usuário ativo recebe "O usuário está inativo para a empresa selecionada".
 * O login (credenciais/logar.php) procura o usuário com sp_crud_select('usuarios', {userid}, limite 1) e recusa se `ativo` vier falso.
 * Mostra, no banco da empresa: os usuários cujo login ou nome contém o texto, o valor bruto de `ativo`, e QUAL linha o login
 * pega para cada login (para ver se a busca traz outro usuário parecido). Não mostra senha nem e-mail.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\diag-login-usuario.php --banco=gmodelo_dbp --texto=carol > C:\Temp\diaglogin.json
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
$banco = 'gmodelo_dbp'; $texto = '';
foreach ($argv ?? [] as $a) { if (str_starts_with($a, '--banco=')) $banco = substr($a, 8); if (str_starts_with($a, '--texto=')) $texto = substr($a, 8); }
$rel = ['ok' => true, 'somente_leitura' => true, 'banco' => $banco, 'texto' => $texto];
try {
    if ($texto === '' || !preg_match('/^g[a-z0-9_]+_dbp$/', $banco)) throw new RuntimeException('Informe --banco=g..._dbp e --texto=parte do login ou nome');
    $env = GreenPortalDatabase::env();
    $p = GreenPortalDatabase::connect($env, $banco, 'GPT'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $s = $p->prepare('SELECT codusuario, userid, nome, ativo, codperfil, data_validade FROM usuarios WHERE userid LIKE ? OR nome LIKE ? ORDER BY codusuario');
    try { $s->execute(['%' . $texto . '%', '%' . $texto . '%']); $lista = $s->fetchAll(PDO::FETCH_ASSOC); }
    catch (Throwable) { $s = $p->prepare('SELECT codusuario, userid, nome, ativo, codperfil FROM usuarios WHERE userid LIKE ? OR nome LIKE ? ORDER BY codusuario'); $s->execute(['%' . $texto . '%', '%' . $texto . '%']); $lista = $s->fetchAll(PDO::FETCH_ASSOC); }
    $perfis = []; foreach ($p->query('SELECT codperfil, codigo FROM perfis')->fetchAll(PDO::FETCH_ASSOC) as $x) $perfis[(int)$x['codperfil']] = (string)$x['codigo'];
    $rel['usuarios'] = [];
    foreach ($lista as $u) {
        $q = $p->prepare('CALL sp_crud_select(:t, :f, NULL, 1, 0)'); $q->execute(['t' => 'usuarios', 'f' => json_encode(['userid' => (string)$u['userid']], JSON_UNESCAPED_UNICODE)]);
        $pega = $q->fetchAll(PDO::FETCH_ASSOC); while ($q->nextRowset()) {} $q->closeCursor();
        $pega = $pega[0] ?? null;
        $rel['usuarios'][] = ['codusuario' => (int)$u['codusuario'], 'userid' => (string)$u['userid'], 'nome' => (string)$u['nome'], 'ativo_bruto' => $u['ativo'], 'ativo_no_login' => (bool)$u['ativo'],
            'perfil' => $perfis[(int)$u['codperfil']] ?? (string)$u['codperfil'], 'validade' => $u['data_validade'] ?? null,
            'login_pega' => $pega ? ['codusuario' => (int)$pega['codusuario'], 'userid' => (string)$pega['userid'], 'ativo_bruto' => $pega['ativo']] : null,
            'pega_outro_usuario' => $pega && (int)$pega['codusuario'] !== (int)$u['codusuario']];
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
