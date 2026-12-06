<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/IdiomaService.php';
require_once __DIR__ . '/GedTipos.php';

/**
 * Contexto do documento nas abas Comentários, Confirmações de leitura e Assinaturas da Pesquisa de documentos (06/12/2026):
 * em que cadastro da empresa logada o arquivo está — Controle de documentos (código e título), Licença, Treinamento, Infraestrutura,
 * documentos da Portaria... — e, quando é uma LEI (texto íntegro da legislação), os Requisitos legais da empresa em que ela aparece
 * (unidade e se está atendido). Lei que não está nos requisitos da empresa vem com alerta.
 * Fonte: o índice da Pesquisa de documentos (busca_indice, itens REGISTRO; requisitos pelo ref_legislacao), atualizado pelo serviço
 * da pesquisa; sem índice, o cadastro do tipo (sp_crud_select). Leitura só por sp_crud_select.
 */
final class DocumentoContexto
{
    private static array $cache = [];

    private static function x(string $k, string $pt, string $en, string $es): string
    {
        return IdiomaService::t('documento_contexto.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
    }

    private static function rotulo(string $tipo): string
    {
        return match ($tipo) {
            'controles', 'documentos' => self::x('controles', 'Controle de documentos', 'Document control', 'Control de documentos'),
            'licencas' => self::x('licencas', 'Licença', 'License', 'Licencia'),
            'legislacao', 'requisitos' => self::x('requisitos', 'Requisito legal', 'Legal requirement', 'Requisito legal'),
            'treinamentos' => self::x('treinamentos', 'Treinamento', 'Training', 'Capacitación'),
            'infraestrutura' => self::x('infraestrutura', 'Infraestrutura', 'Infrastructure', 'Infraestructura'),
            'fornecedorcriterios' => self::x('fornecedor', 'Documento de fornecedor', 'Supplier document', 'Documento de proveedor'),
            'funcionariocriterios' => self::x('funcionario', 'Documento de funcionário', 'Employee document', 'Documento de empleado'),
            'funcionariotreinamentos' => self::x('func_trein', 'Treinamento de funcionário', 'Employee training', 'Capacitación de empleado'),
            'ncocorrencia', 'naoconformidades' => self::x('nc', 'Não conformidade', 'Nonconformity', 'No conformidad'),
            default => self::x('registro', 'Registro', 'Record', 'Registro') . ' (' . $tipo . ')',
        };
    }

    private static function sel(PDO $pdo, string $tabela, array $filtros, int $limite = 200): array
    {
        $f = [];
        foreach ($filtros as $k => $v) $f[$k] = ['value' => (string)$v, 'exact' => true];
        return GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,:f,NULL,:n,0)', ['t' => $tabela, 'f' => json_encode($f ?: new stdClass(), JSON_UNESCAPED_UNICODE), 'n' => $limite]);
    }

    private static function link(?string $pagina, ?string $filtros): ?string
    {
        $pagina = trim((string)$pagina);
        if ($pagina === '') return null;
        return $pagina . '?filtros=' . rawurlencode(trim((string)$filtros) !== '' ? (string)$filtros : '{}');
    }

    private static function corta(string $s, int $n): string
    {
        $s = trim((string)preg_replace('/\s+/u', ' ', $s));
        return mb_strlen($s) > $n ? rtrim(mb_substr($s, 0, $n - 1)) . '…' : $s;
    }

