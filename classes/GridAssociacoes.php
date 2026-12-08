<?php
declare(strict_types=1);

require_once __DIR__ . '/IdiomaService.php';
require_once __DIR__ . '/HomologacaoFornecedorAcesso.php';

/**
 * Associações nos grids (05/12/2026) — a seta à esquerda de cada linha que abre tudo o que está ligado ao registro, como
 * na Pesquisa de documentos (assets/js/grid-associacoes.js, dados de api/busca_documentos.php por grupo).
 *
 * Todos os grids ganham a seta automaticamente quando têm uma coluna que é chave de um negócio da Pesquisa:
 *  - chave primária do grid = chave do negócio  → o próprio registro (ex.: Licenças, Controles, Treinamentos)
 *  - outras colunas com chave de negócio         → "extras", cada um com sua seta (ex.: a licença da condicionante,
 *                                                   o fornecedor do funcionário)
 * Configuração explícita: cfg 'associacoes' => ['tipo', 'campo', 'extras' => [['tipo', 'campo', 'rotulo', 'nome_campo']]];
 * 'associacoes' => false desliga. O fornecedor externo não vê a seta.
 */
final class GridAssociacoes
{
    /** coluna (chave do negócio) => grupo da Pesquisa de documentos */
    public const CHAVES = [
        'CODLICENCA' => 'licencas',
        'CODDOCUMENTO' => 'controles',
        'CODLEGISLACAXEMPRESA' => 'requisitos',
        'CODTREINAMENTO' => 'treinamentos',
        'CODINFRAESTRUTURA' => 'infraestrutura',
        'CODFORNECEDOR' => 'fornecedor',
        'CODFUNCIONARIO' => 'funcionario',
    ];

    /** colunas onde o nome do negócio ligado costuma estar na mesma linha (a 1ª que existir; a própria chave se for lista) */
    private const NOMES = [
        'licencas' => ['DSCLICENCA', 'LICENCA'], 'controles' => ['TITULO', 'DSCDOCUMENTO'], 'requisitos' => ['DSCASSUNTO'],
        'treinamentos' => ['DSCTREINAMENTO', 'TREINAMENTO'], 'infraestrutura' => ['DSCINFRAESTRUTURA', 'INFRAESTRUTURA'],
        'fornecedor' => ['RAZAOSOCIAL', 'FORNECEDOR', 'NOMEFORNECEDOR'], 'funcionario' => ['FUNCIONARIO', 'NOMEFUNCIONARIO'],
    ];

    /** Configuração da seta para um grid (explícita ou automática); null = sem seta. */
    public static function configuracao(array $campos, string $primaria, mixed $explicita = null): ?array
    {
        if ($explicita === false) return null;
        if (is_array($explicita) && (!empty($explicita['tipo']) || !empty($explicita['extras']))) return $explicita;
        $cfg = ['tipo' => '', 'campo' => '', 'extras' => []];
        $p = strtoupper($primaria);
        if (isset(self::CHAVES[$p])) { $cfg['tipo'] = self::CHAVES[$p]; $cfg['campo'] = $primaria; }
        foreach (array_keys($campos) as $campo) {
            $c = strtoupper((string)$campo);
            if ($c === $p || !isset(self::CHAVES[$c]) || !empty($campos[$campo]['virtual'])) continue;
            if (self::CHAVES[$c] === $cfg['tipo']) continue;
            $nomes = [(string)$campo];
            foreach (self::NOMES[self::CHAVES[$c]] ?? [] as $n) if (isset($campos[$n])) $nomes[] = $n;
            $cfg['extras'][] = ['tipo' => self::CHAVES[$c], 'campo' => (string)$campo, 'nome_campo' => implode(',', $nomes)];
        }
        return ($cfg['tipo'] !== '' || $cfg['extras']) ? $cfg : null;
    }

