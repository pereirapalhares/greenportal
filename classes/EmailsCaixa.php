<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/IdiomaService.php';

/**
 * Administração › Caixa de e-mails (migração 427, 28/11/2026). Pesquisa nos e-mails enviados da empresa (emails_enviados, carregados
 * do legado pela 426 e, depois da virada, os do greenportal) e na fila de envio (email_fila).
 *
 * Pesquisa (sp_emails_pesquisar, SQL montado na procedure com QUOTE; só leitura) — filtros em JSON:
 *   modo      'envios' (uma linha por envio: o que foi enviado em cada data) | 'distintos' (uma linha por e-mail, com nº de envios)
 *   de, ate   período do envio (AAAA-MM-DD; índice da data do envio)
 *   dest_tipo 'dominio' | 'email' | 'prefixo', dest  (tabela de destinatários: um endereço por linha)
 *   texto     busca de palavras em formato booleano (+palavra*), só no assunto ou, com corpo = 1, também no texto (índices FULLTEXT)
 *   modulo (+ modulo_raro = 1: poucos e-mails, a pesquisa começa por ele), situacao (ENVIADO | NAO_ENVIADO | ERRO | SIMULADO | NA_FILA; índice da situação do envio), tipo (tipo de saneamento), valido (1 | 0), codemail (os envios de um e-mail)
 * sp_emails_pesquisar(filtros, limite, offset, contar): contar > 0 devolve só o total, até esse máximo.
 * Leitura do e-mail: views vw_emails_conteudo, vw_emails_envios, vw_emails_saneamento_lista; opções: vw_emails_modulos,
 * vw_emails_saneamento_tipos (sp_crud_select). Fila: vw_email_fila; cancelar um pendente: sp_email_cancelar_item.
 */
final class EmailsCaixa
{
    public const MENU = 'ADMINISTRACAO_EMAILS_ENVIADOS';
    public const POR_PAGINA = 500;
    public const MAX_CONTAGEM = 20000;   // acima disso: "mais de 20.000" (contar tudo custava segundos)
    public const MODULO_RARO = 30000;    // módulo com menos e-mails que isto: a pesquisa começa pelo módulo

    public static function t(string $k, string $pt, string $en, string $es): string
    {
        return IdiomaService::t('emails.caixa.' . $k, ['pt' => $pt, 'en' => $en, 'es' => $es]);
    }

