<?php
declare(strict_types=1);

/*
 * Migração 541 (18/12/2026) — Ajuda, Guia e "Como fazer" dos dois botões novos da visão da Nathalia (Crown):
 *  - Licenças › Registrar protocolo (lg939–lg941): janela com Protocolado em, Número do protocolo e Protocolado no prazo?;
 *  - Documentos do fornecedor › Renovar documento (lg938): aviso de documento vencido, Evidências, nova Data de validade.
 * No reteste como Nathalia o assistente ainda ensinava o caminho antigo do protocolo (ficha › aba Renovação).
 * 1. ajuda_transacoes (guniversal_dbp): trecho <!-- ajuda-541 --> ... <!-- /ajuda-541 --> em PT/EN/ES nas telas
 *    MANUTENCAOLEGAL_LICENCAS e homologacaofornecedor_fornecedorxcriterios; rodar de novo troca o trecho (não duplica).
 * 2. Guia do usuário: troca os passos do guia ml-protocolo-renovacao; no forn-documentos inclui o passo "Renovar documento"
 *    (depois do Salvar); "Como fazer" com "protocolo" no título recebe os passos novos. Publica nova versão.
 * Uso: php scripts\aplicar-migracao-541-ajuda-renovar-protocolo.php [--simular]. Pode rodar de novo.
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
require_once dirname(__DIR__) . '/classes/GuiaUsuarioService.php';

date_default_timezone_set('America/Sao_Paulo');
$simular = in_array('--simular', $argv ?? [], true);
$env = GreenPortalDatabase::env();
$rel = ['ok' => true, 'migracao' => '541', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR', 'ajuda' => [], 'guia' => []];
$L = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];

$LIC = $L(
    '<h6>Registrar protocolo</h6><p>Quando a renovação foi protocolada no órgão: clique na linha da licença e no ícone <strong>Registrar protocolo</strong> (grupo Avaliação; o nome aparece ao passar o mouse). Na janela, confira <strong>Protocolado em</strong> (já vem com a data de hoje), informe o <strong>Número do protocolo</strong> e confira <strong>Protocolado no prazo?</strong>, que vem calculado pela Data do protocolo da licença. Ao <strong>Salvar</strong>, o portal marca <strong>Em protocolo?</strong> = Sim, grava a linha e, com a opção marcada, abre <strong>Arquivos</strong> para anexar o comprovante. Dentro do prazo, a Situação passa a <strong>Válida em protocolo</strong>. Continua possível fazer pela ficha (aba Renovação).</p>',
    '<h6>Register protocol</h6><p>When the renewal has been filed with the agency: click the license row and the <strong>Register protocol</strong> icon (Evaluation group; the name appears on mouse over). In the window, check <strong>Filed on</strong> (today by default), type the <strong>Protocol number</strong> and check <strong>Filed on time?</strong>, calculated from the license Protocol date. On <strong>Save</strong>, the portal sets <strong>In protocol?</strong> = Yes, saves the row and, with the option checked, opens <strong>Files</strong> to attach the receipt. On time, the Status becomes <strong>Valid (in protocol)</strong>. You can still do it in the sheet (Renewal tab).</p>',
    '<h6>Registrar protocolo</h6><p>Cuando la renovación fue protocolada en el órgano: haga clic en la fila de la licencia y en el ícono <strong>Registrar protocolo</strong> (grupo Evaluación; el nombre aparece al pasar el mouse). En la ventana, revise <strong>Protocolado en</strong> (ya viene con la fecha de hoy), informe el <strong>Número del protocolo</strong> y revise <strong>¿Protocolado en el plazo?</strong>, calculado por la Fecha del protocolo de la licencia. Al <strong>Guardar</strong>, el portal marca <strong>¿En protocolo?</strong> = Sí, guarda la fila y, con la opción marcada, abre <strong>Archivos</strong> para adjuntar el comprobante. Dentro del plazo, la Situación pasa a <strong>Válida en protocolo</strong>. También se puede hacer en la ficha (pestaña Renovación).</p>'
);
$DOC = $L(
    '<h6>Renovar documento</h6><p>Ao abrir um documento vencido, aparece no alto o aviso vermelho "Documento vencido em ... Recebeu o documento novo?" com o botão <strong>Renovar documento</strong>. Ele abre <strong>Evidências</strong> para anexar o arquivo novo, deixa a <strong>Data de validade</strong> vazia e destacada e mostra os passos: 1. anexar o arquivo; 2. informar a nova Data de validade e a Situação; 3. <strong>Salvar</strong>. O Salvar só grava com uma Data de validade depois de hoje — assim o documento não fica com o arquivo novo e a validade antiga.</p>',
    '<h6>Renew document</h6><p>When you open an expired document, a red notice "Document expired on ... Did you receive the new document?" appears at the top with the <strong>Renew document</strong> button. It opens <strong>Evidence</strong> to attach the new file, clears and highlights the <strong>Expiry date</strong> and shows the steps: 1. attach the file; 2. enter the new Expiry date and the Status; 3. <strong>Save</strong>. Save only works with an Expiry date after today — so the document does not keep the new file with the old expiry.</p>',
    '<h6>Renovar documento</h6><p>Al abrir un documento vencido, aparece arriba el aviso rojo "Documento vencido el ... ¿Recibió el documento nuevo?" con el botón <strong>Renovar documento</strong>. Abre <strong>Evidencias</strong> para adjuntar el archivo nuevo, deja la <strong>Fecha de validez</strong> vacía y destacada y muestra los pasos: 1. adjuntar el archivo; 2. informar la nueva Fecha de validez y la Situación; 3. <strong>Guardar</strong>. Guardar solo graba con una Fecha de validez posterior a hoy — así el documento no queda con el archivo nuevo y la validez antigua.</p>'
);
$TRECHOS = ['MANUTENCAOLEGAL_LICENCAS' => $LIC, 'homologacaofornecedor_fornecedorxcriterios' => $DOC, 'HOMOLOGACAOFORNECEDOR_FORNECEDOR' => $DOC];

// passos do guia "Registrar o protocolo de renovação de uma licença"
$PROTO = [
    ['texto' => $L('Abra **Licenças** e clique na linha da licença.', 'Open **Licenses** and click the license row.', 'Abra **Licencias** y haga clic en la fila de la licencia.'),
     'ver' => $L('A linha fica destacada e os ícones da barra ficam liberados.', 'The row is highlighted and the toolbar icons are enabled.', 'La fila queda resaltada y los íconos de la barra se habilitan.'), 'alvo' => 'linha', 'tela' => 'LICENCAS'],
    ['texto' => $L('Clique no ícone **Registrar protocolo** (grupo Avaliação da barra).', 'Click the **Register protocol** icon (Evaluation group of the toolbar).', 'Haga clic en el ícono **Registrar protocolo** (grupo Evaluación de la barra).'),
     'ver' => $L('Abre a janela Registrar protocolo com o nome da licença.', 'The Register protocol window opens with the license name.', 'Se abre la ventana Registrar protocolo con el nombre de la licencia.'), 'alvo' => 'css:[data-license-protocolo]', 'tela' => ''],
    ['texto' => $L('Confira **Protocolado em** (vem com a data de hoje), informe o **Número do protocolo** e confira **Protocolado no prazo?** (calculado pela Data do protocolo). Clique em **Salvar**.', 'Check **Filed on** (today by default), type the **Protocol number** and check **Filed on time?** (calculated from the Protocol date). Click **Save**.', 'Revise **Protocolado en** (viene con la fecha de hoy), informe el **Número del protocolo** y revise **¿Protocolado en el plazo?** (calculado por la Fecha del protocolo). Haga clic en **Guardar**.'),
     'ver' => $L('O portal marca Em protocolo? = Sim e grava a linha.', 'The portal sets In protocol? = Yes and saves the row.', 'El portal marca ¿En protocolo? = Sí y guarda la fila.'), 'alvo' => 'css:#gpLicProtocolo', 'tela' => ''],
    ['texto' => $L('Anexe o comprovante em **Arquivos** (abre sozinho se a opção estiver marcada) e confira a coluna **Situação**.', 'Attach the receipt in **Files** (opens by itself if the option is checked) and check the **Status** column.', 'Adjunte el comprobante en **Archivos** (se abre solo si la opción está marcada) y revise la columna **Situación**.'),
     'ver' => $L('Dentro do prazo a Situação fica Válida em protocolo; fora do prazo continua Vencida.', 'On time the Status becomes Valid (in protocol); late it stays Expired.', 'Dentro del plazo la Situación queda Válida en protocolo; fuera del plazo sigue Vencida.'), 'alvo' => 'coluna:SITUACAO_LICENCA', 'tela' => ''],
];
$RENOVAR = ['texto' => $L('Documento vencido que foi renovado: abra o documento e clique em **Renovar documento** (no aviso vermelho). Anexe o arquivo novo em Evidências, informe a nova Data de validade e a Situação e clique em Salvar.', 'An expired document that was renewed: open the document and click **Renew document** (in the red notice). Attach the new file in Evidence, enter the new Expiry date and the Status and click Save.', 'Documento vencido que fue renovado: abra el documento y haga clic en **Renovar documento** (en el aviso rojo). Adjunte el archivo nuevo en Evidencias, informe la nueva Fecha de validez y la Situación y haga clic en Guardar.'),
    'ver' => $L('O Salvar só grava com uma Data de validade depois de hoje.', 'Save only works with an Expiry date after today.', 'Guardar solo graba con una Fecha de validez posterior a hoy.'), 'alvo' => 'css:[data-form-renovar]', 'tela' => ''];
$TAREFA_PROTO = [
    $L('Em Módulo Legal › Licenças, clique na linha da licença.', 'In Legal Module › Licenses, click the license row.', 'En Módulo Legal › Licencias, haga clic en la fila de la licencia.'),
    $L('Clique no ícone Registrar protocolo (grupo Avaliação da barra).', 'Click the Register protocol icon (Evaluation group of the toolbar).', 'Haga clic en el ícono Registrar protocolo (grupo Evaluación de la barra).'),
    $L('Confira Protocolado em (hoje), informe o Número do protocolo, confira Protocolado no prazo? e clique em Salvar.', 'Check Filed on (today), type the Protocol number, check Filed on time? and click Save.', 'Revise Protocolado en (hoy), informe el Número del protocolo, revise ¿Protocolado en el plazo? y haga clic en Guardar.'),
    $L('Anexe o comprovante em Arquivos. Dentro do prazo a Situação fica Válida em protocolo.', 'Attach the receipt in Files. On time the Status becomes Valid (in protocol).', 'Adjunte el comprobante en Archivos. Dentro del plazo la Situación queda Válida en protocolo.'),
];

// ---------------------------------------------------------------- 1. ajuda das telas
try {
    $u = (new MenuCatalogoService($env))->universal(); $u->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $u->exec('SET NAMES utf8mb4');
    $ler = static function (string $tr) use ($u): ?array {
        foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $l) { $l = array_change_key_case($l); if (strcasecmp((string)$l['transacao'], $tr) === 0) return $l; }
        return null;
    };
    $marca = static fn(string $html): string => "\n<!-- ajuda-541 -->" . $html . "<!-- /ajuda-541 -->";
    foreach ($TRECHOS as $tr => $txt) {
        $x = $ler($tr);
        if (!$x) { $rel['ajuda'][$tr] = 'sem ajuda cadastrada: nada feito'; continue; }
        $d = [];
        foreach (['pt', 'en', 'es'] as $lg) {
            $atual = (string)($x['texto_' . $lg] ?? '');
            $base = (string)preg_replace('/\s*<!-- ajuda-541 -->.*?<!-- \/ajuda-541 -->/s', '', $atual);
            $novo = rtrim($base) . $marca($txt[$lg]);
            if ($novo !== $atual) $d['texto_' . $lg] = $novo;
        }
        $rel['ajuda'][$tr] = $d ? ($simular ? 'trecho será acrescentado' : 'trecho acrescentado') . ' (' . implode(', ', array_map(static fn($k) => substr($k, 6), array_keys($d))) . ')' : 'já atualizada';
        if ($d && !$simular) MigracaoCrud::atualizar($u, 'ajuda_transacoes', ['transacao' => (string)$x['transacao']], $d);
    }
} catch (Throwable $x) { $rel['ok'] = false; $rel['ajuda']['falha'] = 'ERRO: ' . $x->getMessage(); }

// ---------------------------------------------------------------- 2. Guia do usuário
try {
    $gp = GreenPortalDatabase::connect($env, (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp'), 'GUNIVERSAL');
    $gp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!defined('GREEN_GUIA_USUARIO')) define('GREEN_GUIA_USUARIO', true);
    $s = new GuiaUsuarioService($gp);
    $ras = $s->rascunho();
    if (!$ras) throw new RuntimeException('o Guia do usuário ainda não tem rascunho no banco');
    if (!empty($ras['pendente'])) throw new RuntimeException('o rascunho do Guia tem alterações não publicadas. Publique ou descarte em Administração › Guia do usuário e rode o lote de novo');
    $doc = $s->normalizar($ras['conteudo']); $js = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE); $antes = $js($doc);
    $achou = ['ml-protocolo-renovacao' => false, 'forn-documentos' => false];
    foreach ($doc['modulos'] as $mi => $m) {
        foreach (($m['guias'] ?? []) as $gi => $g) {
            $id = (string)($g['id'] ?? '');
            $passos = array_values((array)($g['passos'] ?? []));
            if ($id === 'ml-protocolo-renovacao') {
                $achou[$id] = true; $modelo = $passos[0] ?? ['quem' => '', 'auto' => false];
                $novos = [];
                foreach ($PROTO as $p) $novos[] = array_merge($modelo, $p);
                $doc['modulos'][$mi]['guias'][$gi]['passos'] = $novos;
                $rel['guia'][$id] = count($passos) . ' → ' . count($novos) . ' passos';
            } elseif ($id === 'forn-documentos') {
                $achou[$id] = true;
                $sem = array_values(array_filter($passos, static fn($p) => (string)($p['alvo'] ?? '') !== 'css:[data-form-renovar]'));
                $pos = count($sem);
                foreach ($sem as $i => $p) if ((string)($p['alvo'] ?? '') === 'css:[data-form-salvar]') { $pos = $i + 1; break; }
                array_splice($sem, $pos, 0, [array_merge($sem[$pos - 1] ?? ['quem' => '', 'auto' => false], $RENOVAR)]);
                $doc['modulos'][$mi]['guias'][$gi]['passos'] = $sem;
                $rel['guia'][$id] = 'passo Renovar documento na posição ' . ($pos + 1) . ' de ' . count($sem);
            }
        }
        foreach (($m['tarefas'] ?? []) as $ti => $t) {
            $tit = mb_strtolower((string)($t['titulo']['pt'] ?? ''));
            if (!str_contains($tit, 'protocolo')) continue;
            $doc['modulos'][$mi]['tarefas'][$ti]['passos'] = $TAREFA_PROTO;
            $rel['guia']['como_fazer'][] = $m['id'] . ': ' . ($t['titulo']['pt'] ?? '');
        }
    }
    foreach ($achou as $id => $ok) if (!$ok) $rel['guia'][$id] = 'guia não encontrado: nada mudado';
    $doc = $s->normalizar($doc); $s->validarParaPublicacao($doc);
    if ($js($doc) === $antes) $rel['guia']['acao'] = 'nada a fazer';
    elseif ($simular) $rel['guia']['acao'] = 'será publicado como nova versão';
    else { $autor = ['nome' => 'Migração 541', 'codusuario' => 0, 'banco' => 'guniversal_dbp']; $rev = $s->salvarRascunho($doc, (int)$ras['revisao'], $autor);
        $pub = $s->publicar($rev, 'Migração 541: Registrar protocolo (Licenças) e Renovar documento (Fornecedores).', $autor); $rel['guia']['acao'] = 'publicada a versão ' . ($pub['numero'] ?? '?'); }
} catch (Throwable $x) { $rel['ok'] = false; $rel['guia']['falha'] = 'ERRO: ' . $x->getMessage(); }

echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
