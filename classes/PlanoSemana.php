<?php
declare(strict_types=1);

require_once __DIR__ . '/GreenPortalDatabase.php';
require_once __DIR__ . '/IdiomaService.php';
require_once __DIR__ . '/MinhasPendencias.php';
require_once __DIR__ . '/IaConfiguracao.php';
require_once __DIR__ . '/IaTaximetro.php';

/**
 * Home › Meu plano da semana (migração 435, 02/12/2026; protótipo aprovado pelo usuário no mesmo dia).
 *
 * As pendências vêm de MinhasPendencias (as mesmas de Home › Minhas pendências: permissões do usuário, transferências e ocultas da
 * Gestão de pendências). O sistema separa em grupos pelo prazo e pelo motivo; a IA (prompt PLANO_SEMANA, editável em Setup › Prompts
 * de IA) escreve o resumo da semana e o "porquê" de cada item e pode mudar o grupo de um item. A IA só ordena e explica: nada é
 * gravado nas telas de origem nem enviado em nome do usuário.
 *
 * Grupos: primeiro (vencidas, as que vencem em até 2 dias e as de maior risco), semana (vencem em até 7 dias), aguardando (dependem
 * de outra pessoa: fornecedor, aprovação), depois (o resto, só contado na tela).
 * Quando: segunda (SEMANAL) pelo serviço PLANO_SEMANA; terça a sexta (DIARIO) só se as pendências mudaram; Atualizar na tela
 * (MANUAL, até 3 por dia). IA desligada, limite esgotado ou erro da IA: o plano sai sem o texto da IA (COM_IA = 0).
 */
final class PlanoSemana
{
    public const GRUPOS = ['primeiro', 'semana', 'aguardando', 'depois'];
    public const MAX_ITENS_IA = 30;
    public const MANUAL_POR_DIA = 3;
    public const PROMPT = 'PLANO_SEMANA';
    /** Motivo que indica espera por outra pessoa (fornecedor, aprovação, outro responsável). */
    private const AGUARDANDO = '/pendente com o fornecedor|com o fornecedor|aguardando|em aprova|aprova[cç][aã]o d|pending with the supplier|awaiting|waiting|pendiente con el proveedor|esperando/iu';

    // ------------------------------------------------------------------ datas

    public static function segunda(?DateTimeImmutable $d = null): DateTimeImmutable
    {
        $d = ($d ?? new DateTimeImmutable('today'))->setTime(0, 0);
        return $d->modify('-' . ((int)$d->format('N') - 1) . ' days');
    }

    // ------------------------------------------------------------------ pendências e grupos

    /**
     * Pendências do usuário da sessão no formato do plano (precisa da sessão do próprio usuário: permissões).
     * @return list<array{id:int, pilar:string, titulo:string, motivo:string, prazo:?string, dias:?int, url:string, grupo:string, porque:string}>
     */
    public static function pendencias(PDO $pdo, int $usuario, bool $externo = false): array
    {
        $hoje = new DateTimeImmutable('today');
        $out = [];
        foreach ((new MinhasPendencias($pdo, $usuario, $externo))->itens() as $i => $p) {
            $prazo = $p['prazo'] instanceof DateTimeImmutable ? $p['prazo'] : null;
            $dias = $prazo ? (int)$hoje->diff($prazo->setTime(0, 0))->format('%r%a') : null;
            $item = ['id' => $i + 1, 'pilar' => (string)$p['pilar'], 'titulo' => (string)$p['titulo'], 'motivo' => (string)$p['motivo'],
                'prazo' => $prazo?->format('Y-m-d'), 'dias' => $dias, 'url' => (string)$p['url'], 'grupo' => '', 'porque' => ''];
            $item['grupo'] = self::grupo($item);
            $out[] = $item;
        }
        return $out;
    }

    /** Grupo pelo sistema (a IA pode mudar). */
    public static function grupo(array $item): string
    {
        $dias = $item['dias'];
        if ($dias !== null && $dias < 0) return 'primeiro';
        if (preg_match(self::AGUARDANDO, (string)$item['motivo'])) return 'aguardando';
        if ($dias !== null && $dias <= 2) return 'primeiro';
        if ($dias !== null && $dias <= 7) return 'semana';
        return 'depois';
    }