    /** Atributo data-grid-assoc da tabela ('' quando não há seta). */
    public static function atributo(?array $assoc, string $primaria, string $menu): string
    {
        if (!$assoc) return '';
        if (HomologacaoFornecedorAcesso::externo()) return '';
        $idioma = in_array((string)($_SESSION['idioma'] ?? 'pt'), ['pt', 'en', 'es'], true) ? (string)$_SESSION['idioma'] : 'pt';
        $tr = static fn($v): string => is_array($v) ? (string)($v[$idioma] ?? $v['pt'] ?? reset($v) ?? '') : (string)$v;
        $textos = self::textos();
        $cfg = [
            'tipo' => (string)($assoc['tipo'] ?? ''), 'campo' => (string)($assoc['campo'] ?? ''), 'primario' => $primaria, 'menu' => $menu,
            'endpoint' => (string)($assoc['endpoint'] ?? ''),   // 06/12/2026: fonte própria (ex.: NC); vazio = Pesquisa de documentos
            // 08/12/2026: popup = a seta abre uma tela com todos os relacionamentos ({url, campos:[[param, coluna]], titulo_campo});
            // contagem = {url, campos}: a seta só aparece nas linhas com algo relacionado
            'popup' => $assoc['popup'] ?? null, 'contagem' => $assoc['contagem'] ?? null,
            'extras' => array_values(array_map(static fn($x) => [
                'tipo' => (string)$x['tipo'], 'campo' => (string)$x['campo'],
                'rotulo' => ($x['rotulo'] ?? '') !== '' ? $tr($x['rotulo']) : (string)($textos['tipo.' . $x['tipo']] ?? $x['tipo']),
                'nome_campo' => (string)($x['nome_campo'] ?? ''),
            ], (array)($assoc['extras'] ?? []))),
            'textos' => $textos,
        ];
        return ' data-grid-assoc="' . htmlspecialchars((string)json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') . '"';
    }

    public static function assets(): string
    {
        return '<link href="../assets/css/grid-associacoes.css?v=2" rel="stylesheet"><script src="../assets/js/grid-associacoes.js?v=10"></script>';
    }

    private static function textos(): array
    {
        $g = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('comum.associacoes.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
        return [
            'ver' => $g('ver', 'Ver o que está relacionado a este registro', 'See what is related to this record', 'Ver lo relacionado con este registro'),
            'relacionados' => $g('relacionados', 'Relacionamentos do requisito', 'Requirement relationships', 'Relaciones del requisito'),
            'expandir_todos' => $g('expandir_todos', 'Expandir / recolher todos da página', 'Expand / collapse all on the page', 'Expandir / contraer todos de la página'),
            'carregando' => $g('carregando', 'Carregando...', 'Loading...', 'Cargando...'),
            'vazio' => $g('vazio', 'Nada relacionado a este registro que o seu perfil possa ver.', 'Nothing related to this record that your profile can see.', 'Nada relacionado con este registro que su perfil pueda ver.'),
            'erro' => $g('erro', 'Não foi possível carregar agora.', 'Could not load right now.', 'No fue posible cargar ahora.'),
            'docs_treinamentos' => $g('docs_treinamentos', 'Documentos e treinamentos', 'Documents and training', 'Documentos y capacitaciones'),
            'itens' => $g('itens', 'Registros e arquivos', 'Records and files', 'Registros y archivos'),
            'mais' => $g('mais', 'Mais {n} — ver tudo na Pesquisa de documentos', '{n} more — see all in Document search', '{n} más — ver todo en la Búsqueda de documentos'),
            'pesquisa' => $g('pesquisa', 'Pesquisa de documentos', 'Document search', 'Búsqueda de documentos'),
            'acoes' => $g('acoes', 'Ações', 'Actions', 'Acciones'), 'arquivos' => $g('arquivos', 'Arquivos', 'Files', 'Archivos'),
            'm_abrir' => $g('m_abrir', 'Abrir', 'Open', 'Abrir'), 'm_visualizar' => $g('m_visualizar', 'Visualizar', 'View', 'Visualizar'),
            'm_arquivos' => $g('m_arquivos', 'Arquivos do registro', 'Record files', 'Archivos del registro'), 'm_download' => $g('m_download', 'Download', 'Download', 'Descargar'),
            'm_link' => $g('m_link', 'Copiar link', 'Copy link', 'Copiar enlace'),
            'c_nome' => $g('c_nome', 'Nome', 'Name', 'Nombre'), 'c_titulo' => $g('c_titulo', 'Título', 'Title', 'Título'), 'c_tipo' => $g('c_tipo', 'Tipo', 'Type', 'Tipo'),
            'c_situacao' => $g('c_situacao', 'Situação', 'Status', 'Situación'), 'c_unidade' => $g('c_unidade', 'Unidade', 'Unit', 'Unidad'),
            'c_responsavel' => $g('c_responsavel', 'Responsável', 'Owner', 'Responsable'), 'c_validade' => $g('c_validade', 'Validade', 'Valid until', 'Validez'),
            'c_modificado' => $g('c_modificado', 'Modificado', 'Modified', 'Modificado'),
            'tipo.licencas' => $g('tipo_licencas', 'Licença', 'License', 'Licencia'), 'tipo.controles' => $g('tipo_controles', 'Controle de documento', 'Document control', 'Control de documento'),
            'tipo.requisitos' => $g('tipo_requisitos', 'Requisito legal', 'Legal requirement', 'Requisito legal'), 'tipo.treinamentos' => $g('tipo_treinamentos', 'Treinamento', 'Training', 'Capacitación'),
            'tipo.infraestrutura' => $g('tipo_infraestrutura', 'Infraestrutura', 'Infrastructure', 'Infraestructura'), 'tipo.fornecedor' => $g('tipo_fornecedor', 'Fornecedor', 'Supplier', 'Proveedor'),
            'tipo.funcionario' => $g('tipo_funcionario', 'Funcionário', 'Employee', 'Empleado'), 'tipo.fornecedorcriterios' => $g('tipo_fornecedorcriterios', 'Documento de fornecedor', 'Supplier document', 'Documento de proveedor'),
            'tipo.funcionariocriterios' => $g('tipo_funcionariocriterios', 'Documento de funcionário', 'Employee document', 'Documento de empleado'),
            'tipo.funcionariotreinamentos' => $g('tipo_funcionariotreinamentos', 'Treinamento de funcionário', 'Employee training', 'Capacitación de empleado'),
            'tipo.naoconformidade' => $g('tipo_naoconformidade', 'Não conformidade', 'Nonconformity', 'No conformidad'),
            'tipo.ncocorrencia' => $g('tipo_ncocorrencia', 'Ocorrência', 'Occurrence', 'Ocurrencia'), 'tipo.ncanalise' => $g('tipo_ncanalise', 'Análise', 'Analysis', 'Análisis'),
            'tipo.ncplano' => $g('tipo_ncplano', 'Plano de ação', 'Action plan', 'Plan de acción'),
        ];
    }
}
