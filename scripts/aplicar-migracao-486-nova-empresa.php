<?php
declare(strict_types=1);

/*
 * Migração 486 (10/12/2026) — Gestão das Empresas › Nova empresa (processo de criação em etapas; decisão do usuário de 10/12).
 * Universal (guniversal_dbp):
 *   1. tabela empresa_nova (um processo por linha): nome, CNPJ, etapa, situação RASCUNHO / CRIANDO / CRIADA / ERRO, banco e
 *      código da empresa criados, os dados das etapas em JSON (DADOS: dados básicos, unidades, usuários), log e quem/quando.
 *      Nada é criado no banco da empresa até o "Criar empresa" (etapa 6, entrega seguinte).
 *   2. menu GESTAO_EMPRESAS_NOVA "Nova empresa" na 1ª posição de Gestão das Empresas (só o ADMINISTRADOR: MENUS_SO_ADMIN).
 *   3. ajuda da tela.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-486-nova-empresa.php [--simular]
 */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '486', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
try {
    $cat = new MenuCatalogoService($env); $u = $cat->universal();
    $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // 1. tabela
    $existe = MigracaoCrud::existe($u, 'empresa_nova');
    if ($simular) $rel['tabela'] = $existe ? 'empresa_nova já existe' : 'empresa_nova será criada';
    elseif (!$existe) {
        $u->exec("CREATE TABLE IF NOT EXISTS `empresa_nova` (
            `CODNOVA` INT NOT NULL AUTO_INCREMENT,
            `NOME` VARCHAR(150) COLLATE utf8mb4_0900_ai_ci NOT NULL,
            `CNPJ` VARCHAR(20) COLLATE utf8mb4_0900_ai_ci NULL,
            `ETAPA` TINYINT NOT NULL DEFAULT 1,
            `SITUACAO` VARCHAR(20) COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT 'RASCUNHO',
            `BANCO` VARCHAR(64) COLLATE utf8mb4_0900_ai_ci NULL,
            `CODEMPRESA` INT NULL,
            `DADOS` LONGTEXT COLLATE utf8mb4_0900_ai_ci NULL,
            `LOG` LONGTEXT COLLATE utf8mb4_0900_ai_ci NULL,
            `CRIADO_EM` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `CRIADO_POR` VARCHAR(150) COLLATE utf8mb4_0900_ai_ci NULL,
            `ALTERADO_EM` DATETIME NULL,
            `ALTERADO_POR` VARCHAR(150) COLLATE utf8mb4_0900_ai_ci NULL,
            PRIMARY KEY (`CODNOVA`),
            KEY `ix_empresa_nova_situacao` (`SITUACAO`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
        $rel['tabela'] = 'empresa_nova criada';
    } else $rel['tabela'] = 'empresa_nova já existia';

    // 2. menu na 1ª posição de Gestão das Empresas
    $grupo = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'GESTAO_EMPRESAS']);
    if (!$grupo) throw new RuntimeException('menu GESTAO_EMPRESAS não existe (aplicar a 485)');
    $dados = ['codmenu_pai' => (int)$grupo['codmenu'], 'modulo' => $grupo['modulo'] ?? null, 'codigo' => 'GESTAO_EMPRESAS_NOVA', 'label' => 'Nova empresa',
        'label_pt' => 'Nova empresa', 'label_en' => 'New company', 'label_es' => 'Nueva empresa', 'url' => '/principal/gestao_empresas_nova.php',
        'nivel' => (int)($grupo['nivel'] ?? 0) + 1, 'ordem' => 10, 'icone' => 'bi-building-add', 'ativo' => 1];
    $m = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'GESTAO_EMPRESAS_NOVA']);
    if ($simular) $rel['menu'] = $m ? 'já existe' : 'será criado na 1ª posição de Gestão das Empresas';
    else { $g = $cat->gravar($dados, $m ? (int)$m['codmenu'] : null); $rel['menu'] = 'codmenu ' . $g['codmenu'] . ', ' . count($g['empresas']) . ' empresa(s)';
        $err = array_filter($g['empresas'], static fn($r) => str_starts_with((string)$r, 'ERRO')); if ($err) { $rel['ok'] = false; $rel['menu_erros'] = $err; } }

    // 3. ajuda
    $tit = ['Nova empresa', 'New company', 'Nueva empresa'];
    $txt = [
        '<p>Processo de criação de uma empresa cliente, em etapas. O rascunho fica salvo a cada etapa: dá para parar e continuar depois.</p><ol><li><strong>Dados básicos</strong>: CNPJ da matriz e <em>Buscar dados públicos</em> (Receita Federal: razão social, endereço, CNAE, situação), nome no portal, banco de dados e idioma.</li><li><strong>Unidades</strong>: uma linha por unidade, com CNPJ (busca os dados públicos da filial), endereço, UF/cidade (definem os âmbitos das leis), tipo, CNAE, grau de risco (NR 4), funcionários e área.</li><li><strong>Principais usuários</strong>: o administrador da empresa (obrigatório) e os gestores, com o perfil padrão de cada um. Nenhum convite é enviado antes da criação.</li><li><strong>Revisão</strong>: resumo e o que falta. A criação (banco, universal, unidades, usuários e módulos) entra na próxima entrega.</li></ol><p>Só o administrador do Green usa esta tela.</p>',
        '<p>Step-by-step creation of a client company. The draft is saved at each step: you can stop and continue later.</p><ol><li><strong>Basic data</strong>: head office CNPJ and <em>Fetch public data</em> (Federal Revenue: legal name, address, CNAE, status), portal name, database and language.</li><li><strong>Units</strong>: one row per unit, with CNPJ (fetches the branch public data), address, state/city (they define the law scopes), type, CNAE, risk degree (NR 4), employees and area.</li><li><strong>Main users</strong>: the company administrator (required) and the managers, with each one\'s standard profile. No invitation is sent before creation.</li><li><strong>Review</strong>: summary and what is missing. Creation (database, central record, units, users and modules) comes in the next delivery.</li></ol><p>Green administrator only.</p>',
        '<p>Creación de una empresa cliente por etapas. El borrador se guarda en cada etapa: se puede parar y continuar después.</p><ol><li><strong>Datos básicos</strong>: CNPJ de la matriz y <em>Buscar datos públicos</em> (Receita Federal: razón social, dirección, CNAE, situación), nombre en el portal, base de datos e idioma.</li><li><strong>Unidades</strong>: una fila por unidad, con CNPJ (busca los datos públicos de la filial), dirección, estado/ciudad (definen los ámbitos de las leyes), tipo, CNAE, grado de riesgo (NR 4), empleados y área.</li><li><strong>Usuarios principales</strong>: el administrador de la empresa (obligatorio) y los gestores, con el perfil estándar de cada uno. No se envía ninguna invitación antes de la creación.</li><li><strong>Revisión</strong>: resumen y lo que falta. La creación (base, registro central, unidades, usuarios y módulos) llega en la próxima entrega.</li></ol><p>Solo el administrador de Green.</p>',
    ];
    if (MigracaoCrud::existe($u, 'ajuda_transacoes')) {
        $a = MigracaoCrud::primeiro($u, 'ajuda_transacoes', ['transacao' => 'GESTAO_EMPRESAS_NOVA']);
        $d = ['ativo' => 1]; foreach (['pt', 'en', 'es'] as $i => $lg) { $d['titulo_' . $lg] = $tit[$i]; $d['texto_' . $lg] = $txt[$i]; }
        if ($simular) $rel['ajuda'] = $a ? 'será atualizada' : 'será incluída';
        elseif ($a) { MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => 'GESTAO_EMPRESAS_NOVA'], $d); $rel['ajuda'] = 'atualizada'; }
        else { MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => 'GESTAO_EMPRESAS_NOVA'] + $d); $rel['ajuda'] = 'incluída'; }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
