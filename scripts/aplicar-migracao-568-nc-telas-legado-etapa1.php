<?php
declare(strict_types=1);

/*
 * Migração 568 (29/12/2026) — Não Conformidades: etapa 1 da adaptação ao legado (decisão do usuário: a Nathalia deve encontrar
 * no greenportal as mesmas transações do legado, com os mesmos nomes, na mesma estrutura de pastas, mas com melhorias).
 *   Ocorrencias por fornecedor  — NCs do fornecedor (tipo 1) com as 31 colunas do legado (nc_ocorrencias_por_fornecedor);
 *   Ocorrencias por cliente     — NCs do cliente (tipo 2) com as 29 colunas do legado (nc_ocorrencias_por_cliente);
 *   Clientes não conformidades › Relatorio de Não conformidades Clientes — as 14 colunas da transação ncRelatorioClientes;
 *   Administração › Cadastros gerais › Categorias — cadastro de nc_categorias (no legado, Administração NC › Categorias).
 * Em cada empresa com Não Conformidades:
 *   vw_nc_ocorrencias_por_fornecedor[_envolvido], vw_nc_ocorrencias_por_cliente[_envolvido] — sobre as views da Lista geral
 *   (vlistadeocorrenciasnc / vminhasocorrenciasnc), com as colunas de fornecedor e de cliente; *_envolvido = mesmas linhas por
 *   CODUSUARIO_ENVOLVIDO, para quem não tem "visualizar total" (mesmo escopo da Lista geral). Nada é gravado nas NCs.
 *   nc_categorias: chave AUTO_INCREMENT a partir de 50001 (os do legado ficam só para consulta até a virada), coluna ATIVO, view
 *   vw_nc_cad_categorias, nome repetido bloqueado e a categoria "Fornecedores" protegida contra renomear e excluir (a NC do
 *   fornecedor escolhe as listas de distribuição por esse nome). O sincronismo (@gp_sinc_legado = 1) não é bloqueado.
 *   Permissões iniciais: as três listas = os perfis que veem a Lista geral (visualizar, visualizar total, exportar, PDF e
 *   arquivos, como lá); Categorias = os mesmos perfis e permissões de Listas de distribuição.
 * Universal: menus (replicados), pasta "Clientes não conformidades" (como no legado) e ajuda PT/EN/ES das quatro telas.
 * Só leitura, para conferência: na Crown, a view do legado do Relatório de NC Clientes, as funções de prazo do legado e os
 * vínculos lista × categoria do legado que faltam no greenportal.
 * lg1044 (29/12/2026): Prazo(Em dias) e Data de resposta do fornecedor como no legado (funções getNCPrazo e getNCDtaPlano):
 *   a data de resposta é a criação da primeira ação do plano (pelas causas da NC) e o prazo é a quantidade de dias entre a data
 *   de conhecimento do fornecedor e essa resposta; sem uma das datas, "Não definido". NC do greenportal sem ação: a data de
 *   resposta gravada na própria NC.
 * Pode rodar de novo. Uso: php scripts\aplicar-migracao-568-nc-telas-legado-etapa1.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/NaoConformidadeCadastros.php';
require_once dirname(__DIR__) . '/classes/NaoConformidadeAdministracao.php';
require_once dirname(__DIR__) . '/classes/NaoConformidadeMenus.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '568', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'menus' => [], 'empresas' => []];
const M568_LISTA = 'NAO_CONFORMIDADES_LISTA_OCORRENCIAS';
const M568_LISTAS_DIST = 'NAO_CONFORMIDADES_LISTAS_DISTRIBUICAO';
const M568_PASTA_CLIENTES = 'NAO_CONFORMIDADES_PASTA_CLIENTES';
const M568_FORN = 'NAO_CONFORMIDADES_OCORRENCIAS_POR_FORNECEDOR';
const M568_CLI = 'NAO_CONFORMIDADES_OCORRENCIAS_POR_CLIENTE';
const M568_REL = 'NAO_CONFORMIDADES_RELATORIO_CLIENTES';
const M568_CAT = 'NAO_CONFORMIDADES_CAD_CATEGORIAS';

/** Texto num só conjunto de caracteres (filtros e ordenação sem "Illegal mix of collations"). */
function t568(string $x): string { return "(CONVERT($x USING utf8mb4) COLLATE utf8mb4_0900_ai_ci)"; }

$cat = new MenuCatalogoService(GreenPortalDatabase::env());