    /** Assinatura das pendências (o plano diário só é refeito quando ela muda). */
    public static function hash(array $itens): string
    {
        return sha1(json_encode(array_map(static fn($i) => [$i['pilar'], $i['titulo'], $i['motivo'], $i['prazo']], $itens), JSON_UNESCAPED_UNICODE) ?: '');
    }

    /** Números da tela: atrasadas, vencem em 7 dias, vencem em 30 dias. */
    public static function numeros(array $itens): array
    {
        $n = ['atrasadas' => 0, 'semana' => 0, 'mes' => 0, 'total' => count($itens)];
        foreach ($itens as $i) {
            if ($i['dias'] === null) continue;
            if ($i['dias'] < 0) $n['atrasadas']++;
            elseif ($i['dias'] <= 7) $n['semana']++;
            if ($i['dias'] >= 0 && $i['dias'] <= 30) $n['mes']++;
        }
        return $n;
    }

    // ------------------------------------------------------------------ geração

    /**
     * Monta o plano (com a IA quando ligada e disponível) e grava. A sessão precisa ser a do próprio usuário.
     * @param string $tipo SEMANAL | DIARIO | MANUAL
     * @param string $origem FILA (serviço) | TELA (Atualizar)
     * @return array linha gravada (vw_plano_semana)
     */
    public static function gerar(PDO $pdo, int $usuario, string $nome, string $tipo, string $origem, ?array $itens = null): array
    {
        $itens ??= self::pendencias($pdo, $usuario, self::externo());
        $idioma = IdiomaService::idioma();
        $resumo = ''; $comIa = 0; $modelo = ''; $erro = '';
        if ($itens && IaConfiguracao::ligada($pdo, 'PLANO_SEMANA')) { // 464: e o agente do plano ligado
            try {
                IaTaximetro::exigirDisponivel($pdo, 'PLANO_SEMANA');
                [$resumo, $itens, $modelo] = self::comIa($pdo, $usuario, $nome, $itens, $idioma, $origem);
                $comIa = 1;
            } catch (IaLimiteExcedido $e) {
                $erro = $e->getMessage();
            } catch (Throwable $e) {
                $erro = 'IA: ' . mb_substr($e->getMessage(), 0, 400);
                error_log('[PlanoSemana] ' . $usuario . ': ' . $e->getMessage());
            }
        } elseif ($itens) {
            $erro = IaTaximetro::mensagemDesligada();
        }
        $s = $pdo->prepare('CALL sp_plano_semana_gravar(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $s->execute([$usuario, self::segunda()->format('Y-m-d'), $tipo, $comIa, $modelo, $resumo !== '' ? $resumo : null,
            json_encode($itens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), count($itens), self::hash($itens), $erro !== '' ? mb_substr($erro, 0, 500) : null]);
        $cod = (int)(($s->fetch(PDO::FETCH_ASSOC) ?: [])['CODPLANO'] ?? 0);
        while ($s->nextRowset()) {}
        $s->closeCursor();
        return self::porCodigo($pdo, $cod) ?? [];
    }

    /** @return array{0:string, 1:array, 2:string} resumo, itens com grupo e porquê da IA, modelo */
    private static function comIa(PDO $pdo, int $usuario, string $nome, array $itens, string $idioma, string $origem): array
    {
        $prompt = self::prompt($pdo, $idioma);
        $hoje = new DateTimeImmutable('today');
        $dias = ['pt' => ['', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado', 'domingo'],
            'en' => ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
            'es' => ['', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo']][$idioma] ?? [];
        // as mais urgentes primeiro (vencidas e as de prazo mais próximo); as demais só contam
        $ordenados = $itens;
        usort($ordenados, static fn($a, $b) => [array_search($a['grupo'], self::GRUPOS, true), $a['dias'] ?? 99999] <=> [array_search($b['grupo'], self::GRUPOS, true), $b['dias'] ?? 99999]);
        $enviar = array_map(static fn($i) => ['id' => $i['id'], 'pilar' => $i['pilar'], 'titulo' => mb_substr($i['titulo'], 0, 160), 'motivo' => mb_substr($i['motivo'], 0, 200),
            'prazo' => $i['prazo'], 'dias_para_o_prazo' => $i['dias'], 'grupo_sugerido' => $i['grupo']], array_slice($ordenados, 0, self::MAX_ITENS_IA));
        // grupos grandes de pendências parecidas sem prazo ou com prazo distante (prompt v2: a IA cita em uma frase)
        $parecidas = [];
        foreach ($itens as $i) {
            if ($i['dias'] !== null && $i['dias'] <= 30) continue;
            $k = $i['pilar'] . '|' . $i['motivo'];
            $parecidas[$k] = ($parecidas[$k] ?? 0) + 1;
        }
        $parecidas = array_filter($parecidas, static fn($n) => $n >= 3);
        arsort($parecidas);
        $dados = ['hoje' => $hoje->format('Y-m-d'), 'dia_da_semana' => $dias[(int)$hoje->format('N')] ?? $hoje->format('l'), 'usuario' => strtok(trim($nome), ' ') ?: $nome,
            'total_de_pendencias' => count($itens),
            'pendencias_parecidas_sem_prazo_ou_distantes' => array_map(static fn($k, $n) => ['pilar' => explode('|', $k, 2)[0], 'motivo' => explode('|', $k, 2)[1], 'quantidade' => $n], array_keys($parecidas), $parecidas),
            'pendencias' => $enviar];
        $idiomaTexto = ['pt' => 'português do Brasil', 'en' => 'English', 'es' => 'español'][$idioma] ?? 'português do Brasil';
        IaTaximetro::contexto($pdo, ['tipo' => 'PLANO_SEMANA', 'entidade' => 'plano_semana', 'registro' => (string)$usuario, 'codusuario' => $usuario, 'origem' => $origem, 'modulo' => 'Home']);
        try {
            require_once __DIR__ . '/InteligenciaArtificialAssistente.php';
            $r = InteligenciaArtificialAssistente::conversar([
                ['role' => 'system', 'content' => $prompt],
                ['role' => 'user', 'content' => 'Idioma da resposta: ' . $idiomaTexto . ".\n" . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ], 1600);
        } finally { IaTaximetro::limpar(); }
        $d = (array)($r['dados'] ?? []);
        $resumo = trim(mb_substr((string)($d['resumo'] ?? ''), 0, 900));
        $porId = [];
        foreach ((array)($d['itens'] ?? []) as $x) {
            if (!is_array($x) || !isset($x['id'])) continue;
            $porId[(int)$x['id']] = $x;
        }
        foreach ($itens as &$i) {
            $x = $porId[$i['id']] ?? null;
            if (!$x) continue;
            $g = strtolower(trim((string)($x['grupo'] ?? '')));
            // a IA não tira uma vencida do "primeiro"
            if (in_array($g, self::GRUPOS, true) && !($i['dias'] !== null && $i['dias'] < 0 && $g !== 'primeiro')) $i['grupo'] = $g;
            $i['porque'] = trim(mb_substr((string)($x['porque'] ?? ''), 0, 240));
        }
        unset($i);
        if ($resumo === '') throw new RuntimeException('a IA não devolveu o resumo');
        return [$resumo, $itens, (string)($r['modelo'] ?? '')];
    }

    private static function prompt(PDO $pdo, string $idioma): string
    {
        $s = $pdo->prepare('CALL sp_ia_prompt_obter(?, ?)');
        $s->execute([self::PROMPT, $idioma]);
        $p = trim((string)(($s->fetch(PDO::FETCH_ASSOC) ?: [])['prompt'] ?? ''));
        while ($s->nextRowset()) {}
        $s->closeCursor();
        if ($p === '') throw new RuntimeException('Prompt PLANO_SEMANA não cadastrado (Setup › Prompts de IA; migração 435).');
        return $p;
    }

    // ------------------------------------------------------------------ leitura

    public static function porCodigo(PDO $pdo, int $codplano): ?array
    {
        if ($codplano < 1) return null;
        $s = $pdo->prepare('SELECT * FROM vw_plano_semana WHERE CODPLANO = ?');
        $s->execute([$codplano]);
        $r = $s->fetch(PDO::FETCH_ASSOC) ?: null;
        $s->closeCursor();
        return $r;
    }

    /** Último plano do usuário nesta semana (ou null). */
    public static function ultimo(PDO $pdo, int $usuario): ?array
    {
        $s = $pdo->prepare('SELECT * FROM vw_plano_semana WHERE CODUSUARIO = ? AND SEMANA = ? ORDER BY GERADO_EM DESC, CODPLANO DESC LIMIT 1');
        $s->execute([$usuario, self::segunda()->format('Y-m-d')]);
        $r = $s->fetch(PDO::FETCH_ASSOC) ?: null;
        $s->closeCursor();
        return $r;
    }

    public static function manuaisHoje(PDO $pdo, int $usuario): int
    {
        $s = $pdo->prepare("SELECT COUNT(*) FROM vw_plano_semana WHERE CODUSUARIO = ? AND DIA = CURDATE() AND TIPO = 'MANUAL'");
        $s->execute([$usuario]);
        $n = (int)$s->fetchColumn();
        $s->closeCursor();
        return $n;
    }

    /**
     * O que a tela mostra: o plano gravado desta semana com as pendências de agora (itens que saíram somem; itens novos entram com o
     * grupo do sistema e sem o porquê). Sem plano gravado: só o do sistema (sem IA).
     * @return array{plano:?array, itens:list<array>, resumo:string, com_ia:bool, gerado_em:?string, desatualizado:bool}
     */
    public static function paraTela(PDO $pdo, int $usuario): array
    {
        $atuais = self::pendencias($pdo, $usuario, self::externo());
        $plano = self::ultimo($pdo, $usuario);
        if (!$plano) return ['plano' => null, 'itens' => $atuais, 'resumo' => '', 'com_ia' => false, 'gerado_em' => null, 'desatualizado' => false];
        $salvos = [];
        foreach ((array)json_decode((string)$plano['ITENS'], true) as $i) if (is_array($i)) $salvos[self::chave($i)] = $i;
        foreach ($atuais as &$i) {
            $s = $salvos[self::chave($i)] ?? null;
            if (!$s) continue;
            if ($i['dias'] === null || $i['dias'] >= 0 || (string)$s['grupo'] === 'primeiro') $i['grupo'] = (string)$s['grupo'];
            $i['porque'] = (string)($s['porque'] ?? '');
        }
        unset($i);
        return ['plano' => $plano, 'itens' => $atuais, 'resumo' => (string)($plano['RESUMO'] ?? ''), 'com_ia' => (int)$plano['COM_IA'] === 1,
            'gerado_em' => (string)$plano['GERADO_EM'], 'desatualizado' => self::hash($atuais) !== (string)$plano['HASH']];
    }

    private static function chave(array $i): string
    {
        return (string)($i['url'] ?? '') . '|' . (string)($i['titulo'] ?? '');
    }

    public static function externo(): bool
    {
        require_once __DIR__ . '/HomologacaoFornecedorAcesso.php';
        return HomologacaoFornecedorAcesso::externo();
    }

    // ------------------------------------------------------------------ e-mail de segunda (desligado por padrão: PLANO_EMAIL)

    /** Texto do e-mail no formato da fila (EmailFilaService::html: parágrafos e {{botao:rótulo|url}}). */
    public static function textoEmail(array $plano, string $nome, string $link, string $idioma): array
    {
        $T = static fn(string $k, array $p, array $v = []): string => IdiomaService::f('plano_semana.email_' . $k, $p, $v);
        $itens = array_values(array_filter((array)json_decode((string)$plano['ITENS'], true), 'is_array'));
        $ini = new DateTimeImmutable((string)$plano['SEMANA']);
        $fim = $ini->modify('+4 days');
        $fmt = $idioma === 'en' ? 'm/d' : 'd/m';
        $criticos = count(array_filter($itens, static fn($i) => $i['grupo'] === 'primeiro'));
        $assunto = $T('assunto', ['pt' => 'Seu plano da semana — {ini} a {fim}', 'en' => 'Your plan for the week — {ini} to {fim}', 'es' => 'Su plan de la semana — {ini} a {fim}'],
            ['ini' => $ini->format($fmt), 'fim' => $fim->format($fmt)]) . ($criticos ? ' · ' . $T('criticos', ['pt' => '{n} para fazer primeiro', 'en' => '{n} to do first', 'es' => '{n} para hacer primero'], ['n' => $criticos]) : '');
        $t = ($idioma !== 'pt' ? '{{idioma:' . $idioma . "}}\n" : '') . $T('ola', ['pt' => 'Bom dia', 'en' => 'Good morning', 'es' => 'Buenos días']) . (trim($nome) !== '' ? ', ' . strtok(trim($nome), ' ') : '') . ".\n\n";
        if (trim((string)$plano['RESUMO']) !== '') $t .= trim((string)$plano['RESUMO']) . "\n\n";
        $titulos = ['primeiro' => $T('g_primeiro', ['pt' => 'FAZER PRIMEIRO', 'en' => 'DO FIRST', 'es' => 'HACER PRIMERO']),
            'semana' => $T('g_semana', ['pt' => 'AO LONGO DA SEMANA', 'en' => 'DURING THE WEEK', 'es' => 'DURANTE LA SEMANA']),
            'aguardando' => $T('g_aguardando', ['pt' => 'ESPERANDO OUTRA PESSOA', 'en' => 'WAITING ON SOMEONE ELSE', 'es' => 'ESPERANDO A OTRA PERSONA'])];
        foreach ($titulos as $g => $tit) {
            $doGrupo = array_values(array_filter($itens, static fn($i) => $i['grupo'] === $g));
            if (!$doGrupo) continue;
            usort($doGrupo, static fn($a, $b) => [$a['dias'] === null, $a['dias'] ?? 0] <=> [$b['dias'] === null, $b['dias'] ?? 0]);
            $t .= $tit . "\n";
            foreach (array_slice($doGrupo, 0, 12) as $i) {
                $prazo = $i['prazo'] ? (new DateTimeImmutable((string)$i['prazo']))->format($idioma === 'en' ? 'm/d/Y' : 'd/m/Y') : '';
                $t .= '• ' . $i['titulo'] . "\n  " . $i['pilar'] . ($prazo !== '' ? ' · ' . $T('prazo', ['pt' => 'prazo {d}', 'en' => 'due {d}', 'es' => 'plazo {d}'], ['d' => $prazo]) : '')
                    . (trim((string)$i['porque']) !== '' ? ' · ' . trim((string)$i['porque']) : '') . "\n";
            }
            if (count($doGrupo) > 12) $t .= $T('mais', ['pt' => '… e mais {n}', 'en' => '… and {n} more', 'es' => '… y {n} más'], ['n' => count($doGrupo) - 12]) . "\n";
            $t .= "\n";
        }
        if ($link !== '') $t .= '{{botao:' . $T('abrir', ['pt' => 'Abrir meu plano no GreenSolutions', 'en' => 'Open my plan in GreenSolutions', 'es' => 'Abrir mi plan en GreenSolutions']) . '|' . $link . "}}\n\n";
        $t .= $T('rodape', ['pt' => 'Plano montado com ajuda de IA a partir das suas pendências no portal; nada foi alterado em seu nome. Para não receber este e-mail, desmarque a opção em Minha conta › Alertas por e-mail.',
            'en' => 'Plan put together with the help of AI from your pending items in the portal; nothing was changed on your behalf. To stop receiving this e-mail, clear the option in My account › Alerts by e-mail.',
            'es' => 'Plan armado con ayuda de IA a partir de sus pendientes en el portal; nada fue modificado en su nombre. Para no recibir este correo, desmarque la opción en Mi cuenta › Alertas por correo.']);
        return [$assunto, $t];
    }
}