    /** Contexto de um registro do GED: rotulo, texto, detalhe, abrir (tela do cadastro), alerta. */
    public static function de(PDO $pdo, string $tipo, int $valor): array
    {
        $tipo = strtolower(trim($tipo));
        if ($tipo === 'documentos') $tipo = 'controles';
        $k = spl_object_id($pdo) . ':' . $tipo . ':' . $valor;
        if (isset(self::$cache[$k])) return self::$cache[$k];
        $ctx = ['tipo' => $tipo, 'rotulo' => self::rotulo($tipo), 'texto' => '', 'detalhe' => '', 'abrir' => null, 'alerta' => false];
        try {
            if ($tipo === 'legislacao') {
                // lei: os requisitos legais da empresa logada em que ela está
                $reqs = array_values(array_filter(self::sel($pdo, 'busca_indice', ['tipo' => 'requisitos', 'item' => 'REGISTRO', 'ref_legislacao' => $valor], 300),
                    static fn($r) => (int)($r['ref_legislacao'] ?? 0) === $valor && ($r['item'] ?? '') === 'REGISTRO'));
                if ($reqs) {
                    $nomeLei = trim((string)$reqs[0]['nome']); $assunto = trim((string)($reqs[0]['titulo'] ?? ''));
                    $ctx['texto'] = self::corta($nomeLei . ($assunto !== '' && mb_strtolower($assunto) !== mb_strtolower($nomeLei) ? ' — ' . $assunto : ''), 160);
                    $unid = [];
                    foreach ($reqs as $r) { $u = trim((string)($r['unidade'] ?? '')) ?: '—'; $unid[$u] = $u . (trim((string)($r['situacao'] ?? '')) !== '' ? ' (' . self::x('atendido', 'atendido', 'met', 'atendido') . ': ' . $r['situacao'] . ')' : ''); }
                    ksort($unid);
                    $ctx['detalhe'] = self::x('requisito_em', 'Requisito legal em', 'Legal requirement at', 'Requisito legal en') . ': ' . self::corta(implode('; ', $unid), 300);
                    $ctx['abrir'] = self::link((string)$reqs[0]['pagina'], (string)($reqs[0]['filtros'] ?? ''));
                } else {
                    $lei = [];
                    try {
                        $env = GreenPortalDatabase::env();
                        foreach (GreenPortalDatabase::call(GedTipos::bancoLegislacao($env), 'CALL sp_crud_select(:t,:f,NULL,500,0)', ['t' => 'legislacao', 'f' => json_encode(['CODLEGISLACAO' => $valor])]) as $r) {
                            $r = array_change_key_case($r, CASE_UPPER);
                            if ((int)($r['CODLEGISLACAO'] ?? 0) === $valor) { $lei = $r; break; }
                        }
                    } catch (Throwable) {}
                    $nr = trim(implode('/', array_filter([trim((string)($lei['NR'] ?? '')), trim((string)($lei['ANO'] ?? ''))])));
                    $ctx['texto'] = self::corta(trim(implode(' ', array_filter([trim((string)($lei['CODIGO'] ?? '')), $nr]))) . (trim((string)($lei['DSCASSUNTO'] ?? $lei['EMENTA'] ?? '')) !== '' ? ' — ' . ($lei['DSCASSUNTO'] ?? $lei['EMENTA']) : ''), 160)
                        ?: self::x('lei', 'Legislação', 'Legislation', 'Legislación') . ' #' . $valor;
                    $ctx['detalhe'] = self::x('fora_requisitos', 'Esta lei não está nos requisitos legais da empresa.', 'This law is not among the company\'s legal requirements.', 'Esta ley no está en los requisitos legales de la empresa.');
                    $ctx['alerta'] = true;
                }
            } else {
                $regs = array_values(array_filter(self::sel($pdo, 'busca_indice', ['ged_tipo' => $tipo, 'ged_valor' => $valor, 'item' => 'REGISTRO'], 20),
                    static fn($r) => (int)($r['ged_valor'] ?? 0) === $valor && ($r['item'] ?? '') === 'REGISTRO'));
                if ($regs) {
                    $r = $regs[0];
                    $ctx['rotulo'] = self::rotulo((string)$r['tipo']);
                    $titulo = trim((string)($r['titulo'] ?? '')) ?: trim((string)($r['descricao'] ?? ''));
                    $ctx['texto'] = self::corta(trim((string)$r['nome']) . ($titulo !== '' && $titulo !== trim((string)$r['nome']) ? ' — ' . $titulo : ''), 160);
                    $partes = [];
                    if (trim((string)($r['grupo_nome'] ?? '')) !== '' && (string)$r['grupo_nome'] !== (string)$r['nome']) $partes[] = trim((string)$r['grupo_nome']);
                    if (trim((string)($r['unidade'] ?? '')) !== '') $partes[] = self::x('unidade', 'Unidade', 'Unit', 'Unidad') . ': ' . trim((string)$r['unidade']);
                    if (trim((string)($r['situacao'] ?? '')) !== '') $partes[] = trim((string)$r['situacao']);
                    $ctx['detalhe'] = self::corta(implode(' · ', $partes), 200);
                    $ctx['abrir'] = self::link((string)$r['pagina'], (string)($r['filtros'] ?? ''));
                } else {
                    // fora do índice: o cadastro do tipo
                    $cfg = GedTipos::config($tipo);
                    if ($cfg !== null) {
                        $row = array_change_key_case(GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:t,:f,NULL,1,0)', ['t' => $cfg['table'], 'f' => json_encode([$cfg['field'] => $valor])])[0] ?? [], CASE_UPPER);
                        $nome = '';
                        foreach (['NRANO', 'CODIGO', 'TITULO', 'DSCLICENCA', 'DSCTREINAMENTO', 'DSCTIPONAOCONFORMIDADE', 'DSCINFRAESTRUTURA', 'NUMERO', 'DESCRICAO', 'NOME'] as $c) if (trim((string)($row[$c] ?? '')) !== '') $nome .= ($nome !== '' ? ' — ' : '') . trim((string)$row[$c]);
                        $ctx['texto'] = self::corta($nome, 160);
                    }
                    if ($ctx['texto'] === '') $ctx['texto'] = '#' . $valor;
                }
            }
        } catch (Throwable $e) {
            error_log('DocumentoContexto ' . $tipo . ' ' . $valor . ': ' . $e->getMessage());
            if ($ctx['texto'] === '') $ctx['texto'] = '#' . $valor;
        }
        return self::$cache[$k] = $ctx;
    }

    /** Acrescenta 'contexto' a cada item (com 'tipo' e 'valor'). */
    public static function anexar(PDO $pdo, array $itens): array
    {
        foreach ($itens as &$it) {
            if (!is_array($it)) continue;
            $it['contexto'] = self::de($pdo, (string)($it['tipo'] ?? ''), (int)($it['valor'] ?? 0));
        }
        unset($it);
        return $itens;
    }
}
