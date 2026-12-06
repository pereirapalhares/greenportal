<?php
declare(strict_types=1);

/**
 * 06/12/2026: página de consulta "Responsabilidades do registro" no grid padrão do portal (grid local: barra de ícones + Ajuda,
 * Buscar no grid, filtro e ordenação por coluna, paginação), em PT/EN/ES. Usada pelas telas *_responsabilidades.php
 * (licença, requisito, treinamento, infraestrutura, monitoramento, fornecedor, funcionário).
 *   greenPortalRespConsulta([
 *     'titulo' => '...', 'contexto' => 'Licença 12 — LO 123', 'linhas' => $rows (vw_responsabilidade_*),
 *     'padrao' => 'Responsável pela licença' (finalidade quando a linha não tem TIPO_NOME), 'manter_url' => 'x_edicao.php?...' (opcional),
 *     'aviso' => 'O registro não foi localizado.' (opcional: no lugar do grid), 'entidade' => true (coluna Entidade), 'nota' => '...',
 *     'transaction' => 'LICENCAS',
 *   ]);
 */
require_once __DIR__ . '/grid_local.php';
require_once dirname(__DIR__) . '/classes/IdiomaService.php';

if (!function_exists('greenPortalRespConsulta')) {
    function greenPortalRespConsulta(array $c): void
    {
        $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $t = static fn(string $k, string $pt, string $en, string $es): string => IdiomaService::t('responsabilidades.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
        $idioma = IdiomaService::idioma();
        $data = static fn(?string $d): string => ($d && ($x = strtotime($d))) ? date($idioma === 'en' ? 'm/d/Y' : 'd/m/Y', $x) : '';
        $sit = ['ATIVA' => $t('sit.ativa', 'Ativa', 'Active', 'Activa'), 'INATIVA' => $t('sit.inativa', 'Inativa', 'Inactive', 'Inactiva'),
            'FUTURA' => $t('sit.futura', 'Futura', 'Future', 'Futura'), 'EXPIRADA' => $t('sit.expirada', 'Expirada', 'Expired', 'Expirada'),
            'VENCIDA' => $t('sit.vencida', 'Vencida', 'Expired', 'Vencida'), 'SUBSTITUIDA' => $t('sit.substituida', 'Substituída', 'Replaced', 'Sustituida')];
        $linhas = (array)($c['linhas'] ?? []);
        $comEntidade = !empty($c['entidade']);
        $rows = [];
        foreach ($linhas as $r) {
            $s = (string)($r['SITUACAO'] ?? '');
            $de = $data($r['VALIDO_DE'] ?? null); $ate = $data($r['VALIDO_ATE'] ?? null);
            $val = $de . ($ate !== '' ? ' ' . $t('a', 'a', 'to', 'a') . ' ' . $ate : ' ' . $t('em_diante', 'em diante', 'onward', 'en adelante'));
            $resp = (string)($r['RESPONSAVEL_EXIBICAO'] ?? '');
            $nGrupo = trim((string)($r['USUARIOS_ATIVOS_GRUPO'] ?? ''));
            $grupo = $nGrupo !== '' && ctype_digit($nGrupo) ? str_replace('{n}', $nGrupo, $t('usuarios_ativos', '{n} usuário(s) ativo(s)', '{n} active user(s)', '{n} usuario(s) activo(s)')) : $nGrupo;
            $cells = [
                'FINALIDADE' => ['text' => (string)(($r['TIPO_NOME'] ?? '') ?: (($r['CATEGORIA_NOME'] ?? '') ?: ($c['padrao'] ?? '')))],
                'RESPONSAVEL' => ['text' => $resp . ($grupo !== '' ? ' ' . $grupo : ''), 'html' => $e($resp) . ($grupo !== '' ? '<div class="small text-muted">' . $e($grupo) . '</div>' : '')],
                'DESTINO' => ['text' => (string)($r['TIPO_DESTINO'] ?? '') === 'GRUPO' ? $t('destino.grupo', 'Grupo', 'Group', 'Grupo') : $t('destino.usuario', 'Usuário', 'User', 'Usuario')],
                'ORIGEM' => ['text' => (string)($r['ORIGEM'] ?? '')],
            ];
            if ($comEntidade) $cells['ENTIDADE'] = ['text' => (string)($r['ENTIDADE'] ?? '')];
            $cells['SITUACAO'] = ['text' => $sit[$s] ?? $s, 'html' => '<span class="badge ' . ($s === 'ATIVA' ? 'text-bg-success' : 'text-bg-secondary') . '">' . $e($sit[$s] ?? $s) . '</span>'];
            $cells['VALIDADE'] = ['text' => $val, 'sort' => (string)($r['VALIDO_DE'] ?? '')];
            $rows[] = ['cells' => $cells, 'attrs' => 'data-testid="responsibility-consulta-row" data-situacao="' . $e($s) . '"'];
        }
        $cols = [
            'FINALIDADE' => ['label' => $t('col.finalidade', 'Finalidade', 'Purpose', 'Finalidad'), 'filter' => 'select'],
            'RESPONSAVEL' => ['label' => $t('col.responsavel', 'Responsável', 'Owner', 'Responsable')],
            'DESTINO' => ['label' => $t('col.destino', 'Destino', 'Assignee type', 'Destino'), 'filter' => 'select', 'width' => '100px'],
            'ORIGEM' => ['label' => $t('col.origem', 'Origem', 'Origin', 'Origen'), 'filter' => 'select', 'width' => '120px'],
        ];
        if ($comEntidade) $cols['ENTIDADE'] = ['label' => $t('col.entidade', 'Entidade', 'Entity', 'Entidad'), 'filter' => 'select'];
        $cols['SITUACAO'] = ['label' => $t('col.situacao', 'Situação', 'Status', 'Situación'), 'filter' => 'select', 'width' => '110px'];
        $cols['VALIDADE'] = ['label' => $t('col.validade', 'Validade', 'Validity', 'Validez'), 'filter' => 'none', 'width' => '170px'];
        $extras = '';
        if (!empty($c['manter_url'])) {
            $rot = $t('botao.manter', 'Manter', 'Edit', 'Mantener');
            $extras = '<button type="button" class="btn btn-sm btn-outline-primary grid-crud-button" data-testid="toggle-manter" onclick="window.location.href=' . $e(json_encode((string)$c['manter_url'])) . '" title="' . $e($rot) . '" aria-label="' . $e($rot) . '"><i class="bi bi-pencil-square"></i></button>';
        }
        $titulo = (string)($c['titulo'] ?? $t('titulo', 'Responsabilidades', 'Responsibilities', 'Responsabilidades'));
        echo '<!doctype html><html lang="' . ($idioma === 'pt' ? 'pt-BR' : $e($idioma)) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $e($titulo) . '</title>'
            . '<link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css?v=2"><link rel="stylesheet" href="../assets/vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=2">';
        greenPortalGridLocalHead();
        echo '<style>.rc{display:flex;flex-direction:column;height:100vh;padding:8px 12px;box-sizing:border-box}.rc .grid-local-fragment{flex:1 1 auto;min-height:0;padding:0;background:transparent}</style></head>'
            . '<body data-transacao="' . $e($c['transaction'] ?? '') . '"><main class="rc">'
            . '<div class="d-flex align-items-center gap-2 mb-1"><div class="text-muted small me-auto"><strong>' . $e($titulo) . '</strong>' . (($c['contexto'] ?? '') !== '' ? ' — ' . $e($c['contexto']) : '') . '</div>'
            . '<span class="badge text-bg-secondary">' . $e($t('modo.consulta', 'Consulta', 'View only', 'Consulta')) . '</span></div>';
        if (($c['aviso'] ?? '') !== '') echo '<div class="alert alert-warning py-2">' . $e($c['aviso']) . '</div>';
        else greenPortalGridLocal([
            'transaction' => (string)($c['transaction'] ?? ''), 'fragment_class' => 'rc-grid', 'id' => 'responsabilidadesGrid',
            'columns' => $cols, 'rows' => $rows, 'buttons' => ['columns' => true], 'extras' => $extras, 'default_sort' => ['SITUACAO', 'asc'],
            'empty' => (string)($c['vazio'] ?? $t('vazio', 'Não há responsabilidades cadastradas para este registro.', 'There are no responsibilities registered for this record.', 'No hay responsabilidades registradas para este registro.')),
        ]);
        if (($c['nota'] ?? '') !== '') echo '<div class="small text-muted mt-1">' . $e($c['nota']) . '</div>';
        echo '</main>';
        greenPortalGridLocalScripts();
        echo '</body></html>';
    }
}
