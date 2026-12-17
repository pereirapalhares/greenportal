<?php
declare(strict_types=1);

/*
 * Crown (17/12/2026, decisão do usuário): as 9 NCs de teste ligadas aos fornecedores de teste apagados no lg866 são ENCERRADAS
 * administrativamente (não apagadas). São do sistema anterior (< 50001), que a tela de Correção só mostra para consulta, por isso
 * o script faz o mesmo que o "Encerrar" de sp_nc_admin_etapa: etapa Finalizado, situação ENCERRADO ADMINISTRATIVAMENTE, data de
 * finalização, histórico da NC (sp_nc_historico_registrar, ADMIN_ENCERRAR) e histórico da administração (sp_nc_admin_historico).
 * A NC 16093 ("Produtos quebrados durante o transporte.") parece real e NÃO entra. NC já finalizada fica como está.
 * Uso: php scripts\crown-encerrar-ncs-teste.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
const NCS = [19050, 19059, 19102, 14251, 18766, 19307, 18798, 18804, 18805];
const MOTIVO = 'Registro de teste (fornecedor de teste excluído em 17/12/2026). Encerrada a pedido do administrador.';
$rel = ['ok' => true, 'banco' => 'gcrown_dbp', 'modo' => $simular ? 'SIMULACAO (nada é gravado)' : 'APLICAR', 'ncs' => []];
try {
    $p = GreenPortalDatabase::connect(GreenPortalDatabase::env(), 'gcrown_dbp', 'GPT');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $adm = (int)($p->query("SELECT codusuario FROM usuarios WHERE LOWER(userid) = 'admin' ORDER BY codusuario LIMIT 1")->fetchColumn() ?: 0);
    $rel['usuario_do_registro'] = $adm ?: 'nenhum (admin não encontrado)';
    $call = static function (string $sql, array $a) use ($p): void { $s = $p->prepare($sql); $s->execute($a); do { try { $s->fetchAll(); } catch (Throwable) {} } while ($s->nextRowset()); $s->closeCursor(); };
    foreach (NCS as $cod) {
        $s = $p->prepare('SELECT ETAPA, SITUACAO, IDENTIFICACAO FROM nc_indicacao_ocorrencia WHERE CODOCORRENCIA = ?'); $s->execute([$cod]); $nc = $s->fetch(PDO::FETCH_ASSOC); $s->closeCursor();
        if (!$nc) { $rel['ncs'][$cod] = 'não encontrada'; continue; }
        $etapa = (string)$p->query('SELECT fn_nc_etapa(' . $p->quote((string)$nc['ETAPA']) . ')')->fetchColumn();
        $info = trim((string)$nc['IDENTIFICACAO']) . ' — etapa ' . $etapa . ' / ' . $nc['SITUACAO'];
        if ($etapa === 'Finalizado') { $rel['ncs'][$cod] = $info . ': já finalizada, fica como está'; continue; }
        if ($simular) { $rel['ncs'][$cod] = $info . ': será encerrada'; continue; }
        $p->beginTransaction();
        try {
            $u = $p->prepare("UPDATE nc_indicacao_ocorrencia SET ETAPA = 'Finalizado', SITUACAO = 'ENCERRADO ADMINISTRATIVAMENTE', data_de_finalizacao = NOW() WHERE CODOCORRENCIA = ?"); $u->execute([$cod]);
            $call('CALL sp_nc_historico_registrar(?, ?, ?, ?, ?, ?)', [$cod, 'ADMIN_ENCERRAR', $nc['ETAPA'], 'Finalizado', $adm ?: null, 'Encerrada administrativamente. Motivo: ' . MOTIVO]);
            $call('CALL sp_nc_admin_historico(?, ?, ?, ?, ?, ?, ?)', ['ETAPA_ENCERRAR', 'NC', $cod, json_encode(['etapa' => $etapa]), json_encode(['etapa' => 'Finalizado']), MOTIVO, $adm ?: null]);
            $p->commit();
            $rel['ncs'][$cod] = $info . ': encerrada';
        } catch (Throwable $e) { if ($p->inTransaction()) $p->rollBack(); $rel['ok'] = false; $rel['ncs'][$cod] = $info . ': ERRO ' . $e->getMessage(); }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
