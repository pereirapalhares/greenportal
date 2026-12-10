<?php
declare(strict_types=1);

/*
 * Gestão das Empresas › Nova empresa (migração 486, 10/12/2026; decisão do usuário: processo de criação em etapas).
 * Um processo por linha em guniversal_dbp.empresa_nova (rascunho salvo a cada etapa; dá para parar e continuar):
 *   1. Dados básicos (CNPJ da matriz + Buscar dados públicos na Receita via BrasilAPI; nome no portal, banco, idioma, contato)
 *   2. Unidades (CNPJ com busca, endereço, UF/cidade = âmbitos das leis, tipo, CNAE, grau de risco NR 4, funcionários, área)
 *   3. Principais usuários (administrador da empresa obrigatório; perfil padrão de cada um; nenhum convite antes da criação)
 *   4. Revisão (resumo e pendências). A criação (banco, universal, unidades, usuários, módulos) é a próxima entrega.
 * Só o ADMINISTRADOR. Leitura e gravação no universal por sp_crud_* (MigracaoCrud). Auditoria de cada gravação.
 */
require_once dirname(__DIR__) . '/classes/PaginaSimples.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/components/grid_local.php';
use PaginaSimples as P;

$ajax = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
P::abrir('GESTAO_EMPRESAS_NOVA', $ajax);
if (!P::admin()) P::sair(403, P::L('Só o administrador acessa esta tela.', 'Only the administrator can open this screen.', 'Solo el administrador accede a esta pantalla.'), $ajax);
$env = GreenPortalDatabase::env();
$u = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
$u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$instalada = MigracaoCrud::existe($u, 'empresa_nova');
$csrf = P::csrf('empresa_nova_csrf');
$quem = trim((string)($_SESSION['usuario']['nome'] ?? '')) ?: (string)($_SESSION['usuario']['userid'] ?? ('#' . P::$uid));
$json = static function (array $d, int $c = 200): never { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
$audit = static function (string $acao, ?int $id, array $det) { try { AuditService::record(P::$pdo, 'gestao_empresas_nova', $acao, 'SUCESSO', 'empresa_nova', $id === null ? null : (string)$id, $det); } catch (Throwable) {} };
$UFS = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];
$TIPOS = ['Fábrica', 'Escritório', 'Centro de distribuição', 'Laboratório', 'Loja', 'Obra', 'Fazenda', 'Outro'];
$PERFIS = ['PADRAO_ADM_EMPRESA' => P::L('Administrador da empresa', 'Company administrator', 'Administrador de la empresa'), 'PADRAO_GESTOR' => P::L('Gestor', 'Manager', 'Gestor'), 'PADRAO_USUARIO' => P::L('Usuário', 'User', 'Usuario')];
$SIT = ['RASCUNHO' => P::L('Rascunho', 'Draft', 'Borrador'), 'CRIANDO' => P::L('Criando', 'Creating', 'Creando'), 'CRIADA' => P::L('Criada', 'Created', 'Creada'), 'ERRO' => P::L('Erro', 'Error', 'Error')];
$ETAPAS = [1 => P::L('Dados básicos', 'Basic data', 'Datos básicos'), 2 => P::L('Unidades', 'Units', 'Unidades'), 3 => P::L('Principais usuários', 'Main users', 'Usuarios principales'), 4 => P::L('Revisão', 'Review', 'Revisión')];
$digitos = static fn(string $s): string => preg_replace('/\D/', '', $s) ?? '';
$cnpjValido = static function (string $c) use ($digitos): bool {
    $c = $digitos($c); if (strlen($c) !== 14 || preg_match('/^(\d)\1{13}$/', $c)) return false;
    foreach ([12, 13] as $n) { $s = 0; $p = $n - 7; for ($i = 0; $i < $n; $i++) { $s += (int)$c[$i] * $p--; if ($p < 2) $p = 9; } $d = $s % 11 < 2 ? 0 : 11 - $s % 11; if ((int)$c[$n] !== $d) return false; }
    return true;
};
$fmtCnpj = static fn(string $c): string => strlen($c = $digitos($c)) === 14 ? substr($c, 0, 2) . '.' . substr($c, 2, 3) . '.' . substr($c, 5, 3) . '/' . substr($c, 8, 4) . '-' . substr($c, 12) : $c;
$linhas = static function () use ($u, $instalada): array { if (!$instalada) return []; $r = []; foreach (MigracaoCrud::selecionar($u, 'empresa_nova') as $l) { $l = array_change_key_case($l, CASE_UPPER); $r[(int)$l['CODNOVA']] = $l; } return $r; };
$bancoExiste = static function (string $b) use ($u): bool { $s = $u->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?'); $s->execute([$b]); return (int)$s->fetchColumn() > 0; };
// Pendências do processo (o que falta para poder criar)
$pendencias = static function (array $d) use ($cnpjValido, $UFS, $PERFIS): array {
    $p = []; $b = (array)($d['basicos'] ?? []);
    if (trim((string)($b['nome'] ?? '')) === '') $p[] = [1, P::L('Informe o nome da empresa no portal.', 'Enter the company name in the portal.', 'Informe el nombre de la empresa en el portal.')];
    if (!$cnpjValido((string)($b['cnpj'] ?? ''))) $p[] = [1, P::L('CNPJ da matriz inválido ou vazio.', 'Head office CNPJ invalid or empty.', 'CNPJ de la matriz inválido o vacío.')];
    if (!preg_match('/^g[a-z0-9]{2,40}_dbp$/', (string)($b['banco'] ?? ''))) $p[] = [1, P::L('Banco de dados: use g + letras/números + _dbp (ex.: gcliente_dbp).', 'Database: use g + letters/digits + _dbp (e.g. gclient_dbp).', 'Base de datos: use g + letras/números + _dbp (ej.: gcliente_dbp).')];
    $un = (array)($d['unidades'] ?? []);
    if (!$un) $p[] = [2, P::L('Inclua pelo menos uma unidade.', 'Add at least one unit.', 'Incluya al menos una unidad.')];
    foreach ($un as $i => $x) {
        $n = trim((string)($x['nome'] ?? '')) ?: '#' . ($i + 1);
        if (trim((string)($x['nome'] ?? '')) === '') $p[] = [2, sprintf(P::L('Unidade %s: falta o nome.', 'Unit %s: name missing.', 'Unidad %s: falta el nombre.'), $n)];
        if (!in_array((string)($x['uf'] ?? ''), $UFS, true) || trim((string)($x['cidade'] ?? '')) === '') $p[] = [2, sprintf(P::L('Unidade %s: falta UF/cidade (definem as leis estaduais e municipais).', 'Unit %s: state/city missing (they define state and municipal laws).', 'Unidad %s: falta estado/ciudad (definen las leyes estatales y municipales).'), $n)];
        if (trim((string)($x['cnpj'] ?? '')) !== '' && !$cnpjValido((string)$x['cnpj'])) $p[] = [2, sprintf(P::L('Unidade %s: CNPJ inválido.', 'Unit %s: invalid CNPJ.', 'Unidad %s: CNPJ inválido.'), $n)];
    }
    $us = (array)($d['usuarios'] ?? []); $adm = 0; $emails = [];
    foreach ($us as $i => $x) {
        $e = mb_strtolower(trim((string)($x['email'] ?? ''))); $n = trim((string)($x['nome'] ?? '')) ?: '#' . ($i + 1);
        if (trim((string)($x['nome'] ?? '')) === '' || !filter_var($e, FILTER_VALIDATE_EMAIL)) $p[] = [3, sprintf(P::L('Usuário %s: nome e e-mail válidos são obrigatórios.', 'User %s: valid name and e-mail are required.', 'Usuario %s: nombre y correo válidos son obligatorios.'), $n)];
        if ($e !== '' && isset($emails[$e])) $p[] = [3, sprintf(P::L('E-mail repetido: %s.', 'Repeated e-mail: %s.', 'Correo repetido: %s.'), $e)];
        $emails[$e] = true;
        if (!isset($PERFIS[(string)($x['perfil'] ?? '')])) $p[] = [3, sprintf(P::L('Usuário %s: escolha o perfil.', 'User %s: choose the profile.', 'Usuario %s: elija el perfil.'), $n)];
        if (($x['perfil'] ?? '') === 'PADRAO_ADM_EMPRESA') $adm++;
    }
    if ($adm === 0) $p[] = [3, P::L('Falta o administrador da empresa (perfil Administrador da empresa).', 'The company administrator is missing (Company administrator profile).', 'Falta el administrador de la empresa (perfil Administrador de la empresa).')];
    return $p;
};

if ($ajax) {
    P::conferirCsrf('empresa_nova_csrf', true);
    if (!$instalada) $json(['ok' => false, 'message' => P::L('Falta aplicar a migração 486.', 'Migration 486 is not applied.', 'Falta aplicar la migración 486.')], 503);
    $acao = (string)($_POST['acao'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($acao === 'cnpj') {   // dados públicos da Receita (BrasilAPI); não guarda sócios nem contatos
            $c = $digitos((string)($_POST['cnpj'] ?? ''));
            if (!$cnpjValido($c)) $json(['ok' => false, 'message' => P::L('CNPJ inválido.', 'Invalid CNPJ.', 'CNPJ inválido.')], 422);
            $ch = curl_init('https://brasilapi.com.br/api/cnpj/v1/' . $c);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => 'GreenPortal/4 (cadastro de empresa)', CURLOPT_HTTPHEADER => ['Accept: application/json']]);
            // mesmo cacert.pem das outras chamadas externas (LeiMonitor, BuscaSemantica): o PHP do servidor não tem a cadeia de certificados
            foreach (['E:\\wamp\\apps\\phpmyadmin5.2.3\\vendor\\composer\\ca-bundle\\res\\cacert.pem', 'C:\\wamp\\bin\\php\\cacert.pem', 'C:\\wamp64\\bin\\php\\cacert.pem', 'C:\\php\\cacert.pem',
                php_ini_loaded_file() ? dirname((string)php_ini_loaded_file()) . DIRECTORY_SEPARATOR . 'cacert.pem' : ''] as $ca) if ($ca !== '' && is_file($ca)) { curl_setopt($ch, CURLOPT_CAINFO, $ca); break; }
            $corpo = (string)curl_exec($ch); $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $erro = curl_error($ch); curl_close($ch);
            $r = json_decode($corpo, true);
            if ($http !== 200 || !is_array($r)) $json(['ok' => false, 'message' => P::L('Consulta pública indisponível ou CNPJ não encontrado', 'Public lookup unavailable or CNPJ not found', 'Consulta pública no disponible o CNPJ no encontrado') . " (HTTP $http" . ($erro ? ": $erro" : '') . ').'], 502);
            $tit = static fn(string $s): string => mb_convert_case(mb_strtolower(trim($s)), MB_CASE_TITLE, 'UTF-8');
            $end = trim(implode(', ', array_filter([trim(($r['descricao_tipo_de_logradouro'] ?? '') . ' ' . ($r['logradouro'] ?? '')), $r['numero'] ?? '', $r['complemento'] ?? '', $r['bairro'] ?? ''], static fn($x) => trim((string)$x) !== '')));
            $cnae = (string)($r['cnae_fiscal'] ?? '');
            $cnaeFmt = strlen($cnae) === 7 ? substr($cnae, 0, 4) . '-' . substr($cnae, 4, 1) . '/' . substr($cnae, 5) : $cnae;
            $sec = []; foreach ((array)($r['cnaes_secundarios'] ?? []) as $s) if (!empty($s['codigo'])) $sec[] = (string)$s['codigo'] . ' ' . (string)($s['descricao'] ?? '');
            $audit('CNPJ', $id ?: null, ['cnpj' => $c]);
            $json(['ok' => true, 'message' => P::L('Dados públicos carregados. Confira antes de salvar.', 'Public data loaded. Check before saving.', 'Datos públicos cargados. Verifique antes de guardar.'), 'dados' => [
                'cnpj' => $fmtCnpj($c), 'razao' => (string)($r['razao_social'] ?? ''), 'fantasia' => (string)($r['nome_fantasia'] ?? ''), 'matriz' => (int)($r['identificador_matriz_filial'] ?? 0) === 1,
                'situacao_rf' => (string)($r['descricao_situacao_cadastral'] ?? ''), 'porte' => (string)($r['porte'] ?? ''), 'cnae' => $cnaeFmt, 'cnae_desc' => (string)($r['cnae_fiscal_descricao'] ?? ''),
                'cnaes_sec' => implode(' | ', $sec), 'endereco' => $tit($end), 'cep' => preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', (string)($r['cep'] ?? '')), 'uf' => strtoupper((string)($r['uf'] ?? '')), 'cidade' => $tit((string)($r['municipio'] ?? '')),
                'abertura' => (string)($r['data_inicio_atividade'] ?? '')]]);
        }
        if ($acao === 'salvar') {
            $d = json_decode((string)($_POST['dados'] ?? ''), true);
            if (!is_array($d)) $json(['ok' => false, 'message' => P::L('Dados inválidos.', 'Invalid data.', 'Datos inválidos.')], 422);
            $b = (array)($d['basicos'] ?? []);
            $nome = mb_substr(trim((string)($b['nome'] ?? '')), 0, 150);
            if ($nome === '') $json(['ok' => false, 'message' => P::L('Informe pelo menos o nome da empresa para salvar o rascunho.', 'Enter at least the company name to save the draft.', 'Informe al menos el nombre de la empresa para guardar el borrador.')], 422);
            $b['banco'] = strtolower(trim((string)($b['banco'] ?? '')));
            $todas = $linhas();
            if ($id > 0 && !isset($todas[$id])) $json(['ok' => false, 'message' => P::L('Processo não encontrado.', 'Process not found.', 'Proceso no encontrado.')], 404);
            if ($id > 0 && $todas[$id]['SITUACAO'] !== 'RASCUNHO') $json(['ok' => false, 'message' => P::L('Este processo não é mais rascunho.', 'This process is no longer a draft.', 'Este proceso ya no es borrador.')], 409);
            if ($b['banco'] !== '') {
                if (preg_match('/^g[a-z0-9]{2,40}_dbp$/', $b['banco']) && $bancoExiste($b['banco'])) $json(['ok' => false, 'message' => sprintf(P::L('O banco %s já existe no servidor: escolha outro nome.', 'Database %s already exists: choose another name.', 'La base %s ya existe: elija otro nombre.'), $b['banco'])], 422);
                foreach ($todas as $k => $l) if ($k !== $id && strcasecmp((string)$l['BANCO'], $b['banco']) === 0) $json(['ok' => false, 'message' => sprintf(P::L('O banco %s já está reservado no processo de %s.', 'Database %s is already reserved by the process of %s.', 'La base %s ya está reservada en el proceso de %s.'), $b['banco'], $l['NOME'])], 422);
            }
            $d['basicos'] = $b;
            $etapa = max(1, min(4, (int)($_POST['etapa'] ?? 1)));
            $v = ['NOME' => $nome, 'CNPJ' => $fmtCnpj((string)($b['cnpj'] ?? '')), 'ETAPA' => $etapa, 'BANCO' => $b['banco'] ?: null, 'DADOS' => json_encode($d, JSON_UNESCAPED_UNICODE),
                'ALTERADO_EM' => date('Y-m-d H:i:s'), 'ALTERADO_POR' => mb_substr($quem, 0, 150)];
            if ($id > 0) MigracaoCrud::atualizar($u, 'empresa_nova', ['CODNOVA' => $id], $v);
            else { $id = MigracaoCrud::inserir($u, 'empresa_nova', $v + ['SITUACAO' => 'RASCUNHO', 'CRIADO_POR' => mb_substr($quem, 0, 150)]); }
            $audit('SALVAR', $id, ['nome' => $nome, 'etapa' => $etapa, 'unidades' => count((array)($d['unidades'] ?? [])), 'usuarios' => count((array)($d['usuarios'] ?? []))]);
            $pend = $pendencias($d);
            $json(['ok' => true, 'id' => $id, 'pendencias' => $pend, 'message' => P::L('Rascunho salvo.', 'Draft saved.', 'Borrador guardado.')]);
        }
        if ($acao === 'excluir') {
            $l = $linhas()[$id] ?? null;
            if (!$l) $json(['ok' => false, 'message' => P::L('Processo não encontrado.', 'Process not found.', 'Proceso no encontrado.')], 404);
            if ($l['SITUACAO'] !== 'RASCUNHO') $json(['ok' => false, 'message' => P::L('Só rascunho pode ser excluído.', 'Only drafts can be deleted.', 'Solo se puede eliminar un borrador.')], 409);
            $s = $u->prepare('CALL sp_crud_delete(?, ?)'); $s->execute(['empresa_nova', json_encode(['CODNOVA' => $id])]); while ($s->nextRowset()) {} $s->closeCursor();
            $audit('EXCLUIR', $id, ['nome' => $l['NOME']]);
            $json(['ok' => true, 'recarregar' => true, 'message' => P::L('Rascunho excluído.', 'Draft deleted.', 'Borrador eliminado.')]);
        }
        $json(['ok' => false, 'message' => P::L('Ação inválida.', 'Invalid action.', 'Acción inválida.')], 400);
    } catch (Throwable $e) { $json(['ok' => false, 'message' => $e->getMessage()], 500); }
}

