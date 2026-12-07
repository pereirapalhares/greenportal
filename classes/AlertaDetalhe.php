<?php
declare(strict_types=1);

require_once __DIR__ . '/AlertaTextos.php';

/**
 * Detalhes de um alerta do sino (ícone ⓘ à direita de cada alerta, 07/12/2026).
 * Para qualquer alerta: para quem, quando, situação, de onde veio e a mensagem completa.
 * Quando o link identifica o pedido, entram os dados dele:
 * - análise de IA dos requisitos legais (ia_potenciais_resultado.php?codsolicitacao=): quem pediu, requisito, unidade, andamento e potenciais;
 * - exportação para Excel (export_status.php?codexportacaogrid=): quem pediu, tela, andamento.
 * Só o próprio dono do alerta consulta; leituras por sp_crud_select (views).
 */
final class AlertaDetalhe
{
    private string $idioma;

    public function __construct(private readonly PDO $pdo, private readonly int $codusuario, private readonly string $nomeUsuario, string $idioma = 'pt')
    {
        $this->idioma = in_array($idioma, ['pt', 'en', 'es'], true) ? $idioma : 'pt';
    }

    public function detalhar(int $codalerta): ?array
    {
        if ($codalerta <= 0) return null;
        $rows = $this->select('vw_alertas_grid', ['codusuario' => $this->codusuario, 'codalerta' => $codalerta], 1);
        $a = $rows[0] ?? null;
        if (!$a || (int)($a['codalerta'] ?? 0) !== $codalerta || (int)($a['codusuario'] ?? 0) !== $this->codusuario) return null;
        $a = AlertaTextos::linhaAlerta($a, $this->idioma);
        $link = (string)($a['link'] ?? '');
        $status = (string)($a['link_status'] ?? '');
        $itens = [];
        $secoes = [];

        $itens[] = [$this->t('para'), $this->nomeUsuario];
        $itens[] = [$this->t('criado'), $this->data((string)($a['criado_em'] ?? $a['data_criacao'] ?? ''))];
        $itens[] = [$this->t('situacao'), (int)($a['lido'] ?? 0) === 1 ? $this->t('lido') : $this->t('novo')];
        $origem = $this->origem($link !== '' ? $link : $status);
        if ($origem !== '') $itens[] = [$this->t('origem'), $origem];
        foreach (['tipo' => 'tipo', 'TIPO' => 'tipo', 'origem' => 'origem_campo', 'modulo' => 'origem_campo'] as $col => $rot) {
            if (isset($a[$col]) && is_scalar($a[$col]) && trim((string)$a[$col]) !== '' && strtoupper((string)$a[$col]) !== 'LINK') $itens[] = [$this->t($rot), (string)$a[$col]];
        }
        $itens[] = [$this->t('codigo'), '#' . $codalerta];

        $alvo = $status . ' ' . $link;
        try {
            if (preg_match('/ia_potenciais_resultado\.php\?codsolicitacao=(\d+)/', $alvo, $m)) $secoes[] = $this->iaPotenciais((int)$m[1]);
            elseif (preg_match('/codexportacaogrid=(\d+)/', $alvo, $m)) $secoes[] = $this->exportacao((int)$m[1]);
        } catch (Throwable $e) {
            error_log('[alerta detalhe] ' . $codalerta . ': ' . $e->getMessage());
        }
        $secoes = array_values(array_filter($secoes));

        return [
            'titulo' => (string)($a['titulo'] ?? ''),
            'mensagem' => (string)($a['mensagem'] ?? ''),
            'itens' => array_map(static fn(array $i): array => ['rotulo' => $i[0], 'valor' => $i[1]], $itens),
            'secoes' => $secoes,
        ];
    }

