<?php
declare(strict_types=1);

/**
 * Histórico de alterações de um registro (principal/historico_registro.php): eventos da tela e planilha da fila.
 * 03/12/2026: o Excel sai pelo serviço (GreenPortal-ExportWorker), igual à tela: mesmas colunas, títulos, nomes e datas;
 * a tela e a planilha usam esta mesma montagem dos eventos.
 */
require_once __DIR__ . '/HistoricoAlteracoes.php';
require_once __DIR__ . '/IdiomaService.php';

final class HistoricoRegistroExportacao
{
    public const TRANSACAO = 'historico_registro';

    /** @return list<array{data:string,usuario:string,origem:string,op:string,itens:list<array{campo:string,de:string,para:string}>}> */
    public static function eventos(PDO $pdo, string $tabela, string $id, callable $t): array
    {
        $ler = static function (string $view, array $filtros, int $max = 5000) use ($pdo): array {
            $f = []; foreach ($filtros as $k => $v) $f[$k] = ['value' => (string)$v, 'exact' => true];
            $out = [];
            for ($off = 0; $off < $max; $off += 1000) {
                $s = $pdo->prepare('CALL sp_crud_select(?, ?, NULL, 1000, ?)');
                $s->execute([$view, json_encode($f ?: new stdClass()), $off]);
                $lote = $s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
                array_push($out, ...$lote);
                if (count($lote) < 1000) break;
            }
            return $out;
        };
        $linhas = array_values(array_filter($ler('vw_historico_alteracoes', ['tabela' => $tabela, 'registro_id' => $id]),
            static fn($r) => strtolower((string)$r['tabela']) === $tabela && (string)$r['registro_id'] === $id));
        usort($linhas, static fn($a, $b) => [(string)$b['data_hora'], (int)$b['codhistorico']] <=> [(string)$a['data_hora'], (int)$a['codhistorico']]);
        $usuarios = []; $unidades = [];
        try { foreach ($ler('usuarios', [], 20000) as $u) $usuarios[(string)$u['codusuario']] = trim((string)($u['nome'] ?? '')) ?: (string)($u['userid'] ?? ''); } catch (Throwable) {}
        try { foreach ($ler('unidades', [], 5000) as $u) $unidades[(string)($u['CODUNIDADE'] ?? $u['codunidade'] ?? '')] = (string)($u['DSCUNIDADE'] ?? $u['dscunidade'] ?? ''); } catch (Throwable) {}
        $valor = static function (?string $campo, $v) use ($usuarios, $unidades): string {
            if ($v === null) return '';
            $v = (string)$v; $c = strtolower((string)$campo);
            if ($v !== '' && ctype_digit($v) && str_contains($c, 'usuario') && isset($usuarios[$v])) return $usuarios[$v] . ' (' . $v . ')';
            if ($v !== '' && ctype_digit($v) && str_contains($c, 'unidade') && isset($unidades[$v])) return $unidades[$v] . ' (' . $v . ')';
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})( 00:00:00)?$/', $v, $m)) return $m[3] . '/' . $m[2] . '/' . $m[1];
            return $v;
        };
        // eventos: mesma data/hora + usuário + origem + operação
        $eventos = [];
        foreach ($linhas as $r) {
            $k = $r['data_hora'] . '|' . $r['codusuario'] . '|' . $r['origem'] . '|' . $r['operacao'];
            if (!isset($eventos[$k])) $eventos[$k] = ['data' => (string)$r['data_hora'], 'usuario' => (string)($r['usuario'] ?? ''), 'origem' => HistoricoAlteracoes::origem($r['origem'] ?? null, $t), 'op' => (string)$r['operacao'], 'itens' => []];
            if ($r['operacao'] === 'ALTERAR') $eventos[$k]['itens'][] = ['campo' => (string)$r['campo'], 'de' => $valor($r['campo'], $r['valor_anterior']), 'para' => $valor($r['campo'], $r['valor_novo'])];
            else {
                $j = json_decode((string)($r['operacao'] === 'INCLUIR' ? $r['valor_novo'] : $r['valor_anterior']), true);
                foreach (is_array($j) ? $j : [] as $c => $v) if ($v !== null && $v !== '') $eventos[$k]['itens'][] = ['campo' => (string)$c, 'de' => $r['operacao'] === 'EXCLUIR' ? $valor($c, is_scalar($v) ? (string)$v : json_encode($v)) : '', 'para' => $r['operacao'] === 'INCLUIR' ? $valor($c, is_scalar($v) ? (string)$v : json_encode($v)) : ''];
            }
        }
        return array_values($eventos);
    }

    /** Título da planilha: "Histórico de alterações — <tabela> <id>". */
    public static function titulo(array $job): string
    {
        $f = self::filtros($job);
        return IdiomaService::t('historico.titulo', ['pt' => 'Histórico de alterações', 'en' => 'Change history', 'es' => 'Historial de cambios']) . ' — ' . $f['tabela'] . ' ' . $f['id'];
    }

    /** @return list<array<string,string>> linhas já rotuladas para createProfessionalXlsx (mesmas colunas e filtros da tela). */
    public static function linhas(PDO $pdo, array $job): array
    {
        $f = self::filtros($job);
        $t = static fn(string $c, array $p): string => IdiomaService::t('historico.' . $c, $p);
        if (!HistoricoAlteracoes::monitorada($f['tabela']) || $f['id'] === '') throw new RuntimeException('Registro inválido.');
        $rotulo = static fn(string $c): string => $f['rotulos'][strtolower($c)] ?? $c;
        $ops = ['INCLUIR' => $t('op.incluir', ['pt' => 'Inclusão', 'en' => 'Created', 'es' => 'Inclusión']), 'ALTERAR' => $t('op.alterar', ['pt' => 'Alteração', 'en' => 'Changed', 'es' => 'Cambio']), 'EXCLUIR' => $t('op.excluir', ['pt' => 'Exclusão', 'en' => 'Deleted', 'es' => 'Exclusión'])];
        $semUsuario = $t('sem_usuario', ['pt' => '(sem usuário do portal)', 'en' => '(no portal user)', 'es' => '(sin usuario del portal)']);
        $col = [
            'data' => $t('col.data', ['pt' => 'Data', 'en' => 'Date', 'es' => 'Fecha']), 'usuario' => $t('col.usuario', ['pt' => 'Usuário', 'en' => 'User', 'es' => 'Usuario']),
            'origem' => $t('col.origem', ['pt' => 'Origem', 'en' => 'Source', 'es' => 'Origen']), 'op' => $t('col.operacao', ['pt' => 'Operação', 'en' => 'Operation', 'es' => 'Operación']),
            'campo' => $t('col.campo', ['pt' => 'Campo', 'en' => 'Field', 'es' => 'Campo']), 'de' => $t('col.de', ['pt' => 'Antes', 'en' => 'Before', 'es' => 'Antes']), 'para' => $t('col.para', ['pt' => 'Depois', 'en' => 'After', 'es' => 'Después']),
        ];
        $out = [];
        foreach (self::eventos($pdo, $f['tabela'], $f['id'], $t) as $ev) {
            $dia = substr($ev['data'], 0, 10);
            if (($f['de'] !== '' && $dia < $f['de']) || ($f['ate'] !== '' && $dia > $f['ate'])) continue;
            foreach ($ev['itens'] as $i) {
                if ($f['campo'] !== '' && $i['campo'] !== $f['campo']) continue;
                $out[] = [$col['data'] => date('d/m/Y H:i:s', strtotime($ev['data']) ?: time()), $col['usuario'] => $ev['usuario'] !== '' ? $ev['usuario'] : $semUsuario,
                    $col['origem'] => $ev['origem'], $col['op'] => $ops[$ev['op']] ?? $ev['op'], $col['campo'] => $rotulo($i['campo']), $col['de'] => $i['de'], $col['para'] => $i['para']];
            }
        }
        return $out ?: [[ExportacaoTextos::t('informacao') => $t('vazio', ['pt' => 'Nenhuma alteração registrada para este registro desde a ativação do histórico.', 'en' => 'No changes recorded for this record since history was activated.', 'es' => 'Ningún cambio registrado para este registro desde la activación del historial.'])]];
    }

    /** @return array{tabela:string,id:string,de:string,ate:string,campo:string,rotulos:array<string,string>} */
    private static function filtros(array $job): array
    {
        $d = json_decode((string)($job['filtros'] ?? '{}'), true);
        $d = is_array($d) ? $d : [];
        $data = static fn($v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : '';
        $rot = is_array($d['rotulos'] ?? null) ? array_change_key_case(array_map('strval', array_filter($d['rotulos'], 'is_scalar'))) : [];
        $id = trim((string)($d['id'] ?? ''));
        return ['tabela' => strtolower(trim((string)($d['tabela'] ?? ''))), 'id' => preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $id) ? $id : '',
            'de' => $data($d['de'] ?? ''), 'ate' => $data($d['ate'] ?? ''), 'campo' => mb_substr(trim((string)($d['campo'] ?? '')), 0, 64), 'rotulos' => $rot];
    }
}