P::cabecalho(P::L('Nova empresa', 'New company', 'Nueva empresa'), 'bi-building-add', 'gestao_empresas_nova',
    '.ne-tab{cursor:pointer}.ne-un td,.ne-us td{padding:2px!important}.ne-un input,.ne-un select,.ne-us input,.ne-us select{font-size:12px}.ne-pend li{margin-bottom:2px}');
echo '<p class="ps-ajuda small mb-2">' . P::e(P::L('Crie uma empresa cliente em etapas: dados básicos, unidades, principais usuários e revisão. O rascunho fica salvo a cada etapa. Nada é criado no banco da empresa antes do "Criar empresa".', 'Create a client company step by step: basic data, units, main users and review. The draft is saved at each step. Nothing is created in the company database before "Create company".', 'Cree una empresa cliente por etapas: datos básicos, unidades, usuarios principales y revisión. El borrador se guarda en cada etapa. No se crea nada en la base de la empresa antes de "Crear empresa".')) . '</p>';
if (!$instalada) { echo '<div class="alert alert-warning">' . P::e(P::L('Falta aplicar a migração 486.', 'Migration 486 is not applied.', 'Falta aplicar la migración 486.')) . '</div>'; P::rodape(); exit; }
echo '<div id="neMsg" class="mb-2"></div>';
$rows = []; $mapa = [];
foreach ($linhas() as $id => $l) {
    $d = json_decode((string)$l['DADOS'], true) ?: [];
    $mapa[$id] = ['id' => $id, 'etapa' => (int)$l['ETAPA'], 'situacao' => (string)$l['SITUACAO'], 'dados' => $d];
    $pend = count($pendencias($d));
    $acoes = '<button type="button" data-linha-acao="editar" data-ne-id="' . $id . '"></button><button type="button" data-linha-acao="excluir" data-ne-id="' . $id . '"></button>';
    $rows[] = ['cells' => [
        'NOME' => ['text' => (string)$l['NOME'], 'html' => P::e($l['NOME']) . greenPortalGridLocalLinha($acoes)],
        'CNPJ' => ['text' => (string)$l['CNPJ']],
        'ETAPA' => ['text' => ((int)$l['ETAPA']) . '. ' . ($ETAPAS[(int)$l['ETAPA']] ?? '')],
        'SITUACAO' => ['text' => $SIT[(string)$l['SITUACAO']] ?? (string)$l['SITUACAO']],
        'PEND' => ['text' => (string)$pend, 'html' => $pend ? '<span class="badge text-bg-warning">' . $pend . '</span>' : '<span class="badge text-bg-success">0</span>'],
        'UNID' => ['text' => (string)count((array)($d['unidades'] ?? []))],
        'USU' => ['text' => (string)count((array)($d['usuarios'] ?? []))],
        'BANCO' => ['text' => (string)$l['BANCO']],
        'ALT' => P::celData((string)($l['ALTERADO_EM'] ?: $l['CRIADO_EM'])) + ['title' => (string)$l['ALTERADO_POR']],
    ]];
}
$btn = static fn(string $acao, string $icone, string $cor, string $tit) => '<button type="button" class="btn btn-sm btn-outline-' . $cor . ' grid-crud-button" data-grid-acao-linha="' . $acao . '" disabled title="' . P::e($tit) . '" aria-label="' . P::e($tit) . '"><i class="bi ' . $icone . '"></i></button>';
P::grid([
    'transaction' => 'GESTAO_EMPRESAS_NOVA', 'fragment_class' => 'ne-grid', 'id' => 'empresaNovaGrid',
    'columns' => [
        'NOME' => ['label' => P::L('Empresa', 'Company', 'Empresa')], 'CNPJ' => ['label' => 'CNPJ', 'width' => '150px'],
        'ETAPA' => ['label' => P::L('Etapa', 'Step', 'Etapa'), 'filter' => 'select', 'width' => '150px'],
        'SITUACAO' => ['label' => P::L('Situação', 'Status', 'Situación'), 'filter' => 'select', 'width' => '100px'],
        'PEND' => ['label' => P::L('Pendências', 'Pending', 'Pendientes'), 'filter' => 'none', 'width' => '90px'],
        'UNID' => ['label' => P::L('Unidades', 'Units', 'Unidades'), 'filter' => 'none', 'width' => '80px'],
        'USU' => ['label' => P::L('Usuários', 'Users', 'Usuarios'), 'filter' => 'none', 'width' => '80px'],
        'BANCO' => ['label' => P::L('Banco', 'Database', 'Base'), 'width' => '150px'],
        'ALT' => ['label' => P::L('Alterado em', 'Changed on', 'Modificado el'), 'filter' => 'none', 'width' => '130px'],
    ],
    'rows' => $rows, 'buttons' => ['columns' => true], 'double_click_action' => 'editar',
    'extras' => '<button type="button" class="btn btn-sm btn-outline-success grid-crud-button" data-ne-novo title="' . P::e(P::L('Nova empresa', 'New company', 'Nueva empresa')) . '"><i class="bi bi-plus-lg"></i></button>'
        . $btn('editar', 'bi-pencil', 'primary', P::L('Continuar o processo selecionado', 'Continue the selected process', 'Continuar el proceso seleccionado'))
        . $btn('excluir', 'bi-trash', 'danger', P::L('Excluir o rascunho selecionado', 'Delete the selected draft', 'Eliminar el borrador seleccionado')),
    'empty' => P::L('Nenhuma empresa em criação.', 'No company being created.', 'Ninguna empresa en creación.'),
]);
$opUF = '<option value=""></option>' . implode('', array_map(static fn($x) => '<option>' . $x . '</option>', $UFS));
$opTipo = '<option value=""></option>' . implode('', array_map(static fn($x) => '<option>' . P::e($x) . '</option>', $TIPOS));
$opPerfil = '<option value=""></option>' . implode('', array_map(static fn($k, $v) => '<option value="' . $k . '">' . P::e($v) . '</option>', array_keys($PERFIS), $PERFIS));
$T = ['nova' => P::L('Nova empresa', 'New company', 'Nueva empresa'), 'aguarde' => P::L('Aguarde…', 'Please wait…', 'Espere…'), 'falha' => P::L('Falha de comunicação com o servidor.', 'Communication failure with the server.', 'Falla de comunicación con el servidor.'),
    'excluir' => P::L('Excluir o rascunho de', 'Delete the draft of', 'Eliminar el borrador de'), 'sem_pend' => P::L('Nenhuma pendência: tudo pronto para criar a empresa.', 'No pending items: ready to create the company.', 'Sin pendientes: listo para crear la empresa.'),
    'pend' => P::L('O que falta', 'What is missing', 'Lo que falta'), 'remover' => P::L('Remover', 'Remove', 'Quitar'), 'buscar' => P::L('Buscar dados públicos do CNPJ', 'Fetch public data of the CNPJ', 'Buscar datos públicos del CNPJ'),
    'criar_breve' => P::L('A criação da empresa (banco, universal, unidades, usuários e módulos) entra na próxima entrega.', 'Company creation (database, central record, units, users and modules) comes in the next delivery.', 'La creación de la empresa llega en la próxima entrega.'),
    'etapa' => $ETAPAS, 'perfis' => $PERFIS];