// ---------------------------------------------------------------- menus (universal → empresas)
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $raiz = MigracaoCrud::primeiro($u, 'menus', ['codigo' => 'NAO_CONFORMIDADES']);
    if (!$raiz) throw new RuntimeException('o universal não tem o menu NAO_CONFORMIDADES');
    $raiz = array_change_key_case($raiz);
    $cod = static function (string $codigo) use ($u): ?int { $m = MigracaoCrud::primeiro($u, 'menus', ['codigo' => $codigo]); return $m ? (int)array_change_key_case($m)['codmenu'] : null; };
    $grava = static function (array $dados) use ($cat, $u, $cod, $simular, &$rel): ?int {
        $atual = $cod($dados['codigo']);
        if ($simular) { $rel['menus'][$dados['codigo']] = $atual ? "já existe (codmenu $atual)" : 'será criado: ' . $dados['label']; return $atual; }
        $g = $cat->gravar($dados + ['modulo' => 'NAO_CONFORMIDADES', 'ativo' => 1, 'label_pt' => $dados['label']], $atual);
        $rel['menus'][$dados['codigo']] = ($atual ? 'atualizado' : 'criado') . ' (codmenu ' . $g['codmenu'] . ')';
        foreach ($g['empresas'] as $b => $r) if (str_starts_with((string)$r, 'ERRO')) { $rel['ok'] = false; $rel['menus_empresas'][$b][] = $dados['codigo'] . ': falha: ' . substr((string)$r, 6); }
        return (int)$g['codmenu'];
    };
    $n2 = (int)$raiz['nivel'] + 1;
    $grava(['codmenu_pai' => (int)$raiz['codmenu'], 'codigo' => M568_FORN, 'label' => 'Ocorrencias por fornecedor', 'label_en' => 'Occurrences by supplier', 'label_es' => 'Ocurrencias por proveedor',
        'url' => '/principal/naoconformidades_ocorrenciasporfornecedor.php', 'nivel' => $n2, 'ordem' => 12, 'icone' => 'bi-truck']);
    $grava(['codmenu_pai' => (int)$raiz['codmenu'], 'codigo' => M568_CLI, 'label' => 'Ocorrencias por cliente', 'label_en' => 'Incidents by client', 'label_es' => 'Ocurrencias por cliente',
        'url' => '/principal/naoconformidades_ocorrenciasporcliente.php', 'nivel' => $n2, 'ordem' => 13, 'icone' => 'bi-person-vcard']);
    // pasta do legado: aparece quando o usuário vê algum item dela (MenuService), não precisa de permissão
    $pasta = $grava(['codmenu_pai' => (int)$raiz['codmenu'], 'codigo' => M568_PASTA_CLIENTES, 'label' => 'Clientes não conformidades', 'label_en' => 'Customer nonconformities', 'label_es' => 'No conformidades de clientes',
        'url' => null, 'nivel' => $n2, 'ordem' => 28, 'icone' => 'bi-buildings']);
    $grava(['codmenu_pai' => (int)($pasta ?? 0), 'codigo' => M568_REL, 'label' => 'Relatorio de Não conformidades Clientes', 'label_en' => 'Customer Non-compliance Report', 'label_es' => 'Informe de No conformidades de Clientes',
        'url' => '/principal/naoconformidades_relatorioclientes.php', 'nivel' => $n2 + 1, 'ordem' => 5, 'icone' => 'bi-file-earmark-bar-graph']);
    $c = NaoConformidadeCadastros::LISTA['categorias'];
    $grava(['codmenu_pai' => (int)(NaoConformidadeMenus::paiNoUniversal($u, NaoConformidadeAdministracao::SUB_CADASTROS) ?? 0), 'codigo' => M568_CAT, 'label' => $c['rotulo'][0], 'label_en' => $c['rotulo'][1], 'label_es' => $c['rotulo'][2],
        'url' => $c['url'], 'nivel' => $n2 + 2, 'ordem' => 80, 'icone' => $c['icone']]);
} catch (Throwable $x) { $rel['ok'] = false; $rel['menus']['falha'] = $x->getMessage(); }