    /**
     * "Ver status" do alerta (07/12/2026): só a situação da operação pedida e o percentual. null quando o link não é de uma
     * operação conhecida (a tela usa o link antigo).
     */
    public function situacao(int $codalerta): ?array
    {
        if ($codalerta <= 0) return null;
        $a = $this->select('vw_alertas_grid', ['codusuario' => $this->codusuario, 'codalerta' => $codalerta], 1)[0] ?? null;
        if (!$a || (int)($a['codalerta'] ?? 0) !== $codalerta || (int)($a['codusuario'] ?? 0) !== $this->codusuario) return null;
        $alvo = (string)($a['link_status'] ?? '') . ' ' . (string)($a['link'] ?? '');
        $status = null; $operacao = ''; $pct = null;
        if (preg_match('/ia_potenciais_resultado\.php\?codsolicitacao=(\d+)/', $alvo, $m)) {
            try { $r = $this->select('vw_ml_potenciais_solicitacoes_grid', ['codsolicitacao' => (int)$m[1]], 1)[0] ?? null; } catch (Throwable) { $r = null; }
            if (!$r) return null;
            $status = strtoupper((string)($r['status'] ?? ''));
            $operacao = $this->t('secao_ia') . ' #' . (int)$m[1];
        } elseif (preg_match('/codexportacaogrid=(\d+)/', $alvo, $m)) {
            $r = $this->select('exportacoes_grid', ['codexportacaogrid' => (int)$m[1]], 1)[0] ?? null;
            if (!$r) return null;
            $status = strtoupper((string)($r['status'] ?? ''));
            $operacao = $this->t('secao_exportacao') . ' #' . (int)$m[1];
            foreach (['percentual', 'progresso'] as $c) if (isset($r[$c]) && is_numeric($r[$c])) $pct = (int)$r[$c];
        } else {
            return null;
        }
        $i = ['pt' => 0, 'en' => 1, 'es' => 2][$this->idioma];
        $nomes = ['PENDENTE' => ['Pendente', 'Pending', 'Pendiente'], 'ANDAMENTO' => ['Em andamento', 'In progress', 'En curso'],
            'FINALIZADA' => ['Finalizada', 'Finished', 'Finalizada'], 'ERRO' => ['Finalizada com erro', 'Finished with error', 'Finalizada con error'],
            'CANCELADA' => ['Cancelada', 'Cancelled', 'Cancelada']];
        $codigo = match (true) {
            in_array($status, ['PENDENTE', 'SOLICITADA', 'SOLICITADO'], true) => 'PENDENTE',
            in_array($status, ['PROCESSANDO', 'EXECUTANDO', 'EM_ANDAMENTO'], true) => 'ANDAMENTO',
            in_array($status, ['CONCLUIDA', 'CONCLUIDO'], true) => 'FINALIZADA',
            $status === 'ERRO' => 'ERRO',
            $status === 'CANCELADA' => 'CANCELADA',
            default => 'ANDAMENTO',
        };
        if ($codigo === 'PENDENTE') $pct = 0;
        elseif ($codigo !== 'ANDAMENTO') $pct = 100;
        else $pct = max(1, min(99, $pct ?? 50));
        return ['operacao' => $operacao, 'codigo' => $codigo, 'situacao' => $nomes[$codigo][$i], 'percentual' => $pct,
            'rotulo_situacao' => ['Situação', 'Status', 'Situación'][$i], 'rotulo_percentual' => ['Andamento', 'Progress', 'Avance'][$i]];
    }

    private function iaPotenciais(int $id): ?array
    {
        try { $r = $this->select('vw_ml_potenciais_solicitacoes', ['codsolicitacao' => $id], 1)[0] ?? null; }
        catch (Throwable) { $r = $this->select('vw_ml_potenciais_solicitacoes_grid', ['codsolicitacao' => $id], 1)[0] ?? null; }
        if (!$r) return null;
        $ctx = json_decode((string)($r['contexto_json'] ?? ''), true);
        $ctx = is_array($ctx) ? $ctx : [];
        $itens = [];
        $itens[] = [$this->t('solicitado_por'), $this->nome((int)($r['codusuario'] ?? 0))];
        $itens[] = [$this->t('pedido'), '#' . $id];
        foreach ([['CODIGO', 'lei'], ['PADRAO', 'requisito'], ['UNIDADE', 'unidade'], ['NIVEL_CONTROLE', 'nivel'], ['NIVELCONTROLE', 'nivel']] as [$k, $rot]) {
            $v = trim((string)($ctx[$k] ?? ''));
            if ($v !== '') $itens[] = [$this->t($rot), mb_strimwidth($v, 0, 220, '…', 'UTF-8')];
        }
        if (trim((string)($ctx['CODIGO'] ?? '')) === '' && !empty($ctx['CODLEGISLACAO'])) $itens[] = [$this->t('lei'), '#' . (int)$ctx['CODLEGISLACAO']];
        $itens[] = [$this->t('status'), $this->statusTexto((string)($r['status'] ?? ''))];
        $itens[] = [$this->t('solicitado_em'), $this->data((string)($r['solicitada_em'] ?? ''))];
        if (!empty($r['iniciada_em'])) $itens[] = [$this->t('iniciado_em'), $this->data((string)$r['iniciada_em'])];
        if (!empty($r['concluida_em'])) {
            $itens[] = [$this->t('concluido_em'), $this->data((string)$r['concluida_em'])];
            $s = strtotime((string)($r['solicitada_em'] ?? '')); $f = strtotime((string)$r['concluida_em']);
            if ($s && $f && $f >= $s) $itens[] = [$this->t('tempo'), $this->duracao($f - $s)];
        }
        if (strtoupper((string)($r['status'] ?? '')) === 'CONCLUIDA') {
            $pots = $this->select('vw_ml_potenciais_grid', ['codsolicitacao' => $id], 200);
            $tipos = [];
            foreach ($pots as $p) { $t = (string)($p['tipo_potencial'] ?? ''); $tipos[$t] = ($tipos[$t] ?? 0) + 1; }
            $txt = (string)count($pots);
            if ($tipos) $txt .= ' (' . implode(', ', array_map(fn($t, $n) => $n . ' ' . $this->tipoPotencial($t), array_keys($tipos), $tipos)) . ')';
            $itens[] = [$this->t('potenciais'), $txt];
        }
        if (trim((string)($r['erro'] ?? '')) !== '') $itens[] = [$this->t('erro'), mb_strimwidth((string)$r['erro'], 0, 300, '…', 'UTF-8')];
        return ['titulo' => $this->t('secao_ia'), 'itens' => array_map(static fn(array $i): array => ['rotulo' => $i[0], 'valor' => $i[1]], $itens)];
    }