?>
<div class="modal fade" id="neModal" tabindex="-1" data-bs-backdrop="static"><div class="modal-dialog modal-xl modal-dialog-scrollable"><form id="neForm" class="modal-content" autocomplete="off">
  <div class="modal-header py-2"><h5 class="modal-title"><i class="bi bi-building-add me-1"></i><span id="neTitulo"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= P::e(P::L('Fechar', 'Close', 'Cerrar')) ?>"></button></div>
  <div class="modal-body">
    <ul class="nav nav-tabs mb-2" id="neAbas"><?php foreach ($ETAPAS as $n => $t): ?><li class="nav-item"><a class="nav-link ne-tab" data-ne-etapa="<?= $n ?>"><?= $n ?>. <?= P::e($t) ?></a></li><?php endforeach; ?></ul>
    <div id="neModalMsg"></div>
    <input type="hidden" name="id" value="0">
    <div data-ne-pane="1" class="row g-2">
      <div class="col-md-3"><label class="form-label">CNPJ <?= P::e(P::L('da matriz', 'of the head office', 'de la matriz')) ?> *</label><div class="input-group input-group-sm"><input class="form-control" data-b="cnpj" maxlength="18" data-sem-memoria><button class="btn btn-outline-primary" type="button" data-ne-cnpj title="<?= P::e($T['buscar']) ?>"><i class="bi bi-search"></i></button></div></div>
      <div class="col-md-5"><label class="form-label"><?= P::e(P::L('Razão social', 'Legal name', 'Razón social')) ?></label><input class="form-control form-control-sm" data-b="razao" maxlength="200" data-sem-memoria></div>
      <div class="col-md-4"><label class="form-label"><?= P::e(P::L('Nome fantasia', 'Trade name', 'Nombre de fantasía')) ?></label><input class="form-control form-control-sm" data-b="fantasia" maxlength="150" data-sem-memoria></div>
      <div class="col-md-4"><label class="form-label"><?= P::e(P::L('Nome da empresa no portal', 'Company name in the portal', 'Nombre de la empresa en el portal')) ?> *</label><input class="form-control form-control-sm" data-b="nome" maxlength="150" data-sem-memoria></div>
      <div class="col-md-3"><label class="form-label"><?= P::e(P::L('Banco de dados', 'Database', 'Base de datos')) ?> *</label><input class="form-control form-control-sm" data-b="banco" maxlength="45" placeholder="gcliente_dbp" data-sem-memoria></div>
      <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Idioma padrão', 'Default language', 'Idioma por defecto')) ?></label><select class="form-select form-select-sm" data-b="idioma"><option value="pt">Português</option><option value="en">English</option><option value="es">Español</option></select></div>
      <div class="col-md-3"><label class="form-label"><?= P::e(P::L('Início do contrato', 'Contract start', 'Inicio del contrato')) ?></label><input type="date" class="form-control form-control-sm" data-b="inicio"></div>
      <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Situação na Receita', 'Federal Revenue status', 'Situación en la Receita')) ?></label><input class="form-control form-control-sm" data-b="situacao_rf" readonly></div>
      <div class="col-md-2"><label class="form-label"><?= P::e(P::L('Porte', 'Size', 'Tamaño')) ?></label><input class="form-control form-control-sm" data-b="porte" readonly></div>
      <div class="col-md-2"><label class="form-label">CNAE <?= P::e(P::L('principal', 'main', 'principal')) ?></label><input class="form-control form-control-sm" data-b="cnae" maxlength="12" data-sem-memoria></div>
      <div class="col-md-6"><label class="form-label"><?= P::e(P::L('Descrição do CNAE', 'CNAE description', 'Descripción del CNAE')) ?></label><input class="form-control form-control-sm" data-b="cnae_desc" maxlength="300" data-sem-memoria></div>
      <div class="col-md-12"><label class="form-label">CNAEs <?= P::e(P::L('secundários', 'secondary', 'secundarios')) ?></label><textarea class="form-control form-control-sm" data-b="cnaes_sec" rows="2"></textarea></div>
      <div class="col-md-6"><label class="form-label"><?= P::e(P::L('Endereço da matriz', 'Head office address', 'Dirección de la matriz')) ?></label><input class="form-control form-control-sm" data-b="endereco" maxlength="300" data-sem-memoria></div>
      <div class="col-md-2"><label class="form-label">CEP</label><input class="form-control form-control-sm" data-b="cep" maxlength="10" data-sem-memoria></div>
      <div class="col-md-1"><label class="form-label">UF</label><select class="form-select form-select-sm" data-b="uf"><?= $opUF ?></select></div>
      <div class="col-md-3"><label class="form-label"><?= P::e(P::L('Cidade', 'City', 'Ciudad')) ?></label><input class="form-control form-control-sm" data-b="cidade" maxlength="100" data-sem-memoria></div>
      <div class="col-md-4"><label class="form-label"><?= P::e(P::L('Contato comercial (nome)', 'Commercial contact (name)', 'Contacto comercial (nombre)')) ?></label><input class="form-control form-control-sm" data-b="contato_nome" maxlength="150" data-sem-memoria></div>
      <div class="col-md-4"><label class="form-label"><?= P::e(P::L('Contato comercial (e-mail)', 'Commercial contact (e-mail)', 'Contacto comercial (correo)')) ?></label><input type="email" class="form-control form-control-sm" data-b="contato_email" maxlength="150" data-sem-memoria></div>
      <div class="col-md-4 d-flex align-items-end"><button type="button" class="btn btn-sm btn-outline-secondary" data-ne-matriz-unidade><i class="bi bi-plus-lg me-1"></i><?= P::e(P::L('Usar a matriz como 1ª unidade', 'Use the head office as the 1st unit', 'Usar la matriz como 1ª unidad')) ?></button></div>
    </div>
    <div data-ne-pane="2" hidden>
      <p class="small text-muted mb-1"><?= P::e(P::L('Uma linha por unidade. UF e cidade definem as leis estaduais e municipais. O botão de busca traz os dados públicos do CNPJ da unidade.', 'One row per unit. State and city define the state and municipal laws. The search button brings the unit CNPJ public data.', 'Una fila por unidad. Estado y ciudad definen las leyes estatales y municipales. El botón de búsqueda trae los datos públicos del CNPJ de la unidad.')) ?></p>
      <div class="table-responsive"><table class="table table-sm ne-un"><thead><tr><th style="min-width:160px"><?= P::e(P::L('Nome', 'Name', 'Nombre')) ?> *</th><th style="min-width:170px">CNPJ</th><th style="min-width:220px"><?= P::e(P::L('Endereço', 'Address', 'Dirección')) ?></th><th>CEP</th><th>UF *</th><th style="min-width:130px"><?= P::e(P::L('Cidade', 'City', 'Ciudad')) ?> *</th><th style="min-width:140px"><?= P::e(P::L('Tipo', 'Type', 'Tipo')) ?></th><th>CNAE</th><th><?= P::e(P::L('Grau de risco', 'Risk degree', 'Grado de riesgo')) ?></th><th><?= P::e(P::L('Funcionários', 'Employees', 'Empleados')) ?></th><th><?= P::e(P::L('Área (m²)', 'Area (m²)', 'Área (m²)')) ?></th><th></th></tr></thead><tbody id="neUnidades"></tbody></table></div>
      <button type="button" class="btn btn-sm btn-outline-success" data-ne-add-un><i class="bi bi-plus-lg me-1"></i><?= P::e(P::L('Incluir unidade', 'Add unit', 'Incluir unidad')) ?></button>
    </div>
    <div data-ne-pane="3" hidden>
      <p class="small text-muted mb-1"><?= P::e(P::L('O administrador da empresa é obrigatório. Os gestores são opcionais. Nenhum convite é enviado antes da criação; no final você decide se envia.', 'The company administrator is required. Managers are optional. No invitation is sent before creation; at the end you decide whether to send.', 'El administrador de la empresa es obligatorio. Los gestores son opcionales. No se envía ninguna invitación antes de la creación; al final usted decide si envía.')) ?></p>
      <div class="table-responsive"><table class="table table-sm ne-us"><thead><tr><th style="min-width:200px"><?= P::e(P::L('Nome', 'Name', 'Nombre')) ?> *</th><th style="min-width:220px">E-mail *</th><th style="min-width:180px"><?= P::e(P::L('Perfil', 'Profile', 'Perfil')) ?> *</th><th style="min-width:160px"><?= P::e(P::L('Função / área', 'Role / area', 'Función / área')) ?></th><th style="min-width:200px"><?= P::e(P::L('Unidades (vazio = todas)', 'Units (empty = all)', 'Unidades (vacío = todas)')) ?></th><th></th></tr></thead><tbody id="neUsuarios"></tbody></table></div>
      <button type="button" class="btn btn-sm btn-outline-success" data-ne-add-us><i class="bi bi-plus-lg me-1"></i><?= P::e(P::L('Incluir usuário', 'Add user', 'Incluir usuario')) ?></button>
    </div>
    <div data-ne-pane="4" hidden>
      <div id="neResumo" class="mb-2"></div>
      <div id="nePend"></div>
      <div class="alert alert-secondary py-2 small mb-0"><i class="bi bi-info-circle me-1"></i><?= P::e($T['criar_breve']) ?></div>
    </div>
  </div>
  <div class="modal-footer py-2">
    <button class="btn btn-sm btn-outline-secondary me-auto" type="button" data-ne-ant><i class="bi bi-chevron-left"></i> <?= P::e(P::L('Anterior', 'Previous', 'Anterior')) ?></button>
    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-dismiss="modal"><?= P::e(P::L('Fechar', 'Close', 'Cerrar')) ?></button>
    <button class="btn btn-sm btn-outline-primary" type="button" data-ne-salvar><i class="bi bi-save me-1"></i><?= P::e(P::L('Salvar rascunho', 'Save draft', 'Guardar borrador')) ?></button>
    <button class="btn btn-sm btn-primary" type="button" data-ne-prox><?= P::e(P::L('Salvar e avançar', 'Save and next', 'Guardar y avanzar')) ?> <i class="bi bi-chevron-right"></i></button>
  </div>