    /** Procedures e views da Caixa no banco da empresa (idempotente; depois da estrutura 427 de EmailsLegadoSincronismo). */
    public static function estrutura(PDO $pdo, string $banco): void
    {
        if (!preg_match('/^g[a-z0-9_]+_dbp$/i', $banco)) throw new InvalidArgumentException('banco inválido');
        $b = '`' . $banco . '`';
        $pdo->exec("CREATE OR REPLACE VIEW $b.`vw_emails_conteudo` AS
          SELECT e.`codemail`, e.`origem`, e.`empresa_legado`, e.`modulo`, e.`de`, e.`de_nome`, e.`para`, e.`para_nome`, e.`transacao`, e.`repeticao`,
                 e.`assunto`, e.`corpo`, e.`situacao`, e.`status_legado`, e.`qtd_envios`, e.`primeiro_envio`, e.`ultimo_envio`, e.`valido`, e.`saneamento`,
                 e.`codemail_fila`, e.`migrado_em`
            FROM $b.`emails_enviados` e");
        $pdo->exec("CREATE OR REPLACE VIEW $b.`vw_emails_saneamento_lista` AS
          SELECT s.`codemail`, s.`codigo`, k.`categoria`, k.`ordem`, k.`descricao_pt`, k.`descricao_en`, k.`descricao_es`, s.`detalhe`
            FROM $b.`emails_enviados_saneamento` s JOIN $b.`emails_saneamento_tipos` k ON k.`codigo` = s.`codigo`");
        $pdo->exec("CREATE OR REPLACE VIEW $b.`vw_emails_saneamento_tipos` AS
          SELECT `codigo`, `categoria`, `ordem`, `descricao_pt`, `descricao_en`, `descricao_es` FROM $b.`emails_saneamento_tipos` WHERE `ativo` = 1");
        $pdo->exec("CREATE OR REPLACE VIEW $b.`vw_emails_modulos` AS
          SELECT `modulo`, COUNT(*) AS `emails` FROM $b.`emails_enviados` WHERE `modulo` IS NOT NULL AND `modulo` <> '' GROUP BY `modulo`");

        $pdo->exec("DROP PROCEDURE IF EXISTS $b.`sp_emails_pesquisar`");
        $pdo->exec(<<<PROCSQL
CREATE PROCEDURE $b.`sp_emails_pesquisar`(IN p_f JSON, IN p_limite INT, IN p_offset INT, IN p_contar INT)
SQL SECURITY INVOKER
BEGIN
  DECLARE v_modo VARCHAR(10) DEFAULT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.modo')), 'envios');
  DECLARE v_w LONGTEXT DEFAULT '1 = 1';
  DECLARE v_d LONGTEXT DEFAULT '';
  DECLARE v_x VARCHAR(500);
  DECLARE v_t VARCHAR(20);
  DECLARE v_sql LONGTEXT;
  DECLARE v_sel TINYINT DEFAULT 0;  -- 1 = há filtro seletivo (destinatário, palavras, tipo, e-mail): o MySQL escolhe por onde começar
  -- período (data do envio)
  SET v_x = JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.de'));
  IF v_x REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' THEN SET v_d = CONCAT('v.`enviado_em` >= ', QUOTE(CONCAT(v_x, ' 00:00:00'))); END IF;
  SET v_x = JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.ate'));
  IF v_x REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' THEN
    SET v_d = CONCAT(IF(v_d = '', 'v.`enviado_em` > ''1000-01-01 00:00:00''', v_d), ' AND v.`enviado_em` < ', QUOTE(DATE_ADD(CAST(v_x AS DATE), INTERVAL 1 DAY)));
  END IF;
  IF v_d <> '' THEN
    SET v_w = CONCAT(v_w, IF(v_modo = 'distintos', CONCAT(' AND e.`codemail` IN (SELECT v.`codemail` FROM `emails_enviados_envios` v WHERE ', v_d, ')'), CONCAT(' AND ', v_d)));
  END IF;
  -- destinatário: domínio, endereço exato ou começo do endereço
  SET v_x = JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.dest'));
  SET v_t = JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.dest_tipo'));
  IF v_x IS NOT NULL AND v_x <> '' THEN
    SET v_sel = 1;
    SET v_w = CONCAT(v_w, ' AND e.`codemail` IN (SELECT d.`codemail` FROM `emails_enviados_destinatarios` d WHERE ',
      CASE v_t WHEN 'dominio' THEN CONCAT('d.`dominio` = ', QUOTE(v_x)) WHEN 'email' THEN CONCAT('d.`email` = ', QUOTE(v_x))
               ELSE CONCAT('d.`email` LIKE ', QUOTE(CONCAT(v_x, '%'))) END, ')');
  END IF;
  -- palavras (texto completo): assunto, ou assunto + texto
  SET v_x = JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.texto'));
  IF v_x IS NOT NULL AND v_x <> '' THEN
    SET v_sel = 1;
    SET v_w = CONCAT(v_w, ' AND MATCH(', IF(JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.corpo')) = '1', 'e.`assunto`, e.`corpo`', 'e.`assunto`'), ') AGAINST (', QUOTE(v_x), ' IN BOOLEAN MODE)');
  END IF;
  SET v_x = JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.modulo'));
  IF v_x IS NOT NULL AND v_x <> '' THEN
    SET v_w = CONCAT(v_w, ' AND e.`modulo` = ', QUOTE(v_x));
    IF JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.modulo_raro')) = '1' THEN SET v_sel = 1; END IF;
  END IF;
  SET v_x = JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.situacao'));
  IF v_x IN ('ENVIADO', 'NAO_ENVIADO', 'ERRO', 'SIMULADO', 'NA_FILA') THEN
    SET v_w = CONCAT(v_w, IF(v_modo = 'distintos', ' AND e.`situacao` = ', ' AND v.`situacao` = '), QUOTE(v_x));
  END IF;
  SET v_x = JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.tipo'));
  IF v_x IS NOT NULL AND v_x <> '' THEN
    SET v_sel = 1;
    SET v_w = CONCAT(v_w, ' AND e.`codemail` IN (SELECT s.`codemail` FROM `emails_enviados_saneamento` s WHERE s.`codigo` = ', QUOTE(v_x), ')');
  END IF;
  SET v_x = JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.codemail'));
  IF v_x REGEXP '^[0-9]+$' THEN SET v_sel = 1; SET v_w = CONCAT(v_w, ' AND e.`codemail` = ', v_x); END IF;
  SET v_x = JSON_UNQUOTE(JSON_EXTRACT(p_f, '$.valido'));
  IF v_x IN ('0', '1') THEN SET v_w = CONCAT(v_w, ' AND e.`valido` = ', v_x); END IF;

  IF v_modo = 'distintos' THEN
    SET v_sql = CONCAT('SELECT e.`codemail`, NULL AS `codenvio`, e.`ultimo_envio` AS `enviado_em`, e.`primeiro_envio`, e.`situacao`, e.`origem`, e.`modulo`, e.`para`, e.`para_nome`,
                        e.`de`, e.`de_nome`, e.`assunto`, e.`transacao`, e.`repeticao`, e.`status_legado`, NULL AS `codemail_legado`, e.`qtd_envios`, e.`valido`, e.`saneamento`
                        FROM `emails_enviados` e WHERE ', v_w);
    SET v_sql = IF(p_contar > 0, CONCAT('SELECT COUNT(*) AS `total` FROM (SELECT 1 FROM `emails_enviados` e WHERE ', v_w, ' LIMIT ', p_contar, ') x'),
                   CONCAT(v_sql, ' ORDER BY e.`ultimo_envio` DESC, e.`codemail` DESC'));
  ELSE
    SET v_sql = CONCAT('SELECT e.`codemail`, v.`codenvio`, NULLIF(v.`enviado_em`, ''1000-01-01 00:00:00'') AS `enviado_em`, e.`primeiro_envio`,
                        COALESCE(v.`situacao`, e.`situacao`) AS `situacao`, e.`origem`, e.`modulo`, e.`para`, e.`para_nome`, COALESCE(v.`de`, e.`de`) AS `de`, e.`de_nome`,
                        e.`assunto`, COALESCE(v.`transacao`, e.`transacao`) AS `transacao`, COALESCE(v.`repeticao`, e.`repeticao`) AS `repeticao`, v.`status_legado`, v.`codemail_legado`,
                        e.`qtd_envios`, e.`valido`, e.`saneamento`
                        FROM `emails_enviados_envios` v ', IF(v_sel = 0, 'STRAIGHT_JOIN', 'JOIN'), ' `emails_enviados` e ON e.`codemail` = v.`codemail` WHERE ', v_w);
    SET v_sql = IF(p_contar > 0, CONCAT('SELECT COUNT(*) AS `total` FROM (SELECT 1 FROM `emails_enviados_envios` v ', IF(v_sel = 0, 'STRAIGHT_JOIN', 'JOIN'), ' `emails_enviados` e ON e.`codemail` = v.`codemail` WHERE ', v_w, ' LIMIT ', p_contar, ') x'),
                   CONCAT(v_sql, ' ORDER BY v.`enviado_em` DESC, v.`codenvio` DESC'));
  END IF;
  IF p_contar <= 0 THEN
    SET v_sql = CONCAT(v_sql, ' LIMIT ', LEAST(GREATEST(COALESCE(p_limite, 100), 1), 2000), ' OFFSET ', GREATEST(COALESCE(p_offset, 0), 0));
  END IF;
  SET @emails_sql = v_sql; PREPARE st FROM @emails_sql; EXECUTE st; DEALLOCATE PREPARE st;
END
PROCSQL);
        // fila do greenportal: cancelar um e-mail pendente (a 360 cancela todos)
        $s = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'email_fila'");
        $s->execute([$banco]); $fila = (int)$s->fetchColumn() > 0; $s->closeCursor();
        if ($fila) {
            $pdo->exec("DROP PROCEDURE IF EXISTS $b.`sp_email_cancelar_item`");
            $pdo->exec("CREATE PROCEDURE $b.`sp_email_cancelar_item`(IN p_codigo BIGINT, IN p_motivo VARCHAR(1000))
             BEGIN
               UPDATE `email_fila` SET `status` = 'CANCELADA', `ultimo_erro` = LEFT(COALESCE(p_motivo, ''), 1000), `token` = NULL, `proxima_tentativa_em` = NULL
                WHERE `codemail` = p_codigo AND `status` = 'PENDENTE';
               SELECT ROW_COUNT() AS ALTERADOS;
             END");
        }
    }

    /**
     * Filtros da tela (GET) → JSON da procedure. Palavras com menos de 3 letras são ignoradas (limite do índice de texto);
     * cada palavra vira "+palavra*" (todas obrigatórias, aceitando o começo da palavra).
     */
    public static function filtros(array $g): array
    {
        $f = ['modo' => ($g['modo'] ?? '') === 'distintos' ? 'distintos' : 'envios'];
        foreach (['de', 'ate'] as $k) if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($g[$k] ?? ''))) $f[$k] = (string)$g[$k];
        $dest = strtolower(trim((string)($g['dest'] ?? '')));
        $dest = (string)preg_replace('/\s+/', '', $dest);
        if ($dest !== '') {
            if ($dest[0] === '@') { $f['dest_tipo'] = 'dominio'; $f['dest'] = mb_substr(substr($dest, 1), 0, 150); }
            elseif (filter_var($dest, FILTER_VALIDATE_EMAIL)) { $f['dest_tipo'] = 'email'; $f['dest'] = mb_substr($dest, 0, 255); }
            else { $f['dest_tipo'] = 'prefixo'; $f['dest'] = addcslashes(mb_substr($dest, 0, 200), '\\%_'); }
            if ($f['dest'] === '') unset($f['dest'], $f['dest_tipo']);
        }
        $palavras = preg_split('/[^\p{L}\p{N}@._-]+/u', mb_strtolower(trim((string)($g['texto'] ?? ''))), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $ft = [];
        foreach ($palavras as $p) { $p = trim($p, '.-_@'); if (mb_strlen($p) >= 3) $ft[] = '+' . $p . '*'; }
        if ($ft) { $f['texto'] = implode(' ', array_slice(array_unique($ft), 0, 8)); if (!empty($g['corpo'])) $f['corpo'] = '1'; }
        foreach (['modulo' => 100, 'tipo' => 40] as $k => $max) { $v = trim((string)($g[$k] ?? '')); if ($v !== '') $f[$k] = mb_substr($v, 0, $max); }
        if (array_key_exists((string)($g['situacao'] ?? ''), self::situacoes())) $f['situacao'] = (string)$g['situacao'];   // inclui SIMULADO e NA_FILA (motor do resumo, 428)
        if (in_array((string)($g['valido'] ?? ''), ['0', '1'], true)) $f['valido'] = (string)$g['valido'];
        return $f;
    }

    public static function pesquisar(PDO $pdo, array $f, int $offset): array
    {
        return self::proc($pdo, 'CALL sp_emails_pesquisar(?, ?, ?, 0)', [json_encode($f, JSON_UNESCAPED_UNICODE), self::POR_PAGINA, max(0, $offset)]);
    }

    /** Envios de um e-mail, do mais recente para o mais antigo (até $limite). */
    public static function envios(PDO $pdo, int $codemail, int $limite = 1000): array
    {
        return self::proc($pdo, 'CALL sp_emails_pesquisar(?, ?, 0, 0)', [json_encode(['modo' => 'envios', 'codemail' => (string)$codemail]), $limite]);
    }

    public static function contar(PDO $pdo, array $f): int
    {
        $r = self::proc($pdo, 'CALL sp_emails_pesquisar(?, 0, 0, ?)', [json_encode($f, JSON_UNESCAPED_UNICODE), self::MAX_CONTAGEM]);
        return (int)($r[0]['total'] ?? 0);
    }

    public static function proc(PDO $pdo, string $sql, array $p): array
    {
        $s = $pdo->prepare($sql); $s->execute($p);
        $r = $s->columnCount() > 0 ? $s->fetchAll(PDO::FETCH_ASSOC) : [];
        while ($s->nextRowset()) { }
        $s->closeCursor();
        return $r;
    }

    /** Linhas de uma view pela sp_crud_select (filtros exatos). */
    public static function ler(PDO $pdo, string $view, array $exatos = [], int $limite = 1000): array
    {
        $f = [];
        foreach ($exatos as $k => $v) $f[$k] = ['value' => (string)$v, 'exact' => true];
        return self::proc($pdo, 'CALL sp_crud_select(?, ?, NULL, ?, 0)', [$view, $f ? json_encode($f, JSON_UNESCAPED_UNICODE) : null, min(1000, max(1, $limite))]);
    }

    public static function situacoes(): array
    {
        return ['ENVIADO' => self::t('sit.enviado', 'Enviado', 'Sent', 'Enviado'), 'NAO_ENVIADO' => self::t('sit.nao_enviado', 'Não enviado', 'Not sent', 'No enviado'),
            'ERRO' => self::t('sit.erro', 'Erro', 'Error', 'Error'),
            // 428.5: resumo diário do greenportal (simulação enquanto o SMTP não está configurado; na fila quando envia)
            'SIMULADO' => self::t('sit.simulado', 'Simulado (não enviado)', 'Simulated (not sent)', 'Simulado (no enviado)'), 'NA_FILA' => self::t('sit.na_fila', 'Na fila de envio', 'In the sending queue', 'En la cola de envío')];
    }

    public static function categorias(): array
    {
        return ['INVALIDO' => [self::t('cat.invalido', 'Inválido', 'Invalid', 'Inválido'), 'text-bg-danger'],
            'AVISO' => [self::t('cat.aviso', 'Aviso', 'Warning', 'Aviso'), 'text-bg-warning'],
            'CORRECAO' => [self::t('cat.correcao', 'Correção', 'Fix', 'Corrección'), 'text-bg-info']];
    }

    /** Assunto para a tela: sem as marcas HTML que o legado gravava (ex.: "<b>Email sem dados</b>:::Sr Fornecedor") e sem ":::". */
    public static function assuntoTela(?string $assunto): string
    {
        $a = html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], ' ', (string)$assunto)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $a = (string)preg_replace('/\s*:{3,}\s*/u', ' — ', $a);
        return trim((string)preg_replace('/\s+/u', ' ', $a), " —\t\n");
    }

    /** Descrição de um tipo de saneamento no idioma do usuário. */
    public static function descricao(array $tipo): string
    {
        $i = IdiomaService::idioma();
        return (string)($tipo['descricao_' . $i] ?? '') !== '' ? (string)$tipo['descricao_' . $i] : (string)($tipo['descricao_pt'] ?? $tipo['codigo'] ?? '');
    }
}