    private function exportacao(int $id): ?array
    {
        $r = $this->select('exportacoes_grid', ['codexportacaogrid' => $id], 1)[0] ?? null;
        if (!$r) return null;
        $itens = [];
        if (!empty($r['codusuario'])) $itens[] = [$this->t('solicitado_por'), $this->nome((int)$r['codusuario'])];
        $itens[] = [$this->t('pedido'), '#' . $id];
        if (!empty($r['transacao'])) $itens[] = [$this->t('tela'), (string)$r['transacao']];
        if (!empty($r['status'])) $itens[] = [$this->t('status'), $this->statusTexto((string)$r['status'])];
        foreach ([['solicitado_em', 'solicitado_em'], ['iniciado_em', 'iniciado_em'], ['iniciada_em', 'iniciado_em'], ['concluido_em', 'concluido_em'], ['concluida_em', 'concluido_em']] as [$c, $rot]) {
            if (!empty($r[$c])) $itens[] = [$this->t($rot), $this->data((string)$r[$c])];
        }
        if (isset($r['total_linhas']) && is_numeric($r['total_linhas'])) $itens[] = [$this->t('linhas'), (string)(int)$r['total_linhas']];
        if (trim((string)($r['erro'] ?? '')) !== '') $itens[] = [$this->t('erro'), mb_strimwidth((string)$r['erro'], 0, 300, '…', 'UTF-8')];
        return ['titulo' => $this->t('secao_exportacao'), 'itens' => array_map(static fn(array $i): array => ['rotulo' => $i[0], 'valor' => $i[1]], $itens)];
    }

    private function nome(int $cod): string
    {
        if ($cod <= 0) return '—';
        if ($cod === $this->codusuario) return $this->nomeUsuario;
        try {
            $u = $this->select('vw_usuarios_grid', ['codusuario' => $cod], 1)[0] ?? null;
            if ($u) return trim((string)($u['nome'] ?? $u['NOME'] ?? $u['userid'] ?? '')) ?: ('#' . $cod);
        } catch (Throwable) {}
        return '#' . $cod;
    }

    private function select(string $view, array $filtros, int $limite): array
    {
        $f = [];
        foreach ($filtros as $k => $v) $f[$k] = ['value' => (string)$v, 'exact' => true];
        $s = $this->pdo->prepare('CALL sp_crud_select(:t, :f, NULL, :l, 0)');
        $s->execute(['t' => $view, 'f' => json_encode($f, JSON_UNESCAPED_UNICODE), 'l' => $limite]);
        $r = $s->fetchAll(PDO::FETCH_ASSOC);
        $s->closeCursor();
        return $r;
    }

    private function origem(string $link): string
    {
        $mapa = [
            '/ia_potenciais/' => ['Módulo Legal › Potenciais de gestão por IA', 'Legal Module › AI management potentials', 'Módulo Legal › Potenciales de gestión por IA'],
            '/export_status|exporta/' => ['Exportação para Excel', 'Excel export', 'Exportación a Excel'],
            '/naoconformidade/' => ['Não Conformidades', 'Nonconformities', 'No Conformidades'],
            '/home_plano/' => ['Home › Meu plano da semana', 'Home › My week plan', 'Inicio › Mi plan de la semana'],
            '/homologacao|fornecedor|funcionario/' => ['Homologação de Fornecedores', 'Supplier qualification', 'Homologación de proveedores'],
            '/licenc/' => ['Licenças', 'Licenses', 'Licencias'],
            '/perfil_atribuicoes/' => ['Perfil de atribuições', 'Assignment profile', 'Perfil de atribuciones'],
            '/gestao_arquivos|controle_documentos|visualizador|politica/' => ['Documentos', 'Documents', 'Documentos'],
            '/auditoria/' => ['Auditorias', 'Audits', 'Auditorías'],
            '/modulolegal|manutencaolegal|legislacao|requisito/' => ['Módulo Legal', 'Legal Module', 'Módulo Legal'],
            '/servicos|orquestrador/' => ['Serviços', 'Services', 'Servicios'],
            '/^TASK:/' => ['Tarefa', 'Task', 'Tarea'],
        ];
        $i = ['pt' => 0, 'en' => 1, 'es' => 2][$this->idioma];
        foreach ($mapa as $re => $nomes) if (preg_match($re . 'i', $link)) return $nomes[$i];
        return '';
    }