</form></div></div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var A = <?= json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, T = <?= json_encode($T, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, csrf = <?= json_encode($csrf) ?>;
  var OP_UF = <?= json_encode($opUF) ?>, OP_TIPO = <?= json_encode($opTipo) ?>, OP_PERFIL = <?= json_encode($opPerfil) ?>;
  var form = document.getElementById('neForm'), modalEl = document.getElementById('neModal'), msg = document.getElementById('neMsg'), mmsg = document.getElementById('neModalMsg');
  var etapa = 1, salvo = true;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function modal() { return bootstrap.Modal.getOrCreateInstance(modalEl); }
  function aberto() { return modalEl.classList.contains('show'); }
  function aviso(t, ok) { var el = aberto() ? mmsg : msg; el.className = 'alert py-2 ' + (ok === null ? 'alert-secondary' : ok ? 'alert-success' : 'alert-danger'); el.textContent = t; }
  function post(dados) {
    var d = new FormData(); d.append('csrf', csrf); Object.keys(dados).forEach(function (k) { d.append(k, dados[k]); });
    return fetch(window.location.pathname, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.json().catch(function () { return { ok: false, message: T.falha }; }); });
  }
  // ---- unidades e usuários (linhas)
  var CAMPOS_UN = ['nome', 'cnpj', 'endereco', 'cep', 'uf', 'cidade', 'tipo', 'cnae', 'grau', 'funcionarios', 'area'];
  function linhaUn(x) {
    x = x || {}; var tr = document.createElement('tr');
    tr.innerHTML = '<td><input class="form-control form-control-sm" data-u="nome" maxlength="150"></td>'
      + '<td><div class="input-group input-group-sm"><input class="form-control" data-u="cnpj" maxlength="18"><button class="btn btn-outline-primary" type="button" data-ne-cnpj-un title="' + esc(T.buscar) + '"><i class="bi bi-search"></i></button></div></td>'
      + '<td><input class="form-control form-control-sm" data-u="endereco" maxlength="300"></td><td><input class="form-control form-control-sm" data-u="cep" maxlength="10" style="width:90px"></td>'
      + '<td><select class="form-select form-select-sm" data-u="uf" style="width:70px">' + OP_UF + '</select></td><td><input class="form-control form-control-sm" data-u="cidade" maxlength="100"></td>'
      + '<td><select class="form-select form-select-sm" data-u="tipo">' + OP_TIPO + '</select></td><td><input class="form-control form-control-sm" data-u="cnae" maxlength="12" style="width:95px"></td>'
      + '<td><select class="form-select form-select-sm" data-u="grau" style="width:60px"><option></option><option>1</option><option>2</option><option>3</option><option>4</option></select></td>'
      + '<td><input type="number" min="0" class="form-control form-control-sm" data-u="funcionarios" style="width:85px"></td><td><input type="number" min="0" class="form-control form-control-sm" data-u="area" style="width:90px"></td>'
      + '<td><button type="button" class="btn btn-sm btn-outline-danger" data-ne-rem title="' + esc(T.remover) + '"><i class="bi bi-x-lg"></i></button></td>';
    CAMPOS_UN.forEach(function (k) { var el = tr.querySelector('[data-u="' + k + '"]'); if (el) el.value = x[k] == null ? '' : x[k]; });
    document.getElementById('neUnidades').appendChild(tr);
  }
  var CAMPOS_US = ['nome', 'email', 'perfil', 'funcao', 'unidades'];
  function linhaUs(x) {
    x = x || {}; var tr = document.createElement('tr');
    tr.innerHTML = '<td><input class="form-control form-control-sm" data-s="nome" maxlength="150"></td><td><input type="email" class="form-control form-control-sm" data-s="email" maxlength="150"></td>'
      + '<td><select class="form-select form-select-sm" data-s="perfil">' + OP_PERFIL + '</select></td><td><input class="form-control form-control-sm" data-s="funcao" maxlength="100"></td>'
      + '<td><input class="form-control form-control-sm" data-s="unidades" maxlength="500" placeholder="' + esc(T.etapa[2]) + '"></td>'
      + '<td><button type="button" class="btn btn-sm btn-outline-danger" data-ne-rem title="' + esc(T.remover) + '"><i class="bi bi-x-lg"></i></button></td>';
    CAMPOS_US.forEach(function (k) { var el = tr.querySelector('[data-s="' + k + '"]'); if (el) el.value = x[k] == null ? '' : x[k]; });
    document.getElementById('neUsuarios').appendChild(tr);
  }
  function coletar() {
    var b = {}; form.querySelectorAll('[data-b]').forEach(function (el) { b[el.getAttribute('data-b')] = el.value.trim(); });
    var un = []; document.querySelectorAll('#neUnidades tr').forEach(function (tr) { var x = {}, vazio = true; CAMPOS_UN.forEach(function (k) { var v = tr.querySelector('[data-u="' + k + '"]').value.trim(); x[k] = v; if (v) vazio = false; }); if (!vazio) un.push(x); });
    var us = []; document.querySelectorAll('#neUsuarios tr').forEach(function (tr) { var x = {}, vazio = true; CAMPOS_US.forEach(function (k) { var v = tr.querySelector('[data-s="' + k + '"]').value.trim(); x[k] = v; if (v) vazio = false; }); if (!vazio) us.push(x); });
    return { basicos: b, unidades: un, usuarios: us };
  }
  function mostrar(n) {
    etapa = n;
    document.querySelectorAll('[data-ne-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-ne-pane') !== String(n); });
    document.querySelectorAll('[data-ne-etapa]').forEach(function (a) { a.classList.toggle('active', a.getAttribute('data-ne-etapa') === String(n)); });
    form.querySelector('[data-ne-ant]').disabled = n === 1; form.querySelector('[data-ne-prox]').hidden = n === 4;
    if (n === 4) resumo();
  }
  function resumo(pend) {
    var d = coletar(), b = d.basicos;
    document.getElementById('neResumo').innerHTML = '<div class="row small"><div class="col-md-6"><b>' + esc(b.nome || '—') + '</b><br>' + esc(b.razao) + '<br>CNPJ ' + esc(b.cnpj) + ' · ' + esc(b.situacao_rf) + '<br>CNAE ' + esc(b.cnae) + ' ' + esc(b.cnae_desc)
      + '<br>' + esc(b.endereco) + ' · ' + esc(b.cidade) + '/' + esc(b.uf) + '<br><span class="text-muted">' + esc(b.banco) + '</span></div><div class="col-md-6"><b>' + d.unidades.length + ' ' + esc(T.etapa[2]).toLowerCase() + '</b>: '
      + d.unidades.map(function (x) { return esc(x.nome) + (x.cidade ? ' (' + esc(x.cidade) + '/' + esc(x.uf) + ')' : ''); }).join(', ') + '<br><b>' + d.usuarios.length + ' ' + esc(T.etapa[3]).toLowerCase() + '</b>: '
      + d.usuarios.map(function (x) { return esc(x.nome) + ' · ' + esc(T.perfis[x.perfil] || '?'); }).join(', ') + '</div></div>';
    if (pend) document.getElementById('nePend').innerHTML = pend.length ? '<div class="alert alert-warning py-2 small"><b>' + esc(T.pend) + '</b><ul class="mb-0 ne-pend">' + pend.map(function (p) { return '<li>' + p[0] + '. ' + esc(T.etapa[p[0]]) + ': ' + esc(p[1]) + '</li>'; }).join('') + '</ul></div>' : '<div class="alert alert-success py-2 small">' + esc(T.sem_pend) + '</div>';
  }
  function salvar(prox) {
    if (form.elements.id.value === '0' && !coletar().basicos.nome) { if (prox) mostrar(prox); return Promise.resolve(); }   // novo, ainda sem nome: só navega
    aviso(T.aguarde, null);
    return post({ acao: 'salvar', id: form.elements.id.value, etapa: prox || etapa, dados: JSON.stringify(coletar()) }).then(function (j) {
      aviso(j.message || '', !!j.ok);
      if (j.ok) { form.elements.id.value = j.id; salvo = true; if (prox) mostrar(prox); resumo(j.pendencias); }
      return j;
    }).catch(function () { aviso(T.falha, false); });
  }
  function abrir(a) {
    form.reset(); mmsg.className = ''; mmsg.textContent = ''; document.getElementById('nePend').innerHTML = '';
    document.getElementById('neUnidades').innerHTML = ''; document.getElementById('neUsuarios').innerHTML = '';
    form.elements.id.value = a ? a.id : 0;
    var d = a ? a.dados || {} : {};
    form.querySelectorAll('[data-b]').forEach(function (el) { var v = (d.basicos || {})[el.getAttribute('data-b')]; if (v != null) el.value = v; });
    (d.unidades || []).forEach(linhaUn); if (!(d.unidades || []).length) linhaUn();
    (d.usuarios || []).forEach(linhaUs); if (!(d.usuarios || []).length) linhaUs({ perfil: 'PADRAO_ADM_EMPRESA' });
    document.getElementById('neTitulo').textContent = a ? ((d.basicos || {}).nome || T.nova) : T.nova;
    mostrar(a ? Math.max(1, Math.min(4, a.etapa)) : 1); salvo = true;
    modal().show();
  }
  function aplicarCnpj(alvo, x) {   // alvo: função (campo, valor)
    ['cnpj', 'endereco', 'cep', 'uf', 'cidade', 'cnae'].forEach(function (k) { if (x[k]) alvo(k, x[k]); });
  }
  form.addEventListener('input', function () { salvo = false; });
  document.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-ne-novo]')) return abrir(null);
    var b = ev.target.closest('[data-linha-acao][data-ne-id]');
    if (b) { var a = A[b.getAttribute('data-ne-id')]; if (!a) return; if (b.getAttribute('data-linha-acao') === 'editar') return abrir(a);
      if (b.getAttribute('data-linha-acao') === 'excluir') return window.GPDialogo.confirmar(T.excluir + ' ' + ((a.dados.basicos || {}).nome || '') + '?', function () { post({ acao: 'excluir', id: a.id }).then(function (j) { aviso(j.message || '', !!j.ok); if (j.ok) setTimeout(function () { location.reload(); }, 700); }); }); }
    var t = ev.target.closest('[data-ne-etapa]'); if (t) { salvar(+t.getAttribute('data-ne-etapa')); return; }
    if (ev.target.closest('[data-ne-ant]')) return salvar(Math.max(1, etapa - 1));
    if (ev.target.closest('[data-ne-prox]')) return salvar(Math.min(4, etapa + 1));
    if (ev.target.closest('[data-ne-salvar]')) return salvar(0);
    if (ev.target.closest('[data-ne-add-un]')) return linhaUn();
    if (ev.target.closest('[data-ne-add-us]')) return linhaUs();
    var r = ev.target.closest('[data-ne-rem]'); if (r) { r.closest('tr').remove(); salvo = false; return; }
    if (ev.target.closest('[data-ne-matriz-unidade]')) {
      var bb = coletar().basicos; linhaUn({ nome: bb.fantasia || bb.nome || bb.razao, cnpj: bb.cnpj, endereco: bb.endereco, cep: bb.cep, uf: bb.uf, cidade: bb.cidade, cnae: bb.cnae });
      salvar(2); return;
    }
    if (ev.target.closest('[data-ne-cnpj]')) {
      var c = form.querySelector('[data-b="cnpj"]').value; aviso(T.aguarde, null);
      post({ acao: 'cnpj', id: form.elements.id.value, cnpj: c }).then(function (j) {
        aviso(j.message || '', !!j.ok); if (!j.ok) return;
        Object.keys(j.dados).forEach(function (k) { var el = form.querySelector('[data-b="' + k + '"]'); if (el && j.dados[k] !== '' && j.dados[k] != null) el.value = j.dados[k]; });
        var nm = form.querySelector('[data-b="nome"]'); if (!nm.value) nm.value = j.dados.fantasia || j.dados.razao;
        var bc = form.querySelector('[data-b="banco"]'); if (!bc.value) bc.value = 'g' + (j.dados.fantasia || j.dados.razao || '').normalize('NFD').replace(/[^A-Za-z0-9]/g, '').toLowerCase().slice(0, 20) + '_dbp';
        salvo = false;
      }).catch(function () { aviso(T.falha, false); });
      return;
    }
    var bu = ev.target.closest('[data-ne-cnpj-un]');
    if (bu) {
      var tr = bu.closest('tr'), cc = tr.querySelector('[data-u="cnpj"]').value; aviso(T.aguarde, null);
      post({ acao: 'cnpj', id: form.elements.id.value, cnpj: cc }).then(function (j) {
        aviso(j.message || '', !!j.ok); if (!j.ok) return;
        aplicarCnpj(function (k, v) { var el = tr.querySelector('[data-u="' + k + '"]'); if (el) el.value = v; }, j.dados);
        var nm = tr.querySelector('[data-u="nome"]'); if (!nm.value) nm.value = j.dados.fantasia || j.dados.cidade;
        salvo = false;
      }).catch(function () { aviso(T.falha, false); });
    }
  });
  modalEl.addEventListener('hidden.bs.modal', function () { if (form.elements.id.value !== '0') location.reload(); });
});
</script>
<?php P::rodape(); ?>
