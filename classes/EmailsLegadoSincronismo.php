<?php
declare(strict_types=1);

/*
 * E-mails enviados do legado → banco de cada empresa do greenportal, com SANEAMENTO antes da gravação (migração 426, 28/11/2026;
 * decisões do usuário: uma tabela por empresa; a carga e o sincronismo saneiam antes de gravar e ligam cada e-mail aos tipos
 * de saneamento encontrados).
 *
 * Origem (só leitura): green_universal.emails_enviados (MyISAM, latin1, todas as empresas; EMPRESA = banco do legado).
 * Destino (em cada g*_dbp, InnoDB, utf8mb4):
 *   emails_enviados ............ uma linha por e-mail distinto (assinatura = empresa do legado + destinatário + assunto + corpo):
 *                                módulo, situação do último envio, nº de envios, primeiro e último envio, saneamento (resumo) e "válido";
 *                                origem LEGADO (e GREENPORTAL para os e-mails que o greenportal enviar, ligados à email_fila);
 *   emails_enviados_envios ..... cada envio original (data, código e situação no legado);
 *   emails_saneamento_tipos .... catálogo dos tipos de saneamento: categoria INVALIDO (tira o e-mail dos válidos), AVISO ou CORRECAO;
 *   emails_enviados_saneamento . ligação e-mail × tipo, com detalhe (ex.: "12 envios", "3 dias com mais de um envio");
 *   emails_sinc_legado ......... até qual código do legado já foi lido, por banco do legado.
 *   Procedures: sp_emails_saneamento_tipos_garantir, sp_emails_enviados_importar (lote JSON), sp_emails_enviados_totais
 *   (envios, datas, tipos derivados dos envios, resumo e "válido"), sp_emails_sinc_marcar.
 *
 * Etapa de saneamento (antes de gravar, em PHP, linha a linha):
 *   textos: bytes → UTF-8 (UTF-8 válido fica; o resto Windows-1252; dupla/tripla codificação desfeita) ............ ACENTOS_CORRIGIDOS
 *           acento que o legado já trocou por "?" ("N?o") .......................................................... ACENTOS_PERDIDOS
 *           corpo HTML sem <script>, <iframe>, <object>, <embed>, atributos on…= e javascript: (visualização segura) .. HTML_SANEADO
 *   destinatário: espaços e maiúsculas tirados ................................................................ DESTINATARIO_NORMALIZADO
 *           gmail.com.br → gmail.com ............................................................................. DOMINIO_CORRIGIDO
 *           vazio / nenhum endereço válido / mais de um endereço ....... DESTINATARIO_VAZIO / DESTINATARIO_INVALIDO / VARIOS_DESTINATARIOS
 *           parte dos endereços inválida (os outros receberam; aviso, 28/11) ......................... DESTINATARIO_PARCIAL_INVALIDO
 *           usuário inativo no portal / não é usuário nem participante das listas de NC ...... DESTINATARIO_INATIVO / DESTINATARIO_EXTERNO
 *   remetente inválido ....................................................................................... REMETENTE_INVALIDO
 *   conteúdo: "Email sem dados" / teste / sem assunto / sem texto / cortado em 5.000 caracteres
 *                                                          SEM_DADOS / TESTE / ASSUNTO_VAZIO / CORPO_VAZIO / CORPO_CORTADO
 * Depois de gravar (procedure, por faixas de e-mails, sem agrupamentos grandes — o C:\Windows\TEMP do servidor encheu em 27/11):
 *   REPETIDO (mais de um envio), REPETIDO_MESMO_DIA (mais de um envio no mesmo dia: falha do controle do legado),
 *   NAO_ENVIADO / ERRO_ENVIO (situação do último envio), DATA_INVALIDA (nenhum envio com data).
 *   Válido = nenhum tipo da categoria INVALIDO.
 * Sincronismo (scripts\sincronizar-fo-legado.php, todo dia; carga inicial pela migração 426, mesma rotina): só os códigos novos
 * (índice EMPRESA, CODEMAIL do legado) + releitura dos últimos 7 dias (índice EMPRESA, DATA_ENVIO); não duplica; empresa nova
 * começa do zero. Se a execução parar, a próxima continua de onde parou e refaz os totais pendentes.
 */
final class EmailsLegadoSincronismo
{
    public const VERSAO = '426.2';      // versão do saneamento: mudou → o sincronismo relê o legado (sem duplicar)
    public const ESTRUTURA = '427.2';     // versão das tabelas/índices/procedures/views: mudou → só recria a estrutura
    private const LIMITE_LEVE = 50000;  // acima disso, índices novos só pela migração 427 (demoram e usam o tmpdir do MySQL)
    private const BLOCO = 2000;
    private const LOTE = 400;
    private const FAIXA_TOTAIS = 20000;
    private const DIAS_RELEITURA = 7;

    /** codigo => [categoria, ordem, pt, en, es] */
    public const TIPOS = [
        'SEM_DADOS' => ['INVALIDO', 10, 'E-mail sem dados (o legado enviou sem conteúdo)', 'E-mail without data (sent empty by the legacy system)', 'Correo sin datos (el sistema anterior lo envió vacío)'],
        'TESTE' => ['INVALIDO', 11, 'Envio de teste', 'Test sending', 'Envío de prueba'],
        'DESTINATARIO_VAZIO' => ['INVALIDO', 12, 'Sem destinatário', 'No recipient', 'Sin destinatario'],
        'DESTINATARIO_INVALIDO' => ['INVALIDO', 13, 'Nenhum endereço de e-mail válido', 'No valid e-mail address', 'Ninguna dirección de correo válida'],
        'NAO_ENVIADO' => ['INVALIDO', 14, 'Não foi enviado (ficou na fila do legado)', 'Not sent (stayed in the legacy queue)', 'No enviado (quedó en la cola del sistema anterior)'],
        'ERRO_ENVIO' => ['INVALIDO', 15, 'Erro no envio', 'Sending error', 'Error en el envío'],
        'CORPO_VAZIO' => ['INVALIDO', 16, 'Sem texto', 'No text', 'Sin texto'],
        'REPETIDO' => ['AVISO', 20, 'Enviado mais de uma vez com o mesmo conteúdo', 'Sent more than once with the same content', 'Enviado más de una vez con el mismo contenido'],
        'REPETIDO_MESMO_DIA' => ['AVISO', 21, 'Repetido no mesmo dia (falha do controle do legado)', 'Repeated on the same day (legacy control failure)', 'Repetido el mismo día (falla del control del sistema anterior)'],
        'VARIOS_DESTINATARIOS' => ['AVISO', 22, 'Mais de um destinatário no mesmo envio', 'More than one recipient in the same sending', 'Más de un destinatario en el mismo envío'],
        'DESTINATARIO_PARCIAL_INVALIDO' => ['AVISO', 30, 'Algum destinatário com endereço inválido (os outros receberam)', 'Some recipient with an invalid address (the others received it)', 'Algún destinatario con dirección inválida (los otros lo recibieron)'],
        'DESTINATARIO_INATIVO' => ['AVISO', 23, 'Destinatário é usuário inativo no portal (na data da carga)', 'Recipient is an inactive portal user (at load time)', 'Destinatario es usuario inactivo del portal (en la fecha de la carga)'],
        'DESTINATARIO_EXTERNO' => ['AVISO', 24, 'Destinatário não é usuário nem participante do portal', 'Recipient is neither a portal user nor a participant', 'Destinatario no es usuario ni participante del portal'],
        'REMETENTE_INVALIDO' => ['AVISO', 25, 'Remetente com endereço inválido', 'Sender with invalid address', 'Remitente con dirección inválida'],
        'ASSUNTO_VAZIO' => ['AVISO', 26, 'Sem assunto', 'No subject', 'Sin asunto'],
        'CORPO_CORTADO' => ['AVISO', 27, 'Texto cortado em 5.000 caracteres no legado', 'Text cut at 5,000 characters by the legacy system', 'Texto cortado en 5.000 caracteres en el sistema anterior'],
        'ACENTOS_PERDIDOS' => ['AVISO', 28, 'Acentos perdidos no legado (trocados por "?")', 'Accents lost in the legacy system (replaced by "?")', 'Acentos perdidos en el sistema anterior (cambiados por "?")'],
        'DATA_INVALIDA' => ['AVISO', 29, 'Sem data de envio válida', 'No valid sending date', 'Sin fecha de envío válida'],
        'ACENTOS_CORRIGIDOS' => ['CORRECAO', 40, 'Acentos corrigidos (codificação dupla do legado)', 'Accents fixed (legacy double encoding)', 'Acentos corregidos (codificación doble del sistema anterior)'],
        'DESTINATARIO_NORMALIZADO' => ['CORRECAO', 41, 'Espaços e maiúsculas tirados do endereço', 'Spaces and capitals removed from the address', 'Espacios y mayúsculas quitados de la dirección'],
        'DOMINIO_CORRIGIDO' => ['CORRECAO', 42, 'Domínio corrigido (gmail.com.br → gmail.com)', 'Domain fixed (gmail.com.br → gmail.com)', 'Dominio corregido (gmail.com.br → gmail.com)'],
        'HTML_SANEADO' => ['CORRECAO', 43, 'Scripts e comandos tirados do texto (visualização segura)', 'Scripts and commands removed from the text (safe preview)', 'Scripts y comandos quitados del texto (vista segura)'],
    ];
    private const DERIVADOS = ['REPETIDO', 'REPETIDO_MESMO_DIA', 'NAO_ENVIADO', 'ERRO_ENVIO', 'DATA_INVALIDA'];
    private const MOD = ['nc' => 'Não Conformidade', 'não conformidade' => 'Não Conformidade', 'nao conformidade' => 'Não Conformidade',
        'documentos licenciatorios' => 'Licenças', 'documentos licenciatórios' => 'Licenças', 'homologação de fornecedores' => 'Homologação',
        'homologacao de fornecedores' => 'Homologação', 'fornecedor' => 'Homologação', 'requisitos legais' => 'Legal', 'requisito legal' => 'Legal',
        'medição e monitoramento' => 'Medição', 'medicao e monitoramento' => 'Medição', 'help desk' => 'Help Desk', 'objetivos e metas' => 'Objetivos e Metas',
        'documentos' => 'Documentos', 'ged' => 'GED', 'near miss' => 'Near Miss', 'eventos' => 'Eventos', 'credenciais' => 'Acesso'];
    private const MOJI = '/[ÂÃ][\x{0080}-\x{00BF}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}\x{2013}\x{2014}\x{2018}-\x{201E}\x{2020}-\x{2022}\x{2026}\x{2030}\x{2039}\x{203A}\x{20AC}\x{2122}]/u';
    private const COLS = 'CODEMAIL, EMPRESA, CAST(de AS BINARY) de, CAST(denome AS BINARY) denome, CAST(para AS BINARY) para, CAST(paranome AS BINARY) paranome,
        CAST(transacao AS BINARY) transacao, CAST(assunto AS BINARY) assunto, CAST(corpo AS BINARY) corpo, DATA_ENVIO, CAST(STATUSENVIO AS BINARY) STATUSENVIO,
        ENVIADO, DATAHORAENVIO, CAST(repeticao AS BINARY) repeticao';