// ---------------------------------------------------------------- cada empresa
foreach ($cat->empresas() as $banco => $p) {
    $e = [];
    try {
        $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $p->exec('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $q = static function (string $sql, array $a = []) use ($p): array { $s = $p->prepare($sql); $s->execute($a); $r = $s->columnCount() ? $s->fetchAll(PDO::FETCH_ASSOC) : []; $s->closeCursor(); return $r; };
        $existe = static fn(string $t, ?string $sch = null): bool => (int)$q('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = COALESCE(?, DATABASE()) AND LOWER(TABLE_NAME) = ?', [$sch, strtolower($t)])[0]['n'] > 0;
        $col = static fn(string $t, string $c): bool => (int)$q('SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = ? AND LOWER(COLUMN_NAME) = ?', [strtolower($t), strtolower($c)])[0]['n'] > 0;
        if (!$existe('nc_indicacao_ocorrencia') || !$existe('vlistadeocorrenciasnc') || !$existe('vminhasocorrenciasnc')) { $rel['empresas'][$banco] = 'sem Não Conformidades: ignorada'; continue; }
        $oc = static fn(string $c, string $exp = ''): string => $col('nc_indicacao_ocorrencia', $c) ? ($exp !== '' ? str_replace('@', "o.`$c`", $exp) : "o.`$c`") : 'NULL';
        $data = static fn(string $c): string => $col('nc_indicacao_ocorrencia', $c) ? "DATE_FORMAT(o.`$c`, '%d/%m/%Y')" : 'NULL';

        // ---- views das três telas
        $views = [];
        foreach (['vlistadeocorrenciasnc' => '', 'vminhasocorrenciasnc' => '_envolvido'] as $base => $suf) {
            $env = $suf ? ', v.`CODUSUARIO_ENVOLVIDO` AS `CODUSUARIO_ENVOLVIDO`' : '';
            // Ocorrencias por fornecedor (legado: tipo 1 com fornecedor informado)
            $temForn = $existe('fo_fornecedores') && $col('nc_indicacao_ocorrencia', 'CODFORNECEDOR');
            // legado: getNCDtaPlano = criação da primeira ação do plano (pelas causas); getNCPrazo*-1 = dias entre o conhecimento do
            // fornecedor e essa data
            $temPlano = $existe('nc_causas') && $existe('nc_planodeacao') && $col('nc_planodeacao', 'data_de_criacao') && $col('nc_planodeacao', 'CODCAUSA');
            $conhec = $col('nc_indicacao_ocorrencia', 'data_de_conhecimento_fornecedor') ? 'o.data_de_conhecimento_fornecedor' : 'NULL';
            $resposta = $temPlano ? 'pp.PRIMEIRO_PLANO' : 'NULL';
            if ($col('nc_indicacao_ocorrencia', 'data_de_reposta_do_fornecedor')) $resposta = "COALESCE($resposta, o.data_de_reposta_do_fornecedor)";
            $prazoDias = t568("COALESCE(CAST(DATEDIFF(" . ($temPlano ? 'pp.PRIMEIRO_PLANO' : 'NULL') . ", $conhec) AS CHAR), 'Não definido')");
            $joinPlano = $temPlano ? ' LEFT JOIN (SELECT c.CODOCORRENCIA, MIN(pa.data_de_criacao) AS PRIMEIRO_PLANO FROM nc_causas c JOIN nc_planodeacao pa ON pa.CODCAUSA = c.CODCAUSA GROUP BY c.CODOCORRENCIA) pp ON pp.CODOCORRENCIA = o.CODOCORRENCIA' : '';
            $views["vw_nc_ocorrencias_por_fornecedor$suf"] = "SELECT v.CODOCORRENCIA, v.DSCUNIDADE, v.NRANO, v.DATA_OCORRENCIA, " . t568($temForn ? 'f.razaosocial' : 'NULL') . ' AS RAZAOSOCIAL,'
                . ' v.SUMARIO_DA_OCORRENCIA, v.DESCRICAO, v.ETAPA, v.NOME_GESTOR, v.NOME_RESPONSAVEL, v.NOME_EMISSOR, v.SITUACAO, v.DSCAREA, v.DSCTIPOOCORRENCIA AS CLASSIFICACAO,'
                . ' v.DSCTIPONAOCONFORMIDADE, v.DSCLISTA, v.PROVIDENCIA AS DADOSCOMPLEMENTARES, v.ANALISE_DA_PROVIDENCIA AS ACAOIMEDIATA, v.DSCTIPOACAO, v.DSCORIGEMACAO,'
                . ' v.POSSIBILIDADE, v.RISCO, v.DATA_DE_CONCLUSAO_PREVISTA, v.ANALISE_DA_CAUSA, v.VERIFICACAO_DA_EFICACIA, v.RECUSA_DO_GESTOR,'
                . " $prazoDias AS PRAZO_ANALISE, " . $data('data_de_conhecimento_fornecedor') . ' AS DATA_DE_CONHECIMENTO_FORNECEDOR, ' . "DATE_FORMAT($resposta, '%d/%m/%Y') AS DATA_RESPOSTA_FORNECEDOR,"
                . " v.ENCERRADO, v.NOME_DO_GESTOR, v.NOME_DO_RESPONSAVEL$env"
                . " FROM `$base` v JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = v.CODOCORRENCIA"
                . ($temForn ? ' LEFT JOIN fo_fornecedores f ON f.codfornecedor = o.CODFORNECEDOR' : '') . $joinPlano
                . ' WHERE v.CODTIPONAOCONFORMIDADE = 1' . ($temForn ? ' AND COALESCE(o.CODFORNECEDOR, 0) > 0' : '');
            // Ocorrencias por cliente e Relatorio de Não conformidades Clientes (legado: tipo 2)
            $lk = static function (string $t, string $al, string $pk, string $dsc, string $fk) use ($existe, $col): array {
                if (!$existe($t) || !$col('nc_indicacao_ocorrencia', $fk)) return ['NULL', ''];
                return [t568("TRIM(REPLACE(REPLACE($al.`$dsc`, CHAR(13), ''), CHAR(10), ''))"), " LEFT JOIN `$t` $al ON $al.`$pk` = o.`$fk`"];
            };
            [$tdD, $tdJ] = $lk('nc_tipodedocumento', 'td', 'codtipodedocumento', 'dsctipodedocumento', 'codtipodedocumento');
            [$ucD, $ucJ] = $lk('nc_unidadesdocliente', 'uc', 'codunidade', 'dscunidade', 'codunidade_cliente');
            [$tlD, $tlJ] = $lk('nc_tamanho_da_lata', 'tl', 'codtamanhodalata', 'dsctamanhodalata', 'codtamanhodalata');
            [$ttD, $ttJ] = $lk('nc_tipo_de_tampa', 'tt', 'codtipodetampa', 'dsctipodetampa', 'codtipodetampa');
            [$trD, $trJ] = $lk('nc_tiporeclamacao', 'tr', 'codtiporeclamacao', 'dsctiporeclamacao', 'codtipodereclamacao');
            $temProd = $existe('nc_produtos') && $col('nc_indicacao_ocorrencia', 'CODIGODOPRODUTO');
            $produto = $temProd ? t568("IF(pr.dscproduto IS NULL, o.CODIGODOPRODUTO, CONCAT(o.CODIGODOPRODUTO, ' - ', TRIM(pr.dscproduto)))") : t568($oc('CODIGODOPRODUTO'));
            $views["vw_nc_ocorrencias_por_cliente$suf"] = "SELECT v.CODOCORRENCIA, v.DSCUNIDADE, v.NRANO, v.DATA_OCORRENCIA, " . t568($oc('DSCCLIENTE', 'TRIM(@)')) . ' AS DSCCLIENTE,'
                . ' v.DESCRICAO, v.ETAPA, v.NOME_GESTOR, v.NOME_RESPONSAVEL, v.NOME_EMISSOR, v.SITUACAO, v.DSCAREA, v.DSCTIPOOCORRENCIA, v.DSCORIGEMACAO,'
                . " $tdD AS DSCTIPODEDOCUMENTO, " . t568($oc('nrndocumento')) . " AS NRNDOCUMENTO, $produto AS CODIGODOPRODUTO, $ucD AS DSCUNIDADEDOCLIENTE,"
                . " $tlD AS DSCTAMANHODALATA, $ttD AS DSCTIPODETAMPA, $trD AS DSCTIPODERECLAMACAO, " . t568($oc('afetasegurancaalimentos')) . ' AS AFETASEGURANCAALIMENTOS, '
                . t568($oc('procedencia_cliente')) . ' AS PROCEDENCIA_CLIENTE, ' . $oc('QTDENVOLVIDA') . ' AS QTDENVOLVIDA, ' . $oc('QTDDEVOLVIDA') . ' AS QTDDEVOLVIDA,'
                . " v.NOME_DO_GESTOR, v.NOME_DO_RESPONSAVEL, v.PRAZO_ANALISE, v.ENCERRADO$env"
                . " FROM `$base` v JOIN nc_indicacao_ocorrencia o ON o.CODOCORRENCIA = v.CODOCORRENCIA$tdJ$ucJ$tlJ$ttJ$trJ"
                . ($temProd ? ' LEFT JOIN nc_produtos pr ON ' . t568('CAST(pr.codproduto AS CHAR)') . ' = ' . t568('TRIM(o.CODIGODOPRODUTO)') : '')
                . ' WHERE v.CODTIPONAOCONFORMIDADE = 2';
        }
        foreach ($views as $nome => $sel) {
            if ($simular) {
                $t = hrtime(true); $n = (int)$q("SELECT COUNT(*) n FROM ($sel) z")[0]['n']; $ms = (int)round((hrtime(true) - $t) / 1e6);
                $e['views'][$nome] = "$n linhas (contagem {$ms} ms); será criada";
                continue;
            }
            $p->exec("CREATE OR REPLACE VIEW `$nome` AS $sel");
            $t = hrtime(true); $n = (int)$q("SELECT COUNT(*) n FROM `$nome`")[0]['n']; $ms = (int)round((hrtime(true) - $t) / 1e6);
            if (str_ends_with($nome, '_envolvido')) {
                $um = $q("SELECT CODUSUARIO_ENVOLVIDO u FROM `$nome` GROUP BY CODUSUARIO_ENVOLVIDO ORDER BY COUNT(*) DESC LIMIT 1");
                $t = hrtime(true); if ($um) $q("SELECT * FROM `$nome` WHERE CODUSUARIO_ENVOLVIDO = ? ORDER BY CODOCORRENCIA DESC LIMIT 25", [(int)$um[0]['u']]); $pg = (int)round((hrtime(true) - $t) / 1e6);
            } else { $t = hrtime(true); $q("SELECT * FROM `$nome` ORDER BY CODOCORRENCIA DESC LIMIT 25"); $pg = (int)round((hrtime(true) - $t) / 1e6); }
            $e['views'][$nome] = "criada: $n linhas (contagem {$ms} ms, página {$pg} ms)";
        }

        // ---- Categorias (nc_categorias)
        if (!$existe('nc_categorias')) $e['categorias'] = 'empresa sem nc_categorias: cadastro não preparado';
        else {
            $info = [];
            $extra = (string)($q("SELECT EXTRA x FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nc_categorias' AND LOWER(COLUMN_NAME) = 'codcategoria'")[0]['x'] ?? '');
            $ai = $q("SELECT AUTO_INCREMENT a FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nc_categorias'")[0]['a'] ?? null;
            $max = (int)$q('SELECT COALESCE(MAX(CODCATEGORIA), 0) m FROM nc_categorias')[0]['m'];
            if (!str_contains(strtolower($extra), 'auto_increment')) { if (!$simular) $p->exec('ALTER TABLE `nc_categorias` MODIFY `CODCATEGORIA` INT NOT NULL AUTO_INCREMENT'); $info[] = 'chave passa a AUTO_INCREMENT'; }
            if ($max >= NaoConformidadeCadastros::FAIXA) $info[] = "ATENÇÃO: o legado já usa códigos da faixa (maior $max)";
            elseif ((int)$ai < NaoConformidadeCadastros::FAIXA) { if (!$simular) $p->exec('ALTER TABLE `nc_categorias` AUTO_INCREMENT = ' . NaoConformidadeCadastros::FAIXA); $info[] = 'novas a partir de ' . NaoConformidadeCadastros::FAIXA; }
            if (!$col('nc_categorias', 'ATIVO')) { if (!$simular) $p->exec('ALTER TABLE `nc_categorias` ADD COLUMN `ATIVO` TINYINT(1) NOT NULL DEFAULT 1'); $info[] = 'coluna Ativo'; }
            if (!$simular) {
                foreach (NaoConformidadeCadastros::ddl('categorias') as $ddl) $p->exec($ddl);
                // mensagem própria da exclusão (a categoria está em listas de distribuição, não em NCs)
                $p->exec('DROP PROCEDURE IF EXISTS `sp_nc_categorias_validar_exclusao`');
                $p->exec("CREATE PROCEDURE `sp_nc_categorias_validar_exclusao`(IN p_codigo BIGINT)\nSQL SECURITY INVOKER\nBEGIN\n  DECLARE v_qtd BIGINT DEFAULT 0;\n"
                    . '  IF p_codigo >= ' . NaoConformidadeCadastros::FAIXA . " THEN\n    SELECT COALESCE(MAX(QTD_EM_USO), 0) INTO v_qtd FROM `vw_nc_cad_categorias` WHERE `CODCATEGORIA` = p_codigo;\n"
                    . "    IF v_qtd > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Categoria em uso em listas de distribuição, não pode ser excluída.'; END IF;\n  END IF;\nEND");
                // "Fornecedores" protegida (a NC do fornecedor escolhe as listas por esse nome); o sincronismo do legado passa
                // (MESSAGE_TEXT aceita até 128 caracteres)
                $msg = 'A categoria Fornecedores não pode ser renomeada nem excluída: a NC do fornecedor depende dela.';
                $p->exec('DROP TRIGGER IF EXISTS `trg_nc_categorias_protege_alterar`');
                $p->exec("CREATE TRIGGER `trg_nc_categorias_protege_alterar` BEFORE UPDATE ON `nc_categorias` FOR EACH ROW BEGIN\n"
                    . "  IF COALESCE(@gp_sinc_legado, 0) = 0 AND LOWER(TRIM(OLD.DSCCATEGORIA)) = 'fornecedores' AND NOT (LOWER(TRIM(NEW.DSCCATEGORIA)) <=> 'fornecedores') THEN\n"
                    . "    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '$msg';\n  END IF;\nEND");
                $p->exec('DROP TRIGGER IF EXISTS `trg_nc_categorias_protege_excluir`');
                $p->exec("CREATE TRIGGER `trg_nc_categorias_protege_excluir` BEFORE DELETE ON `nc_categorias` FOR EACH ROW BEGIN\n"
                    . "  IF COALESCE(@gp_sinc_legado, 0) = 0 AND LOWER(TRIM(OLD.DSCCATEGORIA)) = 'fornecedores' THEN\n"
                    . "    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '$msg';\n  END IF;\nEND");
                $info[] = 'view, validações e proteção de "Fornecedores" criadas';
            } else $info[] = 'view, validações e proteção de "Fornecedores" serão criadas';
            $e['categorias'] = implode('; ', array_map(static fn($r) => $r['CODCATEGORIA'] . '=' . $r['DSCCATEGORIA'], $q('SELECT CODCATEGORIA, DSCCATEGORIA FROM nc_categorias ORDER BY CODCATEGORIA'))) . ' | ' . implode('; ', $info);
        }

        // ---- permissões
        $colsPerm = array_map('strtolower', MigracaoCrud::colunas($p, 'permissoes'));
        $copiar = static function (string $origem, string $destino, ?array $flags) use ($p, $colsPerm, $simular): string {
            $mo = MigracaoCrud::primeiro($p, 'menus', ['codigo' => $origem]);
            $md = MigracaoCrud::primeiro($p, 'menus', ['codigo' => $destino]);
            if (!$mo) return "empresa sem o menu $origem: nenhuma permissão dada";
            if (!$md && !$simular) return 'falha: menu não replicado';
            $feitas = [];
            foreach (MigracaoCrud::selecionar($p, 'permissoes', ['codmenu' => (int)array_change_key_case($mo)['codmenu']]) as $pe) {
                $pe = array_change_key_case($pe);
                if ((int)($pe['pode_visualizar'] ?? 0) !== 1 && (int)($pe['pode_visualizar_total'] ?? 0) !== 1) continue;
                $perfil = (string)(MigracaoCrud::primeiro($p, 'perfis', ['codperfil' => (int)$pe['codperfil']])['codigo'] ?? $pe['codperfil']);
                if ($md && MigracaoCrud::primeiro($p, 'permissoes', ['codperfil' => (int)$pe['codperfil'], 'codmenu' => (int)array_change_key_case($md)['codmenu']])) { $feitas[] = "$perfil (já tinha)"; continue; }
                $nova = ['codperfil' => (int)$pe['codperfil'], 'codmenu' => $md ? (int)array_change_key_case($md)['codmenu'] : 0];
                foreach ($colsPerm as $c) if (str_starts_with($c, 'pode_')) $nova[$c] = ($flags === null || in_array($c, $flags, true)) ? (int)($pe[$c] ?? 0) : 0;
                if (!$simular) MigracaoCrud::inserir($p, 'permissoes', $nova);
                $feitas[] = $perfil;
            }
            return ($simular ? 'serão dadas a: ' : 'dadas a: ') . implode(', ', $feitas);
        };
        $leitura = ['pode_visualizar', 'pode_visualizar_total', 'pode_exportar_excel', 'pode_gerar_pdf', 'pode_visualizar_arquivos', 'pode_baixar_arquivos'];
        foreach ([M568_FORN, M568_CLI, M568_REL] as $m) $e['permissoes'][$m] = $copiar(M568_LISTA, $m, $leitura);
        $e['permissoes'][M568_CAT] = $copiar(M568_LISTAS_DIST, M568_CAT, null);
        foreach ($e['permissoes'] as $v) if (str_starts_with($v, 'falha')) $rel['ok'] = false;

        // ---- conferência com o legado (só leitura, Crown)
        if ($banco === 'gcrown_dbp' && $existe('nc_indicacao_ocorrencia', 'green_crown')) {
            $lg = [];
            try {
                $vd = $q("SELECT TABLE_NAME t, VIEW_DEFINITION d FROM information_schema.VIEWS WHERE TABLE_SCHEMA = 'green_crown' AND LOWER(TABLE_NAME) = 'view_nc_indicacao_ocorrencia_clientes'");
                if ($vd) {
                    $lg['view_relatorio_clientes'] = mb_substr(preg_replace('/`green_crown`\./', '', (string)$vd[0]['d']), 0, 5000);
                    $lg['view_relatorio_clientes_linhas'] = (int)$q("SELECT COUNT(*) n FROM green_crown.`{$vd[0]['t']}`")[0]['n'];
                } else $lg['view_relatorio_clientes'] = 'não encontrada';
                $lg['funcoes'] = array_map(static fn($r) => $r['n'] . ': ' . mb_substr(preg_replace('/\s+/', ' ', (string)$r['d']), 0, 1200),
                    $q("SELECT ROUTINE_NAME n, ROUTINE_DEFINITION d FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = 'green_crown' AND ROUTINE_NAME IN ('getNCPrazo', 'getNCDtaPlano', 'getStatusPlanoAcaoNC')"));
                try {
                    $cmp = $q("SELECT v.CODOCORRENCIA c, v.PRAZO_ANALISE p, v.DATA_RESPOSTA_FORNECEDOR d, IF(green_crown.getNCPrazo(v.CODOCORRENCIA) IS NULL, 'Não definido', CAST(green_crown.getNCPrazo(v.CODOCORRENCIA) * -1 AS CHAR)) lp,"
                        . " DATE_FORMAT(green_crown.getNCDtaPlano(v.CODOCORRENCIA), '%d/%m/%Y') ld FROM vw_nc_ocorrencias_por_fornecedor v WHERE v.CODOCORRENCIA < 50001 ORDER BY v.CODOCORRENCIA DESC LIMIT 300");
                    $dif = array_filter($cmp, static fn($r) => (string)$r['p'] !== (string)$r['lp'] || (string)$r['d'] !== (string)$r['ld']);
                    $lg['prazo_resposta_comparadas'] = count($cmp);
                    $lg['prazo_resposta_diferentes'] = count($dif);
                    $lg['prazo_resposta_dif_amostra'] = array_map(static fn($r) => "NC {$r['c']}: aqui {$r['p']} / {$r['d']} — legado {$r['lp']} / {$r['ld']}", array_slice(array_values($dif), 0, 10));
                } catch (Throwable $x) { $lg['prazo_resposta_comparacao'] = 'falha: ' . $x->getMessage(); }
                $lg['tipo2_legado'] = (int)$q('SELECT COUNT(*) n FROM green_crown.nc_indicacao_ocorrencia WHERE CODTIPONAOCONFORMIDADE = 2')[0]['n'];
                $lg['tipo1_com_fornecedor_legado'] = (int)$q('SELECT COUNT(*) n FROM green_crown.nc_indicacao_ocorrencia WHERE CODTIPONAOCONFORMIDADE = 1 AND COALESCE(codfornecedor, 0) > 0')[0]['n'];
                // vínculos lista × categoria do legado que faltam aqui: a lista existe no greenportal? o código do vínculo já existe com outro valor?
                $falt = $q('SELECT l.CODLISTACATEGORIA k, l.CODLISTA lista, l.CODCATEGORIA c, EXISTS (SELECT 1 FROM nc_listadistribuicao d WHERE d.CODLISTA = l.CODLISTA) lista_aqui, EXISTS (SELECT 1 FROM green_crown.nc_listadistribuicao d2 WHERE d2.CODLISTA = l.CODLISTA) lista_no_legado,'
                    . ' (SELECT CONCAT(g.CODLISTA, \'/\', g.CODCATEGORIA) FROM nc_listadistribuicaoxcategoria g WHERE g.CODLISTACATEGORIA = l.CODLISTACATEGORIA) mesmo_codigo_aqui'
                    . ' FROM green_crown.nc_listadistribuicaoxcategoria l WHERE NOT EXISTS (SELECT 1 FROM nc_listadistribuicaoxcategoria g WHERE g.CODLISTA = l.CODLISTA AND g.CODCATEGORIA = l.CODCATEGORIA)');
                $lg['categoria_vinculos_faltando'] = count($falt);
                $lg['faltando_lista_nao_existe_aqui'] = count(array_filter($falt, static fn($r) => !(int)$r['lista_aqui']));
                $lg['faltando_lista_nao_existe_nem_no_legado'] = count(array_filter($falt, static fn($r) => !(int)$r['lista_no_legado']));
                $lg['faltando_codigo_ocupado_aqui'] = count(array_filter($falt, static fn($r) => $r['mesmo_codigo_aqui'] !== null));
                $lg['faltando_amostra'] = array_map(static fn($r) => "vinculo {$r['k']}: lista {$r['lista']} categoria {$r['c']}" . ((int)$r['lista_aqui'] ? '' : ' (lista não existe aqui)') . ($r['mesmo_codigo_aqui'] !== null ? " (código aqui = {$r['mesmo_codigo_aqui']})" : ''), array_slice($falt, 0, 25));
                $lg['legado_codlista_estourado'] = (int)$q('SELECT COUNT(*) n FROM green_crown.nc_listadistribuicaoxcategoria WHERE CODLISTA = 2147483647')[0]['n'];
            } catch (Throwable $x) { $lg['falha'] = $x->getMessage(); }
            $e['legado'] = $lg;
        }
    } catch (Throwable $x) { $rel['ok'] = false; $e['falha'] = $x->getMessage(); }
    $rel['empresas'][$banco] = $e;
}

// ---------------------------------------------------------------- ajuda (universal)
$comum = [
    'pt' => '<p>Abre já com todas as ocorrências (no sistema anterior era preciso escolher primeiro na caixa do topo). Filtre pelas colunas; a escolha fica guardada para a próxima vez.</p>'
        . '<p>Dê dois cliques numa linha para abrir a não conformidade. A seta ▸ à esquerda mostra os anexos e as ligações da NC; o botão de PDF gera o relatório da ocorrência e o de exportar gera o Excel do que está filtrado.</p>'
        . '<p>Quem tem "visualizar total" nesta transação vê todas as ocorrências; os outros perfis veem só as ocorrências em que estão envolvidos (emitente, gestor, responsável ou responsável por ação), como na Lista geral.</p>',
    'en' => '<p>Opens with all occurrences already loaded (in the previous system you had to pick from the box at the top first). Filter by the columns; your choice is kept for next time.</p>'
        . '<p>Double-click a row to open the nonconformity. The ▸ arrow on the left shows the NC attachments and links; the PDF button generates the occurrence report and the export button generates the Excel file of what is filtered.</p>'
        . '<p>Profiles with "view all" in this transaction see every occurrence; other profiles see only the occurrences they are involved in (issuer, manager, responsible or action owner), as in the General list.</p>',
    'es' => '<p>Abre ya con todas las ocurrencias (en el sistema anterior había que elegir primero en el cuadro superior). Filtre por las columnas; la elección queda guardada para la próxima vez.</p>'
        . '<p>Haga doble clic en una fila para abrir la no conformidad. La flecha ▸ a la izquierda muestra los anexos y vínculos de la NC; el botón de PDF genera el informe de la ocurrencia y el de exportar genera el Excel de lo filtrado.</p>'
        . '<p>Quien tiene "visualizar total" en esta transacción ve todas las ocurrencias; los demás perfiles ven solo las ocurrencias en las que participan (emisor, gestor, responsable o responsable de acción), como en la Lista general.</p>',
];
$AJ = [
    'naoconformidades_ocorrenciasporfornecedor' => [
        ['pt' => 'Ocorrencias por fornecedor', 'en' => 'Occurrences by supplier', 'es' => 'Ocurrencias por proveedor'],
        ['pt' => '<p>Lista as não conformidades <b>do fornecedor</b>, com as mesmas colunas do sistema anterior: fornecedor, lista de distribuição, dados complementares, ação imediata, data de conhecimento do fornecedor, data de resposta do fornecedor (a primeira ação do plano de ação), prazo em dias (quantos dias o fornecedor levou para responder) e se o plano de ação está encerrado. Para ver um fornecedor, filtre a coluna Fornecedor.</p>',
         'en' => '<p>Lists the <b>supplier</b> nonconformities, with the same columns as the previous system: supplier, distribution list, additional data, immediate action, the date the supplier became aware, the supplier response date (the first action of the action plan), the deadline in days (how many days the supplier took to answer), and whether the action plan is closed. To see one supplier, filter the Supplier column.</p>',
         'es' => '<p>Lista las no conformidades <b>del proveedor</b>, con las mismas columnas del sistema anterior: proveedor, lista de distribución, datos complementarios, acción inmediata, fecha de conocimiento del proveedor, fecha de respuesta del proveedor (la primera acción del plan de acción), plazo en días (cuántos días tardó el proveedor en responder) y si el plan de acción está cerrado. Para ver un proveedor, filtre la columna Proveedor.</p>']],
    'naoconformidades_ocorrenciasporcliente' => [
        ['pt' => 'Ocorrencias por cliente', 'en' => 'Incidents by client', 'es' => 'Ocurrencias por cliente'],
        ['pt' => '<p>Lista as não conformidades <b>do cliente</b>, com as mesmas colunas do sistema anterior: cliente, tipo e número do documento, produto, unidade do cliente, tamanho da lata, tipo de tampa, tipo de reclamação, se afeta a segurança de alimentos, procedência e as quantidades envolvida e devolvida. Para ver um cliente, filtre a coluna Cliente.</p>',
         'en' => '<p>Lists the <b>customer</b> nonconformities, with the same columns as the previous system: customer, document type and number, product, customer site, can size, lid type, complaint type, whether it affects food safety, origin and the quantities involved and returned. To see one customer, filter the Customer column.</p>',
         'es' => '<p>Lista las no conformidades <b>del cliente</b>, con las mismas columnas del sistema anterior: cliente, tipo y número del documento, producto, unidad del cliente, tamaño de lata, tipo de tapa, tipo de reclamo, si afecta la seguridad alimentaria, procedencia y las cantidades involucrada y devuelta. Para ver un cliente, filtre la columna Cliente.</p>']],
    'naoconformidades_relatorioclientes' => [
        ['pt' => 'Relatorio de Não conformidades Clientes', 'en' => 'Customer Non-compliance Report', 'es' => 'Informe de No conformidades de Clientes'],
        ['pt' => '<p>Relatório das não conformidades <b>do cliente</b> com as mesmas colunas do sistema anterior (NR/ANO, etapa, unidade, gestor, data, tipo e número do documento, cliente, unidade do cliente, tipo de reclamação, segurança de alimentos, procedência, descrição e origem). Fica na pasta Clientes não conformidades.</p>',
         'en' => '<p>Report of the <b>customer</b> nonconformities with the same columns as the previous system (NR/YEAR, stage, unit, manager, date, document type and number, customer, customer site, complaint type, food safety, origin, description and occurrence origin). It is in the Customer nonconformities folder.</p>',
         'es' => '<p>Informe de las no conformidades <b>del cliente</b> con las mismas columnas del sistema anterior (NR/AÑO, etapa, unidad, gestor, fecha, tipo y número del documento, cliente, unidad del cliente, tipo de reclamo, seguridad alimentaria, procedencia, descripción y origen). Está en la carpeta No conformidades de clientes.</p>']],
    'naoconformidades_cadcategorias' => [
        ['pt' => 'Categorias', 'en' => 'Categories', 'es' => 'Categorías'],
        ['pt' => '<p>Cadastro das categorias das listas de distribuição (em Listas de distribuição, cada lista é marcada com as suas categorias). Na NC do fornecedor só aparecem as listas da categoria <b>Fornecedores</b>; nos outros tipos, as que não são dessa categoria. Por isso a categoria Fornecedores não pode ser renomeada nem excluída.</p>'
            . '<p>As categorias do sistema anterior ficam só para consulta até a virada (pode só ativar ou desativar). As novas incluídas aqui podem ser alteradas e, se não estiverem em nenhuma lista, excluídas. A coluna Em uso mostra em quantas listas a categoria está. O botão Salvar confirma com a mensagem "Salvo com sucesso".</p>',
         'en' => '<p>Register of the distribution list categories (in Distribution lists, each list is marked with its categories). In a supplier NC only the lists of the <b>Fornecedores</b> (Suppliers) category are offered; in the other types, the lists that are not in it. That is why the Fornecedores category cannot be renamed or deleted.</p>'
            . '<p>Categories from the previous system are read-only until the switch-over (you can only activate or deactivate them). New ones added here can be changed and, if they are not in any list, deleted. The In use column shows in how many lists the category is. The Save button confirms with the message "Saved successfully".</p>',
         'es' => '<p>Registro de las categorías de las listas de distribución (en Listas de distribución, cada lista se marca con sus categorías). En la NC del proveedor solo aparecen las listas de la categoría <b>Fornecedores</b> (Proveedores); en los demás tipos, las que no son de esa categoría. Por eso la categoría Fornecedores no puede renombrarse ni eliminarse.</p>'
            . '<p>Las categorías del sistema anterior quedan solo para consulta hasta el cambio (solo se pueden activar o desactivar). Las nuevas incluidas aquí pueden modificarse y, si no están en ninguna lista, eliminarse. La columna En uso muestra en cuántas listas está la categoría. El botón Guardar confirma con el mensaje "Guardado con éxito".</p>']],
];
try {
    $u = $cat->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    foreach ($AJ as $tr => [$TIT, $H]) {
        if ($tr !== 'naoconformidades_cadcategorias') foreach (['pt', 'en', 'es'] as $lg) $H[$lg] .= $comum[$lg];
        $x = null;
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) $x = $l; }
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            if ((string)($x['texto_' . $lg] ?? '') !== $H[$lg]) $d['texto_' . $lg] = $H[$lg];
            if ((string)($x['titulo_' . $lg] ?? '') !== $TIT[$lg]) $d['titulo_' . $lg] = $TIT[$lg];
        }
        if (!$x) { $rel['ajuda'][$tr] = $simular ? 'será incluída' : 'incluída'; if (!$simular) MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'ativo' => 1] + $d); }
        else { $rel['ajuda'][$tr] = $d ? ($simular ? 'será atualizada' : 'atualizada') : 'já atualizada'; if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d + ['ativo' => 1]); }
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