    private function statusTexto(string $s): string
    {
        $m = [
            'PENDENTE' => ['Na fila', 'Queued', 'En cola'], 'SOLICITADA' => ['Na fila', 'Queued', 'En cola'],
            'PROCESSANDO' => ['Processando', 'Processing', 'Procesando'], 'CONCLUIDA' => ['Concluída', 'Completed', 'Concluida'],
            'CONCLUIDO' => ['Concluído', 'Completed', 'Concluido'], 'ERRO' => ['Erro', 'Error', 'Error'], 'CANCELADA' => ['Cancelada', 'Cancelled', 'Cancelada'],
        ];
        $i = ['pt' => 0, 'en' => 1, 'es' => 2][$this->idioma];
        return $m[strtoupper($s)][$i] ?? $s;
    }

    private function tipoPotencial(string $t): string
    {
        $m = ['LICENCA' => ['licença', 'license', 'licencia'], 'MONITORAMENTO' => ['monitoramento', 'monitoring', 'monitoreo'], 'TREINAMENTO' => ['treinamento', 'training', 'capacitación'],
            'INFRAESTRUTURA' => ['infraestrutura', 'infrastructure', 'infraestructura'], 'CONTROLE' => ['controle', 'control', 'control'], 'INFLUENCIA' => ['influência', 'influence', 'influencia']];
        $i = ['pt' => 0, 'en' => 1, 'es' => 2][$this->idioma];
        return $m[strtoupper($t)][$i] ?? strtolower($t);
    }

    private function data(string $v): string
    {
        $ts = strtotime($v);
        return $ts ? date('d/m/Y H:i', $ts) : ($v !== '' ? $v : '—');
    }

    private function duracao(int $seg): string
    {
        if ($seg < 60) return $seg . ' s';
        if ($seg < 3600) return intdiv($seg, 60) . ' min';
        if ($seg < 86400) return intdiv($seg, 3600) . ' h ' . intdiv($seg % 3600, 60) . ' min';
        return intdiv($seg, 86400) . ' ' . ['pt' => 'dias', 'en' => 'days', 'es' => 'días'][$this->idioma];
    }

    private function t(string $k): string
    {
        $m = [
            'para' => ['Para', 'To', 'Para'], 'criado' => ['Criado em', 'Created', 'Creada en'], 'situacao' => ['Situação', 'State', 'Situación'],
            'lido' => ['Lido', 'Read', 'Leída'], 'novo' => ['Novo (não lido)', 'New (unread)', 'Nueva (no leída)'], 'origem' => ['Origem', 'Source', 'Origen'],
            'origem_campo' => ['Módulo', 'Module', 'Módulo'], 'tipo' => ['Tipo', 'Type', 'Tipo'], 'codigo' => ['Código do alerta', 'Alert code', 'Código de la alerta'],
            'solicitado_por' => ['Solicitado por', 'Requested by', 'Solicitado por'], 'pedido' => ['Pedido', 'Request', 'Solicitud'],
            'lei' => ['Legislação', 'Legislation', 'Legislación'], 'requisito' => ['Requisito', 'Requirement', 'Requisito'], 'unidade' => ['Unidade', 'Unit', 'Unidad'],
            'nivel' => ['Nível de controle', 'Control level', 'Nivel de control'], 'status' => ['Andamento', 'Status', 'Estado'],
            'solicitado_em' => ['Solicitado em', 'Requested at', 'Solicitado en'], 'iniciado_em' => ['Iniciado em', 'Started at', 'Iniciado en'],
            'concluido_em' => ['Concluído em', 'Finished at', 'Concluido en'], 'tempo' => ['Tempo total', 'Total time', 'Tiempo total'],
            'potenciais' => ['Potenciais sugeridos', 'Suggested potentials', 'Potenciales sugeridos'], 'erro' => ['Erro', 'Error', 'Error'],
            'tela' => ['Tela', 'Screen', 'Pantalla'], 'linhas' => ['Linhas', 'Rows', 'Filas'],
            'secao_ia' => ['Análise de IA', 'AI analysis', 'Análisis de IA'], 'secao_exportacao' => ['Exportação', 'Export', 'Exportación'],
        ];
        $i = ['pt' => 0, 'en' => 1, 'es' => 2][$this->idioma];
        return $m[$k][$i] ?? $k;
    }
}