    private static function q(string $n): string { return '`' . str_replace('`', '``', $n) . '`'; }

    private static function existe(PDO $pdo, string $db, string $obj, string $tipo = 'TABLE'): bool
    {
        $sql = $tipo === 'PROCEDURE'
            ? "SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? AND ROUTINE_NAME = ? AND ROUTINE_TYPE = 'PROCEDURE'"
            : ($tipo === 'COLUMN' ? 'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND CONCAT(TABLE_NAME, ".", COLUMN_NAME) = ?'
                : 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
        $s = $pdo->prepare($sql); $s->execute([$db, $obj]); $n = (int)$s->fetchColumn(); $s->closeCursor();
        return $n > 0;
    }

    /** Versão da estrutura gravada no comentário da procedure de importação ('' = anterior à 427). */
    public static function estruturaVersao(PDO $pdo, string $banco): string
    {
        $s = $pdo->prepare("SELECT ROUTINE_COMMENT FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? AND ROUTINE_NAME = 'sp_emails_enviados_importar'");
        $s->execute([$banco]); $c = (string)$s->fetchColumn(); $s->closeCursor();
        return preg_match('/estrutura (\S+)/', $c, $m) ? $m[1] : '';
    }

    /**
     * Cria/atualiza tabelas, catálogo de tipos, procedures e views no banco da empresa (idempotente).
     * $pesado = true cria também os índices de pesquisa em tabelas grandes (migração 427); senão eles só são criados em tabelas
     * pequenas e o que faltar volta na lista (pendências).
     */
    public static function estrutura(PDO $pdo, string $banco, bool $pesado = false): array
    {
        if (!preg_match('/^g[a-z0-9_]+_dbp$/i', $banco)) throw new InvalidArgumentException('banco inválido: ' . $banco);
        $b = self::q($banco);
        $cs = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $U = 'COLLATE utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`emails_enviados` (
          `codemail` BIGINT NOT NULL AUTO_INCREMENT, `assinatura` CHAR(40) NOT NULL, `origem` VARCHAR(12) NOT NULL DEFAULT 'LEGADO',
          `empresa_legado` VARCHAR(100) NULL, `codemail_fila` BIGINT NULL,
          `de` VARCHAR(255) NULL, `de_nome` VARCHAR(255) NULL, `para` VARCHAR(500) NULL, `para_nome` VARCHAR(255) NULL,
          `transacao` VARCHAR(1000) NULL, `modulo` VARCHAR(100) NULL, `assunto` VARCHAR(500) NULL, `corpo` MEDIUMTEXT NULL, `repeticao` VARCHAR(100) NULL,
          `situacao` VARCHAR(12) NOT NULL DEFAULT 'ENVIADO', `status_legado` VARCHAR(500) NULL,
          `qtd_envios` INT NOT NULL DEFAULT 0, `primeiro_envio` DATETIME NULL, `ultimo_envio` DATETIME NULL,
          `saneamento` VARCHAR(500) NULL, `valido` TINYINT NOT NULL DEFAULT 1,
          `migrado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`codemail`), UNIQUE KEY `ux_emails_assinatura` (`assinatura`), KEY `ix_emails_data` (`ultimo_envio`),
          KEY `ix_emails_para` (`para`(120), `ultimo_envio`), KEY `ix_emails_modulo` (`modulo`, `ultimo_envio`), KEY `ix_emails_valido` (`valido`, `situacao`, `ultimo_envio`),
          KEY `ix_emails_fila` (`codemail_fila`)
        ) $cs");
        // atualização da 426.1 → 426.2 (se a carga já tinha começado com a versão anterior)
        $s = $pdo->prepare("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'emails_enviados' AND COLUMN_NAME = 'saneamento'");
        $s->execute([$banco]); $tam = (int)$s->fetchColumn(); $s->closeCursor();
        if ($tam > 0 && $tam < 500) $pdo->exec("ALTER TABLE $b.`emails_enviados` MODIFY `saneamento` VARCHAR(500) NULL");
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`emails_enviados_envios` (
          `codenvio` BIGINT NOT NULL AUTO_INCREMENT, `codemail` BIGINT NOT NULL, `empresa_legado` VARCHAR(100) NULL, `codemail_legado` INT NOT NULL DEFAULT 0,
          `enviado_em` DATETIME NOT NULL DEFAULT '1000-01-01 00:00:00', `situacao` VARCHAR(12) NULL, `status_legado` VARCHAR(200) NULL,
          PRIMARY KEY (`codenvio`), UNIQUE KEY `ux_envio` (`codemail`, `empresa_legado`, `codemail_legado`, `enviado_em`), KEY `ix_envio_data` (`enviado_em`)
        ) $cs");
        if (!self::existe($pdo, $banco, 'emails_enviados_envios.situacao', 'COLUMN')) $pdo->exec("ALTER TABLE $b.`emails_enviados_envios` ADD COLUMN `situacao` VARCHAR(12) NULL AFTER `enviado_em`");
        // 427: remetente, transação e repetição de cada envio (NULL = igual ao do e-mail; só fica preenchido quando o envio foi diferente)
        foreach (['de' => 'VARCHAR(255)', 'transacao' => 'VARCHAR(1000)', 'repeticao' => 'VARCHAR(100)'] as $col => $tipo)
            if (!self::existe($pdo, $banco, "emails_enviados_envios.$col", 'COLUMN')) $pdo->exec("ALTER TABLE $b.`emails_enviados_envios` ADD COLUMN `$col` $tipo NULL");
        // 427: um endereço por linha (pesquisa por destinatário e por domínio)
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`emails_enviados_destinatarios` (
          `codemail` BIGINT NOT NULL, `email` VARCHAR(255) NOT NULL, `dominio` VARCHAR(150) NULL,
          PRIMARY KEY (`codemail`, `email`), KEY `ix_dest_email` (`email`, `codemail`), KEY `ix_dest_dominio` (`dominio`, `codemail`),
          CONSTRAINT `fk_dest_email` FOREIGN KEY (`codemail`) REFERENCES `emails_enviados` (`codemail`) ON DELETE CASCADE
        ) $cs");
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`emails_saneamento_tipos` (
          `codigo` VARCHAR(40) NOT NULL, `categoria` VARCHAR(10) NOT NULL, `ordem` INT NOT NULL DEFAULT 0,
          `descricao_pt` VARCHAR(255) NOT NULL, `descricao_en` VARCHAR(255) NULL, `descricao_es` VARCHAR(255) NULL, `ativo` TINYINT NOT NULL DEFAULT 1,
          PRIMARY KEY (`codigo`)
        ) $cs");
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`emails_enviados_saneamento` (
          `codemail` BIGINT NOT NULL, `codigo` VARCHAR(40) NOT NULL, `detalhe` VARCHAR(255) NULL, `registrado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`codemail`, `codigo`), KEY `ix_saneamento_tipo` (`codigo`, `codemail`),
          CONSTRAINT `fk_saneamento_email` FOREIGN KEY (`codemail`) REFERENCES `emails_enviados` (`codemail`) ON DELETE CASCADE,
          CONSTRAINT `fk_saneamento_tipo` FOREIGN KEY (`codigo`) REFERENCES `emails_saneamento_tipos` (`codigo`)
        ) $cs");
        $pdo->exec("CREATE TABLE IF NOT EXISTS $b.`emails_sinc_legado` (
          `empresa_legado` VARCHAR(100) NOT NULL, `ultimo_codemail` BIGINT NOT NULL DEFAULT -1, `linhas_lidas` BIGINT NOT NULL DEFAULT 0, `status` VARCHAR(20) NOT NULL DEFAULT 'PENDENTE',
          `totais_desde` BIGINT NULL, `iniciado_em` DATETIME NULL, `concluido_em` DATETIME NULL, `versao` VARCHAR(20) NULL, `resumo` JSON NULL, PRIMARY KEY (`empresa_legado`)
        ) $cs");
        if (!self::existe($pdo, $banco, 'emails_sinc_legado.totais_desde', 'COLUMN')) $pdo->exec("ALTER TABLE $b.`emails_sinc_legado` ADD COLUMN `totais_desde` BIGINT NULL AFTER `status`");

        // catálogo de tipos (gravado pela procedure)
        $valores = [];
        foreach (self::TIPOS as $cod => [$cat, $ord, $pt, $en, $es]) $valores[] = '(' . implode(', ', array_map([$pdo, 'quote'], [$cod, $cat])) . ", $ord, " . implode(', ', array_map([$pdo, 'quote'], [$pt, $en, $es])) . ')';
        $pdo->exec("DROP PROCEDURE IF EXISTS $b.`sp_emails_saneamento_tipos_garantir`");
        $pdo->exec("CREATE PROCEDURE $b.`sp_emails_saneamento_tipos_garantir`()
         BEGIN
           INSERT INTO `emails_saneamento_tipos` (`codigo`, `categoria`, `ordem`, `descricao_pt`, `descricao_en`, `descricao_es`) VALUES " . implode(",\n", $valores) . "
           ON DUPLICATE KEY UPDATE `categoria` = VALUES(`categoria`), `ordem` = VALUES(`ordem`), `descricao_pt` = VALUES(`descricao_pt`),
             `descricao_en` = VALUES(`descricao_en`), `descricao_es` = VALUES(`descricao_es`);
         END");
        $pdo->exec("CALL $b.`sp_emails_saneamento_tipos_garantir`()");

        $pdo->exec("DROP PROCEDURE IF EXISTS $b.`sp_emails_enviados_importar`");
        $pdo->exec("CREATE PROCEDURE $b.`sp_emails_enviados_importar`(IN p_lote JSON) COMMENT 'estrutura " . self::ESTRUTURA . "'
         BEGIN
           INSERT INTO `emails_enviados` (`assinatura`, `origem`, `empresa_legado`, `de`, `de_nome`, `para`, `para_nome`, `transacao`, `modulo`, `assunto`, `corpo`,
                  `repeticao`, `situacao`, `status_legado`, `qtd_envios`, `primeiro_envio`, `ultimo_envio`)
           SELECT * FROM (SELECT j.assinatura $U, 'LEGADO', j.empresa_legado $U, j.de $U, j.de_nome $U, j.para $U, j.para_nome $U, j.transacao $U, j.modulo $U,
                  j.assunto $U, j.corpo $U, j.repeticao $U AS repeticao, j.situacao $U AS situacao, j.status_legado $U AS status_legado, 0, j.enviado_em AS e_ini, j.enviado_em AS e_fim
             FROM JSON_TABLE(p_lote, '\$[*]' COLUMNS (
               assinatura CHAR(40) PATH '\$.a', empresa_legado VARCHAR(100) PATH '\$.el', de VARCHAR(255) PATH '\$.de', de_nome VARCHAR(255) PATH '\$.dn',
               para VARCHAR(500) PATH '\$.pa', para_nome VARCHAR(255) PATH '\$.pn', transacao VARCHAR(1000) PATH '\$.tr', modulo VARCHAR(100) PATH '\$.mo',
               assunto VARCHAR(500) PATH '\$.as', corpo MEDIUMTEXT PATH '\$.co', repeticao VARCHAR(100) PATH '\$.re', situacao VARCHAR(12) PATH '\$.si',
               status_legado VARCHAR(500) PATH '\$.st', enviado_em DATETIME PATH '\$.em')) j) n
           ON DUPLICATE KEY UPDATE
             `primeiro_envio` = IF(n.e_ini IS NOT NULL AND (`emails_enviados`.`primeiro_envio` IS NULL OR n.e_ini < `emails_enviados`.`primeiro_envio`), n.e_ini, `emails_enviados`.`primeiro_envio`),
             `situacao` = IF(n.e_fim IS NOT NULL AND (`emails_enviados`.`ultimo_envio` IS NULL OR n.e_fim >= `emails_enviados`.`ultimo_envio`), n.situacao, `emails_enviados`.`situacao`),
             `status_legado` = IF(n.e_fim IS NOT NULL AND (`emails_enviados`.`ultimo_envio` IS NULL OR n.e_fim >= `emails_enviados`.`ultimo_envio`), n.status_legado, `emails_enviados`.`status_legado`),
             `repeticao` = IF(n.e_fim IS NOT NULL AND (`emails_enviados`.`ultimo_envio` IS NULL OR n.e_fim >= `emails_enviados`.`ultimo_envio`), n.repeticao, `emails_enviados`.`repeticao`),
             `ultimo_envio` = IF(n.e_fim IS NOT NULL AND (`emails_enviados`.`ultimo_envio` IS NULL OR n.e_fim > `emails_enviados`.`ultimo_envio`), n.e_fim, `emails_enviados`.`ultimo_envio`);
           INSERT IGNORE INTO `emails_enviados_envios` (`codemail`, `empresa_legado`, `codemail_legado`, `enviado_em`, `situacao`, `status_legado`, `de`, `transacao`, `repeticao`)
           SELECT e.`codemail`, j.empresa_legado $U, COALESCE(j.codemail_legado, 0), COALESCE(j.enviado_em, '1000-01-01 00:00:00'), j.situacao $U, LEFT(j.status_legado $U, 200),
                  NULLIF(j.de $U, e.`de`), NULLIF(j.transacao $U, e.`transacao`), NULLIF(j.repeticao $U, e.`repeticao`)
             FROM JSON_TABLE(p_lote, '\$[*]' COLUMNS (assinatura CHAR(40) PATH '\$.a', empresa_legado VARCHAR(100) PATH '\$.el', codemail_legado INT PATH '\$.cg',
                  enviado_em DATETIME PATH '\$.em', situacao VARCHAR(12) PATH '\$.si', status_legado VARCHAR(500) PATH '\$.st',
                  de VARCHAR(255) PATH '\$.de', transacao VARCHAR(1000) PATH '\$.tr', repeticao VARCHAR(100) PATH '\$.re')) j
             JOIN `emails_enviados` e ON e.`assinatura` = j.assinatura $U;
           -- destinatários (um endereço por linha)
           INSERT IGNORE INTO `emails_enviados_destinatarios` (`codemail`, `email`, `dominio`)
           SELECT e.`codemail`, d.email $U, IF(LOCATE('@', d.email) > 0, LEFT(SUBSTRING_INDEX(d.email $U, '@', -1), 150), NULL)
             FROM JSON_TABLE(p_lote, '\$[*]' COLUMNS (assinatura CHAR(40) PATH '\$.a', NESTED PATH '\$.pl[*]' COLUMNS (email VARCHAR(255) PATH '\$'))) d
             JOIN `emails_enviados` e ON e.`assinatura` = d.assinatura $U
            WHERE d.email IS NOT NULL AND d.email <> '';
           -- tipos de saneamento encontrados antes da gravação (ligação e-mail × tipo)
           INSERT IGNORE INTO `emails_enviados_saneamento` (`codemail`, `codigo`, `detalhe`)
           SELECT e.`codemail`, t.`codigo`, s.detalhe $U
             FROM JSON_TABLE(p_lote, '\$[*]' COLUMNS (assinatura CHAR(40) PATH '\$.a',
                  NESTED PATH '\$.sx[*]' COLUMNS (codigo VARCHAR(40) PATH '\$.c', detalhe VARCHAR(255) PATH '\$.d'))) s
             JOIN `emails_enviados` e ON e.`assinatura` = s.assinatura $U
             JOIN `emails_saneamento_tipos` t ON t.`codigo` = s.codigo $U
            WHERE s.codigo IS NOT NULL;
         END");
        $D = "'" . implode("', '", self::DERIVADOS) . "'";
        $pdo->exec("DROP PROCEDURE IF EXISTS $b.`sp_emails_enviados_totais`");
        $pdo->exec("CREATE PROCEDURE $b.`sp_emails_enviados_totais`(IN p_desde_codenvio BIGINT, IN p_de BIGINT, IN p_ate BIGINT)
         BEGIN
           DROP TEMPORARY TABLE IF EXISTS `tmp_emails_tocados`;
           CREATE TEMPORARY TABLE `tmp_emails_tocados` (`codemail` BIGINT NOT NULL PRIMARY KEY) ENGINE=MEMORY;
           IF p_desde_codenvio > 0 THEN
             INSERT IGNORE INTO `tmp_emails_tocados` SELECT `codemail` FROM `emails_enviados_envios` WHERE `codenvio` > p_desde_codenvio;
           ELSE
             INSERT IGNORE INTO `tmp_emails_tocados` SELECT `codemail` FROM `emails_enviados` WHERE `codemail` BETWEEN p_de AND p_ate AND `origem` = 'LEGADO';
           END IF;
           UPDATE `emails_enviados` e JOIN (SELECT v.`codemail`, COUNT(*) n, MIN(NULLIF(v.`enviado_em`, '1000-01-01 00:00:00')) ini, MAX(NULLIF(v.`enviado_em`, '1000-01-01 00:00:00')) fim
                  FROM `emails_enviados_envios` v JOIN `tmp_emails_tocados` t ON t.`codemail` = v.`codemail` GROUP BY v.`codemail`) x ON x.`codemail` = e.`codemail`
              SET e.`qtd_envios` = x.n, e.`primeiro_envio` = x.ini, e.`ultimo_envio` = x.fim;
           -- tipos derivados dos envios: refeitos a cada execução
           DELETE s FROM `emails_enviados_saneamento` s JOIN `tmp_emails_tocados` t ON t.`codemail` = s.`codemail` WHERE s.`codigo` IN ($D);
           INSERT IGNORE INTO `emails_enviados_saneamento` (`codemail`, `codigo`, `detalhe`)
           SELECT e.`codemail`, 'REPETIDO', CONCAT(e.`qtd_envios`, ' envios') FROM `emails_enviados` e JOIN `tmp_emails_tocados` t ON t.`codemail` = e.`codemail` WHERE e.`qtd_envios` > 1;
           INSERT IGNORE INTO `emails_enviados_saneamento` (`codemail`, `codigo`, `detalhe`)
           SELECT d.`codemail`, 'REPETIDO_MESMO_DIA', CONCAT(COUNT(*), ' dia(s) com mais de um envio; até ', MAX(d.n), ' no mesmo dia')
             FROM (SELECT v.`codemail`, DATE(v.`enviado_em`) dia, COUNT(*) n FROM `emails_enviados_envios` v JOIN `tmp_emails_tocados` t ON t.`codemail` = v.`codemail`
                    WHERE v.`enviado_em` > '1000-01-01 00:00:00' GROUP BY v.`codemail`, DATE(v.`enviado_em`) HAVING COUNT(*) > 1) d GROUP BY d.`codemail`;
           INSERT IGNORE INTO `emails_enviados_saneamento` (`codemail`, `codigo`, `detalhe`)
           SELECT e.`codemail`, IF(e.`situacao` = 'ERRO', 'ERRO_ENVIO', 'NAO_ENVIADO'), LEFT(e.`status_legado`, 255)
             FROM `emails_enviados` e JOIN `tmp_emails_tocados` t ON t.`codemail` = e.`codemail` WHERE e.`situacao` IN ('ERRO', 'NAO_ENVIADO');
           INSERT IGNORE INTO `emails_enviados_saneamento` (`codemail`, `codigo`, `detalhe`)
           SELECT e.`codemail`, 'DATA_INVALIDA', NULL FROM `emails_enviados` e JOIN `tmp_emails_tocados` t ON t.`codemail` = e.`codemail` WHERE e.`ultimo_envio` IS NULL;
           -- resumo e válido
           UPDATE `emails_enviados` e JOIN `tmp_emails_tocados` t ON t.`codemail` = e.`codemail`
              SET e.`saneamento` = (SELECT LEFT(GROUP_CONCAT(s.`codigo` ORDER BY k.`ordem` SEPARATOR ','), 500) FROM `emails_enviados_saneamento` s
                                    JOIN `emails_saneamento_tipos` k ON k.`codigo` = s.`codigo` WHERE s.`codemail` = e.`codemail`),
                  e.`valido` = IF(EXISTS (SELECT 1 FROM `emails_enviados_saneamento` s JOIN `emails_saneamento_tipos` k ON k.`codigo` = s.`codigo`
                                          WHERE s.`codemail` = e.`codemail` AND k.`categoria` = 'INVALIDO'), 0, 1);
           SELECT COUNT(*) AS tocados FROM `tmp_emails_tocados`;
           DROP TEMPORARY TABLE IF EXISTS `tmp_emails_tocados`;
         END");
        $pdo->exec("DROP PROCEDURE IF EXISTS $b.`sp_emails_sinc_marcar`");
        $pdo->exec("CREATE PROCEDURE $b.`sp_emails_sinc_marcar`(IN p_empresa VARCHAR(100) CHARSET utf8mb4 $U, IN p_ultimo BIGINT, IN p_lidas BIGINT,
                    IN p_status VARCHAR(20) CHARSET utf8mb4 $U, IN p_totais_desde BIGINT, IN p_versao VARCHAR(20) CHARSET utf8mb4 $U, IN p_resumo JSON)
         BEGIN
           INSERT INTO `emails_sinc_legado` (`empresa_legado`, `ultimo_codemail`, `linhas_lidas`, `status`, `totais_desde`, `iniciado_em`, `concluido_em`, `versao`, `resumo`)
           VALUES (p_empresa, p_ultimo, p_lidas, p_status, p_totais_desde, NOW(), IF(p_status = 'CONCLUIDA', NOW(), NULL), p_versao, p_resumo)
           ON DUPLICATE KEY UPDATE `ultimo_codemail` = p_ultimo, `linhas_lidas` = p_lidas, `status` = p_status, `totais_desde` = p_totais_desde, `versao` = p_versao,
             `iniciado_em` = IF(p_status = 'INICIADA' OR `iniciado_em` IS NULL, NOW(), `iniciado_em`),
             `concluido_em` = IF(p_status = 'CONCLUIDA', NOW(), `concluido_em`), `resumo` = COALESCE(p_resumo, `resumo`);
         END");
        // 427.2: troca um tipo de saneamento por outro em e-mails escolhidos e refaz o resumo e o "válido" deles
        $pdo->exec("DROP PROCEDURE IF EXISTS $b.`sp_emails_saneamento_trocar`");
        $pdo->exec("CREATE PROCEDURE $b.`sp_emails_saneamento_trocar`(IN p_lote JSON, IN p_de VARCHAR(40) CHARSET utf8mb4 $U, IN p_para VARCHAR(40) CHARSET utf8mb4 $U)
         BEGIN
           DELETE s FROM `emails_enviados_saneamento` s
             JOIN JSON_TABLE(p_lote, '\$[*]' COLUMNS (c BIGINT PATH '\$.c')) j ON s.`codemail` = j.c
            WHERE s.`codigo` = p_de;
           INSERT IGNORE INTO `emails_enviados_saneamento` (`codemail`, `codigo`, `detalhe`)
           SELECT j.c, p_para, j.d $U FROM JSON_TABLE(p_lote, '\$[*]' COLUMNS (c BIGINT PATH '\$.c', d VARCHAR(255) PATH '\$.d')) j
             JOIN `emails_enviados` e ON e.`codemail` = j.c;
           UPDATE `emails_enviados` e JOIN JSON_TABLE(p_lote, '\$[*]' COLUMNS (c BIGINT PATH '\$.c')) j ON e.`codemail` = j.c
              SET e.`saneamento` = (SELECT LEFT(GROUP_CONCAT(s.`codigo` ORDER BY k.`ordem` SEPARATOR ','), 500) FROM `emails_enviados_saneamento` s
                                    JOIN `emails_saneamento_tipos` k ON k.`codigo` = s.`codigo` WHERE s.`codemail` = e.`codemail`),
                  e.`valido` = IF(EXISTS (SELECT 1 FROM `emails_enviados_saneamento` s JOIN `emails_saneamento_tipos` k ON k.`codigo` = s.`codigo`
                                          WHERE s.`codemail` = e.`codemail` AND k.`categoria` = 'INVALIDO'), 0, 1);
         END");
        // 427: preenchimento dos destinatários e dos campos por envio a partir do que já foi carregado
        $pdo->exec("DROP PROCEDURE IF EXISTS $b.`sp_emails_destinatarios_gravar`");
        $pdo->exec("CREATE PROCEDURE $b.`sp_emails_destinatarios_gravar`(IN p_lote JSON)
         BEGIN
           INSERT IGNORE INTO `emails_enviados_destinatarios` (`codemail`, `email`, `dominio`)
           SELECT e.`codemail`, d.email $U, IF(LOCATE('@', d.email) > 0, LEFT(SUBSTRING_INDEX(d.email $U, '@', -1), 150), NULL)
             FROM JSON_TABLE(p_lote, '\$[*]' COLUMNS (c BIGINT PATH '\$.c', NESTED PATH '\$.e[*]' COLUMNS (email VARCHAR(255) PATH '\$'))) d
             JOIN `emails_enviados` e ON e.`codemail` = d.c
            WHERE d.email IS NOT NULL AND d.email <> '';
         END");
        $pdo->exec("DROP PROCEDURE IF EXISTS $b.`sp_emails_envios_detalhe`");
        $pdo->exec("CREATE PROCEDURE $b.`sp_emails_envios_detalhe`(IN p_lote JSON)
         BEGIN
           UPDATE `emails_enviados_envios` v
             JOIN JSON_TABLE(p_lote, '\$[*]' COLUMNS (el VARCHAR(100) PATH '\$.el', cg INT PATH '\$.cg', em DATETIME PATH '\$.em',
                  de VARCHAR(255) PATH '\$.de', tr VARCHAR(1000) PATH '\$.tr', re VARCHAR(100) PATH '\$.re')) j
               ON v.`empresa_legado` = j.el $U AND v.`codemail_legado` = j.cg AND v.`enviado_em` = COALESCE(j.em, '1000-01-01 00:00:00')
             JOIN `emails_enviados` e ON e.`codemail` = v.`codemail`
              SET v.`de` = NULLIF(j.de $U, e.`de`), v.`transacao` = NULLIF(j.tr $U, e.`transacao`), v.`repeticao` = NULLIF(j.re $U, e.`repeticao`);
           SELECT ROW_COUNT() AS alterados;
         END");
        // 427: views da Caixa de e-mails — uma linha por envio (pesquisa por data) e uma por e-mail distinto
        $pdo->exec("CREATE OR REPLACE VIEW $b.`vw_emails_envios` AS
          SELECT v.`codenvio`, v.`codemail`, NULLIF(v.`enviado_em`, '1000-01-01 00:00:00') AS `enviado_em`, COALESCE(v.`situacao`, e.`situacao`) AS `situacao`,
                 e.`origem`, e.`modulo`, e.`para`, e.`para_nome`, COALESCE(v.`de`, e.`de`) AS `de`, e.`de_nome`, e.`assunto`,
                 COALESCE(v.`transacao`, e.`transacao`) AS `transacao`, COALESCE(v.`repeticao`, e.`repeticao`) AS `repeticao`, v.`status_legado`,
                 v.`codemail_legado`, v.`empresa_legado`, e.`qtd_envios`, e.`primeiro_envio`, e.`ultimo_envio`, e.`valido`, e.`saneamento`, e.`codemail_fila`
            FROM $b.`emails_enviados_envios` v JOIN $b.`emails_enviados` e ON e.`codemail` = v.`codemail`");
        $pdo->exec("CREATE OR REPLACE VIEW $b.`vw_emails_distintos` AS
          SELECT e.`codemail`, e.`origem`, e.`modulo`, e.`para`, e.`para_nome`, e.`de`, e.`de_nome`, e.`assunto`, e.`transacao`, e.`repeticao`, e.`situacao`,
                 e.`status_legado`, e.`qtd_envios`, e.`primeiro_envio`, e.`ultimo_envio`, e.`valido`, e.`saneamento`, e.`empresa_legado`, e.`codemail_fila`, e.`migrado_em`
            FROM $b.`emails_enviados` e");
        // 427: índices de pesquisa (texto completo no assunto e no assunto + texto; envios pelo código do legado)
        $pend = [];
        // contagem real até o limite (o TABLE_ROWS do information_schema fica em cache no MySQL 8 e mostrava 0 numa tabela recém-carregada)
        $linhas = static function (string $t) use ($pdo, $b): int {
            $s = $pdo->query("SELECT COUNT(*) FROM (SELECT 1 FROM $b.`$t` LIMIT " . (self::LIMITE_LEVE + 1) . ') x');
            $n = (int)$s->fetchColumn(); $s->closeCursor(); return $n;
        };
        $temIdx = static function (string $t, string $i) use ($pdo, $banco): bool {
            $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?');
            $s->execute([$banco, $t, $i]); $n = (int)$s->fetchColumn(); $s->closeCursor(); return $n > 0;
        };
        $idx = [['emails_enviados_envios', 'ix_envio_legado', 'ADD KEY `ix_envio_legado` (`empresa_legado`, `codemail_legado`, `enviado_em`)'],
                ['emails_enviados', 'ft_emails_assunto', 'ADD FULLTEXT KEY `ft_emails_assunto` (`assunto`)'],
                ['emails_enviados', 'ft_emails_texto', 'ADD FULLTEXT KEY `ft_emails_texto` (`assunto`, `corpo`)'],
                // 427.1: pesquisa por situação (Erro / Não enviado são poucos: sem o índice, a Caixa percorria todos os envios)
                ['emails_enviados_envios', 'ix_envio_situacao', 'ADD KEY `ix_envio_situacao` (`situacao`, `enviado_em`)'],
                ['emails_enviados', 'ix_emails_situacao', 'ADD KEY `ix_emails_situacao` (`situacao`, `ultimo_envio`)']];
        foreach ($idx as [$t, $i, $ddl]) {
            if ($temIdx($t, $i)) continue;
            if (!$pesado && $linhas($t) > self::LIMITE_LEVE) { $pend[] = "$t.$i"; continue; }
            $pdo->exec("ALTER TABLE $b.`$t` $ddl");
        }
        return $pend;
    }

    /** Endereços de um "para" do legado já saneado (um por item, até 255 caracteres). */
    public static function enderecos(string $para): array
    {
        return array_values(array_unique(array_map(static fn($x) => mb_substr($x, 0, 255), array_filter(preg_split('/[;,]/', $para) ?: [], static fn($x) => $x !== ''))));
    }

    /**
     * 28/11 (427.2): e-mail com vários destinatários e só parte dos endereços inválida deixa de ser Inválido
     * (DESTINATARIO_INVALIDO) e passa a Aviso (DESTINATARIO_PARCIAL_INVALIDO). Refaz só os e-mails com o tipo antigo (poucos), sem
     * reler o legado; rodado pela 427 e em cada sincronismo (não acha nada depois da primeira vez).
     */
    public static function reclassificarDestinatarios(PDO $pdo, string $banco): array
    {
        $b = self::q($banco);
        $s = $pdo->query("SELECT e.codemail, e.para FROM $b.`emails_enviados_saneamento` s JOIN $b.`emails_enviados` e ON e.codemail = s.codemail WHERE s.codigo = 'DESTINATARIO_INVALIDO'");
        $rows = $s->fetchAll(PDO::FETCH_NUM); $s->closeCursor();
        $lote = [];
        foreach ($rows as [$c, $para]) {
            $lista = self::enderecos((string)$para);
            $inv = array_values(array_filter($lista, static fn($x) => !filter_var($x, FILTER_VALIDATE_EMAIL)));
            if ($inv && count($inv) < count($lista)) $lote[] = ['c' => (int)$c, 'd' => mb_substr(implode('; ', $inv), 0, 120)];
        }
        $tr = $pdo->prepare("CALL $b.`sp_emails_saneamento_trocar`(?, ?, ?)");
        foreach (array_chunk($lote, 400) as $ch) { $tr->execute([json_encode($ch, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'DESTINATARIO_INVALIDO', 'DESTINATARIO_PARCIAL_INVALIDO']); $tr->closeCursor(); }
        return ['verificados' => count($rows), 'reclassificados' => count($lote)];
    }

    /** 427: preenche emails_enviados_destinatarios a partir de emails_enviados.para (por faixas de código; não duplica). */
    public static function preencherDestinatarios(PDO $pdo, string $banco, ?callable $progresso = null): array
    {
        $b = self::q($banco); $t0 = microtime(true);
        $s = $pdo->query("SELECT COALESCE(MIN(codemail), 0), COALESCE(MAX(codemail), 0) FROM $b.`emails_enviados`"); [$mi, $ma] = array_map('intval', $s->fetch(PDO::FETCH_NUM)); $s->closeCursor();
        $sel = $pdo->prepare("SELECT codemail, para FROM $b.`emails_enviados` WHERE codemail BETWEEN ? AND ?");
        $gr = $pdo->prepare("CALL $b.`sp_emails_destinatarios_gravar`(?)");
        $n = 0; $k = 0;
        for ($de = $mi; $ma > 0 && $de <= $ma; $de += self::FAIXA_TOTAIS) {
            $sel->execute([$de, $de + self::FAIXA_TOTAIS - 1]); $rows = $sel->fetchAll(PDO::FETCH_NUM); $sel->closeCursor();
            foreach (array_chunk($rows, 1000) as $ch) {
                $lote = [];
                foreach ($ch as [$c, $p]) { $e = self::enderecos((string)$p); if ($e) $lote[] = ['c' => (int)$c, 'e' => $e]; }
                if ($lote) { $gr->execute([json_encode($lote, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]); $gr->closeCursor(); }
                $n += count($ch);
            }
            if ($progresso && ++$k % 10 === 0) $progresso(sprintf('%s: destinatários até o e-mail %d de %d — %.0f s', $banco, $de + self::FAIXA_TOTAIS - 1, $ma, microtime(true) - $t0));
        }
        $s = $pdo->query("SELECT COUNT(*) FROM $b.`emails_enviados_destinatarios`"); $tot = (int)$s->fetchColumn(); $s->closeCursor();
        return ['emails_lidos' => $n, 'enderecos' => $tot, 'tempo_seg' => round(microtime(true) - $t0, 1)];
    }

    /** 427: remetente, transação e repetição de cada envio já carregado (relê só essas colunas do legado; guarda só o que difere do e-mail). */
    public static function preencherDetalheEnvios(PDO $pdo, string $origem, string $banco, ?callable $progresso = null): array
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $origem)) return ['erro' => 'banco do legado inválido'];
        $b = self::q($banco); $t0 = microtime(true); $T = 'green_universal.emails_enviados';
        $minS = $pdo->prepare("SELECT MIN(CODEMAIL) FROM $T WHERE EMPRESA = ? AND CODEMAIL > ?");
        $rngS = $pdo->prepare("SELECT CODEMAIL, DATA_ENVIO, DATAHORAENVIO, CAST(de AS BINARY) de, CAST(transacao AS BINARY) transacao, CAST(repeticao AS BINARY) repeticao
                                 FROM $T WHERE EMPRESA = ? AND CODEMAIL BETWEEN ? AND ?");
        $gr = $pdo->prepare("CALL $b.`sp_emails_envios_detalhe`(?)");
        $ult = 0; $lidas = 0; $alt = 0; $prox = 200000;
        while (true) {
            $minS->execute([$origem, $ult]); $ini = $minS->fetchColumn(); $minS->closeCursor();
            if ($ini === null || $ini === false) break;
            $ini = (int)$ini; $fim = $ini + self::BLOCO - 1;
            $rngS->execute([$origem, $ini, $fim]); $rows = $rngS->fetchAll(PDO::FETCH_ASSOC); $rngS->closeCursor();
            $lote = [];
            foreach ($rows as $r) {
                $c = false;
                $quando = null;
                foreach (['DATAHORAENVIO', 'DATA_ENVIO'] as $k) { $v = trim((string)($r[$k] ?? '')); if ($v !== '' && $v >= '1990-01-01') { $quando = strlen($v) === 10 ? $v . ' 00:00:00' : substr($v, 0, 19); break; } }
                $lote[] = ['el' => $origem, 'cg' => (int)$r['CODEMAIL'], 'em' => $quando, 'de' => mb_substr(self::texto($r['de'], $c), 0, 255),
                           'tr' => mb_substr(self::texto($r['transacao'], $c), 0, 1000), 're' => mb_substr(self::texto($r['repeticao'], $c), 0, 100)];
                if (count($lote) >= self::LOTE) { $gr->execute([json_encode($lote, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]); $alt += (int)$gr->fetchColumn(); $gr->closeCursor(); $lote = []; }
            }
            if ($lote) { $gr->execute([json_encode($lote, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]); $alt += (int)$gr->fetchColumn(); $gr->closeCursor(); }
            $lidas += count($rows);
            $m = $ini; foreach ($rows as $r) if ((int)$r['CODEMAIL'] > $m) $m = (int)$r['CODEMAIL']; $ult = $m;
            if ($progresso && $lidas >= $prox) { $prox += 200000; $progresso(sprintf('%s → %s: detalhe dos envios, %d linhas lidas — %.0f s', $origem, $banco, $lidas, microtime(true) - $t0)); }
        }
        $s = $pdo->query("SELECT COUNT(*) FROM $b.`emails_enviados_envios` WHERE de IS NOT NULL OR transacao IS NOT NULL OR repeticao IS NOT NULL"); $dif = (int)$s->fetchColumn(); $s->closeCursor();
        return ['linhas_lidas' => $lidas, 'envios_diferentes_do_email' => $dif, 'tempo_seg' => round(microtime(true) - $t0, 1)];
    }

    /** Texto do legado (bytes) → UTF-8 limpo. $corrigido fica true quando desfez dupla codificação. */
    public static function texto(?string $b, bool &$corrigido): string
    {
        if ($b === null || $b === '') return '';
        $s = (mb_check_encoding($b, 'UTF-8') && preg_match('/[\x80-\xFF]/', $b)) ? $b : mb_convert_encoding($b, 'UTF-8', 'Windows-1252');
        for ($i = 0; $i < 2 && preg_match(self::MOJI, $s); $i++) {
            $t = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
            if (!is_string($t) || !mb_check_encoding($t, 'UTF-8') || $t === $s) break;
            $s = $t; $corrigido = true;
        }
        return trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', str_replace("\r\n", "\n", $s)));
    }

    /** Corpo HTML seguro para visualizar: sem script/iframe/object/embed, atributos on…= e javascript:. */
    public static function htmlSeguro(string $h, bool &$mudou): string
    {
        $o = $h;
        $h = (string)preg_replace('#<(script|iframe|object|embed)\b[^>]*>.*?</\1\s*>#is', '', $h);
        $h = (string)preg_replace('#<(script|iframe|object|embed)\b[^>]*/?>#i', '', $h);
        $h = (string)preg_replace('#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $h);
        $h = (string)preg_replace('#(href|src)\s*=\s*(["\']?)\s*javascript:[^"\'>\s]*\2#i', '$1="#"', $h);
        $mudou = $mudou || $h !== $o;
        return $h;
    }

    /**
     * Etapa de saneamento de uma linha do legado → linha para o lote. 'sx' = tipos encontrados (código e detalhe).
     * $pessoas: e-mail (minúsculo) => 1 ativo / 0 inativo (usuários do portal e participantes das listas de NC); null = não verifica.
     */
    public static function sanear(array $r, string $empresa, ?array $pessoas = null): array
    {
        $c = false; $tipos = [];
        $add = static function (string $cod, ?string $det = null) use (&$tipos): void { $tipos[$cod] = ['c' => $cod, 'd' => $det !== null ? mb_substr($det, 0, 255) : null]; };
        $de = self::texto($r['de'], $c); $dn = self::texto($r['denome'], $c); $pn = self::texto($r['paranome'], $c);
        $tr = self::texto($r['transacao'], $c); $as = self::texto($r['assunto'], $c); $co = self::texto($r['corpo'], $c);
        $re = self::texto($r['repeticao'], $c); $st = self::texto($r['STATUSENVIO'], $c);
        // destinatário
        $bruto = self::texto($r['para'], $c);
        $pa = strtolower((string)preg_replace('/\s+/', '', $bruto));
        if ($pa !== trim($bruto)) $add('DESTINATARIO_NORMALIZADO');
        if (str_contains($pa, 'gmail.com.br')) { $pa = str_replace('gmail.com.br', 'gmail.com', $pa); $add('DOMINIO_CORRIGIDO'); }
        $lista = array_values(array_filter(preg_split('/[;,]/', $pa) ?: [], static fn($x) => $x !== ''));
        if (!$lista) $add('DESTINATARIO_VAZIO');
        else {
            if (count($lista) > 1) $add('VARIOS_DESTINATARIOS', count($lista) . ' endereços');
            $inv = array_values(array_filter($lista, static fn($x) => !filter_var($x, FILTER_VALIDATE_EMAIL)));
            if ($inv) $add(count($inv) === count($lista) ? 'DESTINATARIO_INVALIDO' : 'DESTINATARIO_PARCIAL_INVALIDO', mb_substr(implode('; ', $inv), 0, 120));
            if ($pessoas !== null) {
                $validos = array_diff($lista, $inv);
                $ext = array_values(array_filter($validos, static fn($x) => !isset($pessoas[$x])));
                $ina = array_values(array_filter($validos, static fn($x) => isset($pessoas[$x]) && $pessoas[$x] === 0));
                if ($ext) $add('DESTINATARIO_EXTERNO');
                if ($ina) $add('DESTINATARIO_INATIVO');
            }
        }
        if ($de !== '' && !filter_var(strtolower((string)preg_replace('/\s+/', '', $de)), FILTER_VALIDATE_EMAIL)) $add('REMETENTE_INVALIDO');
        // conteúdo
        if (stripos($as, 'Email sem dados') !== false || strcasecmp($tr, 'Email sem dados') === 0) $add('SEM_DADOS');
        if (stripos($re, 'TESTE') === 0) $add('TESTE', $re);
        if ($as === '') $add('ASSUNTO_VAZIO');
        $html = false; $co = self::htmlSeguro($co, $html); if ($html) $add('HTML_SANEADO');
        if (trim(strip_tags($co)) === '') $add('CORPO_VAZIO');
        if (strlen((string)$r['corpo']) >= 5000) $add('CORPO_CORTADO');
        $semUrl = (string)preg_replace('#(https?://\S+|(href|src)\s*=\s*("[^"]*"|\'[^\']*\'))#i', ' ', $as . ' ' . $co);
        if (preg_match('/\p{L}\?{1,2}\p{L}/u', $semUrl)) $add('ACENTOS_PERDIDOS');
        if ($c) $add('ACENTOS_CORRIGIDOS');
        // situação deste envio (NAO_ENVIADO / ERRO_ENVIO / REPETIDO / DATA_INVALIDA vêm depois, pela procedure de totais)
        $ok = strtoupper((string)$r['ENVIADO']) === 'S' || stripos($st, 'Enviado com sucesso') === 0;
        $erro = !$ok && (stripos($st, 'Erro') === 0 || stripos($st, 'invalido') !== false || stripos($st, 'desativado') !== false);
        $sit = $ok ? 'ENVIADO' : ($erro ? 'ERRO' : 'NAO_ENVIADO');
        $mod = trim((string)strtok($tr, ','));
        $mod = self::MOD[mb_strtolower($mod)] ?? ($mod !== '' ? mb_substr($mod, 0, 100) : null);
        if ($mod !== null && stripos($mod, 'Email sem dados') !== false) $mod = null;   // o legado gravava o aviso no lugar da transação
        $quando = null;
        foreach (['DATAHORAENVIO', 'DATA_ENVIO'] as $k) { $v = trim((string)($r[$k] ?? '')); if ($v !== '' && $v >= '1990-01-01') { $quando = strlen($v) === 10 ? $v . ' 00:00:00' : substr($v, 0, 19); break; } }
        return ['a' => sha1(strtolower($empresa) . "\x1F" . $pa . "\x1F" . $as . "\x1F" . $co), 'el' => $empresa,
            'de' => mb_substr($de, 0, 255), 'dn' => mb_substr($dn, 0, 255), 'pa' => mb_substr($pa, 0, 500), 'pn' => mb_substr($pn, 0, 255), 'tr' => mb_substr($tr, 0, 1000),
            'mo' => $mod, 'as' => mb_substr($as, 0, 500), 'co' => $co, 're' => mb_substr($re, 0, 100), 'si' => $sit, 'st' => mb_substr($st, 0, 500), 'em' => $quando,
            'sx' => array_values($tipos), 'pl' => self::enderecos($pa), 'cg' => (int)($r['CODEMAIL'] ?? 0)];
    }

    /** E-mails conhecidos no banco da empresa: usuários (ativo) e participantes das listas de NC. */
    private static function pessoas(PDO $pdo, string $destino): ?array
    {
        $p = [];
        $b = self::q($destino);
        $add = static function (string $emails, int $ativo) use (&$p): void {
            foreach (preg_split('/[;,\s]+/', strtolower($emails)) ?: [] as $e) if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) $p[$e] = max($p[$e] ?? 0, $ativo);
        };
        try {
            if (self::existe($pdo, $destino, 'usuarios.email', 'COLUMN'))
                foreach ($pdo->query("SELECT email, ativo FROM $b.`usuarios` WHERE email IS NOT NULL AND email <> ''")->fetchAll(PDO::FETCH_NUM) as [$e, $a]) $add((string)$e, (int)$a === 1 ? 1 : 0);
            if (self::existe($pdo, $destino, 'nc_participantes.EMAIL', 'COLUMN'))
                foreach ($pdo->query("SELECT EMAIL, ATIVO FROM $b.`nc_participantes` WHERE EMAIL IS NOT NULL AND EMAIL <> ''")->fetchAll(PDO::FETCH_NUM) as [$e, $a]) $add((string)$e, (int)$a === 1 ? 1 : 0);
        } catch (Throwable) { return null; }
        return $p ?: null;
    }

    /**
     * Sincroniza os e-mails de um banco do legado ($origem, ex.: green_crown) para o banco da empresa ($destino, ex.: gcrown_dbp).
     * $aplicar = false: só conta o que seria lido. Opções: reiniciar (lê desde o começo, sem duplicar), limite (máximo de linhas
     * nesta execução), progresso (callable(string)).
     */
    public static function sincronizar(PDO $pdo, string $origem, string $destino, bool $aplicar, array $op = []): array
    {
        $t0 = microtime(true);
        try {
            if (!preg_match('/^[A-Za-z0-9_]+$/', $origem) || !preg_match('/^g[a-z0-9_]+_dbp$/i', $destino)) return ['erro' => 'banco inválido'];
            if (!self::existe($pdo, 'green_universal', 'emails_enviados')) return ['status' => 'IGNORADA', 'motivo' => 'green_universal.emails_enviados não existe'];
            $b = self::q($destino);
            $temEstrutura = self::existe($pdo, $destino, 'emails_sinc_legado') && self::existe($pdo, $destino, 'sp_emails_enviados_importar', 'PROCEDURE');
            $ctl = null;
            if ($temEstrutura) { $s = $pdo->prepare("SELECT * FROM $b.`emails_sinc_legado` WHERE empresa_legado = ?"); $s->execute([$origem]); $ctl = $s->fetch(PDO::FETCH_ASSOC) ?: null; $s->closeCursor(); }
            $reiniciar = !empty($op['reiniciar']);
            $ult = ($ctl && !$reiniciar) ? (int)$ctl['ultimo_codemail'] : -1;
            $lidasTotal = ($ctl && !$reiniciar) ? (int)$ctl['linhas_lidas'] : 0;
            $T = 'green_universal.emails_enviados';

            if (!$aplicar) {   // simulação: só conta
                $s = $pdo->prepare("SELECT COUNT(*) FROM $T WHERE EMPRESA = ? AND " . ($ult < 0 ? '1=1' : 'CODEMAIL > ?'));
                $s->execute($ult < 0 ? [$origem] : [$origem, $ult]); $novas = (int)$s->fetchColumn(); $s->closeCursor();
                return ['modo' => 'SIMULACAO', 'estrutura' => $temEstrutura ? 'existe' : 'será criada', 'carga' => $ult < 0 ? 'completa (primeira vez)' : 'incremental', 'linhas_a_ler' => $novas];
            }
            if ($pdo->inTransaction()) return ['erro' => 'chamado dentro de uma transação aberta (a estrutura usa DDL)'];
            $pendEstr = [];
            if (!$temEstrutura || ($ctl['versao'] ?? '') !== self::VERSAO || self::estruturaVersao($pdo, $destino) !== self::ESTRUTURA) $pendEstr = self::estrutura($pdo, $destino);
            if ($ctl && ($ctl['versao'] ?? '') !== self::VERSAO && !$reiniciar) { $ult = -1; $lidasTotal = 0; }   // versão nova do saneamento: relê tudo (sem duplicar)

            // totais pendentes: de uma execução interrompida ou desde o último envio já gravado; carga completa = tudo
            $s = $pdo->query("SELECT COALESCE(MAX(codenvio), 0) FROM $b.`emails_enviados_envios`"); $maxEnvio = (int)$s->fetchColumn(); $s->closeCursor();
            $totaisDesde = $ult < 0 ? 0 : (isset($ctl['totais_desde']) && $ctl['totais_desde'] !== null ? min((int)$ctl['totais_desde'], $maxEnvio) : $maxEnvio);

            $marcar = static function (int $u, int $l, string $st, ?int $desde, ?array $res = null) use ($pdo, $b, $origem): void {
                $s = $pdo->prepare("CALL $b.`sp_emails_sinc_marcar`(?, ?, ?, ?, ?, ?, ?)");
                $s->execute([$origem, $u, $l, $st, $desde, self::VERSAO, $res ? json_encode($res, JSON_UNESCAPED_UNICODE) : null]); $s->closeCursor();
            };
            $gravar = static function (array $lote) use ($pdo, $b): void {
                if (!$lote) return;
                $s = $pdo->prepare("CALL $b.`sp_emails_enviados_importar`(?)");
                $s->execute([json_encode($lote, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]); $s->closeCursor();
            };
            $pessoas = self::pessoas($pdo, $destino);
            $info = ['carga' => $ult < 0 ? 'completa' : 'incremental', 'lidas' => 0, 'releitura_dias' => 0, 'saneamento_na_leitura' => [], 'verifica_destinatario' => $pessoas !== null];
            if ($pendEstr) $info['estrutura_pendente'] = ['indices' => $pendEstr, 'como' => 'rode scripts\\aplicar-migracao-427-emails-pesquisa.php'];
            $prox = 100000;
            $processar = static function (array $linhas) use (&$info, $gravar, $origem, $pessoas): void {
                $lote = [];
                foreach ($linhas as $r) {
                    $x = self::sanear($r, $origem, $pessoas);
                    $info['lidas']++;
                    foreach ($x['sx'] as $t) $info['saneamento_na_leitura'][$t['c']] = ($info['saneamento_na_leitura'][$t['c']] ?? 0) + 1;
                    $lote[] = $x;
                    if (count($lote) >= self::LOTE) { $gravar($lote); $lote = []; }
                }
                $gravar($lote);
            };
            $marcar($ult, $lidasTotal, 'INICIADA', $totaisDesde);
            $limite = (int)($op['limite'] ?? 0);
            // 1) linhas sem código (só na carga completa)
            if ($ult < 0) {
                $s = $pdo->prepare('SELECT ' . self::COLS . " FROM $T WHERE EMPRESA = ? AND (CODEMAIL IS NULL OR CODEMAIL <= 0)");
                $s->execute([$origem]); $processar($s->fetchAll(PDO::FETCH_ASSOC)); $s->closeCursor(); $ult = 0;
            }
            // 2) códigos novos, em blocos
            $minS = $pdo->prepare("SELECT MIN(CODEMAIL) FROM $T WHERE EMPRESA = ? AND CODEMAIL > ?");
            $rngS = $pdo->prepare('SELECT ' . self::COLS . " FROM $T WHERE EMPRESA = ? AND CODEMAIL BETWEEN ? AND ?");
            $completa = true;
            while (true) {
                if ($limite && $info['lidas'] >= $limite) { $completa = false; break; }
                $minS->execute([$origem, $ult]); $ini = $minS->fetchColumn(); $minS->closeCursor();
                if ($ini === null || $ini === false) break;
                $ini = (int)$ini; $fim = $ini + self::BLOCO - 1;
                $rngS->execute([$origem, $ini, $fim]); $linhas = $rngS->fetchAll(PDO::FETCH_ASSOC); $rngS->closeCursor();
                $processar($linhas);
                $maior = $ini; foreach ($linhas as $l) if ((int)$l['CODEMAIL'] > $maior) $maior = (int)$l['CODEMAIL'];
                $ult = $maior; $lidasTotal += count($linhas);   // o último código lido (não o fim do bloco)
                $marcar($ult, $lidasTotal, 'EM_ANDAMENTO', $totaisDesde);
                if ($info['lidas'] >= $prox) { $prox += 100000; if (isset($op['progresso'])) ($op['progresso'])(sprintf('%s → %s: %d linhas lidas e saneadas (código até %d) — %.0f s', $origem, $destino, $info['lidas'], $ult, microtime(true) - $t0)); }
            }
            // 3) releitura dos últimos dias (reenvio que atualizou a data de um registro antigo); não duplica
            if ($completa && $info['carga'] === 'incremental') {
                $antes = $info['lidas'];
                $s = $pdo->prepare('SELECT ' . self::COLS . " FROM $T WHERE EMPRESA = ? AND DATA_ENVIO >= DATE_SUB(CURDATE(), INTERVAL " . self::DIAS_RELEITURA . ' DAY)');
                $s->execute([$origem]); $processar($s->fetchAll(PDO::FETCH_ASSOC)); $s->closeCursor();
                $info['releitura_dias'] = $info['lidas'] - $antes;
            }
            // 4) totais e tipos derivados dos envios (por faixas de e-mails na carga completa)
            $tot = $pdo->prepare("CALL $b.`sp_emails_enviados_totais`(?, ?, ?)");
            $tocados = 0;
            if ($totaisDesde > 0) { $tot->execute([$totaisDesde, 0, 0]); $tocados = (int)$tot->fetchColumn(); $tot->closeCursor(); }
            else {
                $s = $pdo->query("SELECT COALESCE(MIN(codemail), 0), COALESCE(MAX(codemail), 0) FROM $b.`emails_enviados`"); [$mi, $ma] = array_map('intval', $s->fetch(PDO::FETCH_NUM)); $s->closeCursor();
                for ($de = $mi; $ma > 0 && $de <= $ma; $de += self::FAIXA_TOTAIS) {
                    $tot->execute([0, $de, $de + self::FAIXA_TOTAIS - 1]); $tocados += (int)$tot->fetchColumn(); $tot->closeCursor();
                    if (isset($op['progresso']) && (($de - $mi) / self::FAIXA_TOTAIS) % 10 === 9) ($op['progresso'])(sprintf('%s: totais e saneamento dos envios até o e-mail %d de %d — %.0f s', $destino, $de + self::FAIXA_TOTAIS - 1, $ma, microtime(true) - $t0));
                }
            }
            $info['emails_recalculados'] = $tocados;
            $info['destinatario_parcial'] = self::reclassificarDestinatarios($pdo, $destino)['reclassificados'];
            // retrato do destino: e-mails, envios, válidos e cada tipo de saneamento
            $s = $pdo->query("SELECT COUNT(*) emails, COALESCE(SUM(qtd_envios), 0) envios, COALESCE(SUM(valido), 0) validos FROM $b.`emails_enviados` WHERE origem = 'LEGADO'");
            $info['destino'] = $s->fetch(PDO::FETCH_ASSOC); $s->closeCursor();
            $s = $pdo->query("SELECT k.codigo, k.categoria, COUNT(s.codemail) emails FROM $b.`emails_saneamento_tipos` k LEFT JOIN $b.`emails_enviados_saneamento` s ON s.codigo = k.codigo GROUP BY k.codigo, k.categoria, k.ordem ORDER BY k.ordem");
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $x) if ((int)$x['emails'] > 0) $info['saneamento_no_destino'][$x['categoria']][$x['codigo']] = (int)$x['emails'];
            $s->closeCursor();
            arsort($info['saneamento_na_leitura']);
            $info['completa'] = $completa;
            $info['tempo_seg'] = round(microtime(true) - $t0, 1);
            $marcar($ult, $lidasTotal, $completa ? 'CONCLUIDA' : 'EM_ANDAMENTO', null,
                ['lidas' => $info['lidas'], 'saneamento_na_leitura' => $info['saneamento_na_leitura'], 'destino' => $info['destino'], 'tempo_seg' => $info['tempo_seg']]);
            return $info;
        } catch (Throwable $e) {
            try { if (isset($marcar, $ult, $lidasTotal)) $marcar((int)$ult, (int)$lidasTotal, 'ERRO', $totaisDesde ?? null); } catch (Throwable) {}
            return ['erro' => mb_substr($e->getMessage(), 0, 400)];
        }
    }
}
