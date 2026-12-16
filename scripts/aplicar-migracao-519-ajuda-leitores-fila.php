<?php
declare(strict_types=1);

/*
 * Migração 519 (15/12/2026): ajudas (universal, ajuda_transacoes), pt/en/es — regra "tudo isso tem que estar explicado na ajuda".
 * 1. LEGISLACAO_MONITOR_FONTES: trecho "ajuda-519" com os leitores novos do RJ (ALERJ), SE (LegisOn) e CE (ALECE) e seus limites,
 *    Pernambuco ainda sem leitor, a UNALE não usada e o requisito de DNS/acesso à internet do servidor.
 * 2. LEGISLACAO_MONITOR_PENDENCIAS: trecho "ajuda-519" com os temas revistos de norma nova e a limpeza automática da fila (motivo na
 *    observação; pode ser reaberto).
 * Acrescenta uma vez (não repete se o trecho já estiver lá); cria a ajuda se a transação ainda não tiver.
 * Uso: E:\wamp\bin\php\php8.4.15\php.exe scripts\aplicar-migracao-519-ajuda-leitores-fila.php [--simular]
 */

require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/MigracaoCrud.php';
require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';

$simular = in_array('--simular', $argv ?? [], true);
$rel = ['ok' => true, 'migracao' => '519', 'modo' => $simular ? 'SIMULACAO' : 'APLICAR'];
$T = [
    'LEGISLACAO_MONITOR_FONTES' => [
        'titulos' => ['Fontes de acompanhamento das leis', 'Law monitoring sources', 'Fuentes de seguimiento de leyes'],
        'textos' => [
            '<div data-ajuda="ajuda-519"><h6>Leitores do Rio de Janeiro, Sergipe e Ceará</h6><ul>'
            . '<li><strong>RJ — ALERJ</strong> (fonte DOE_RJ): leis ordinárias. O site da ALERJ só deixa ler a primeira página da lista, com as <strong>15 leis mais recentes</strong> (cerca de uma semana); a data vem da página de cada lei. Se as 15 estiverem todas no período lido, o relatório avisa que pode ter faltado lei. Leis complementares e decretos do RJ não são lidos.</li>'
            . '<li><strong>SE — LegisOn</strong> (DOE_SE): leis, leis complementares, decretos e emendas pela consulta pública da Procuradoria-Geral do Estado. O texto integral é PDF, então o achado sai pela <strong>ementa</strong>.</li>'
            . '<li><strong>CE — ALECE</strong> (DOE_CE): leis ordinárias e complementares pelas listas da Assembleia; o texto da lei é lido quando a ementa gera achado. Os decretos do governo do Ceará não estão nesse site.</li>'
            . '<li>As três fontes começam <strong>desligadas</strong>: depois de conferir a simulação, o ADMINISTRADOR marca Ativa. Pernambuco ainda não tem leitor (o site da ALEPE estava fora do ar). O Banco de Leis da UNALE não é usado: está meses atrasado.</li>'
            . '<li>O servidor precisa resolver os nomes desses sites (DNS) e acessá-los; veja o manual de instalação, item 15.</li></ul></div>',
            '<div data-ajuda="ajuda-519"><h6>Rio de Janeiro, Sergipe and Ceará readers</h6><ul>'
            . '<li><strong>RJ — ALERJ</strong> (source DOE_RJ): ordinary laws. The ALERJ site only allows reading the first page of the list, with the <strong>15 most recent laws</strong> (about one week); the date comes from each law page. If all 15 fall in the period read, the report warns that a law may have been missed. RJ complementary laws and decrees are not read.</li>'
            . '<li><strong>SE — LegisOn</strong> (DOE_SE): laws, complementary laws, decrees and amendments through the public search of the State Attorney General. The full text is a PDF, so the finding comes from the <strong>summary</strong>.</li>'
            . '<li><strong>CE — ALECE</strong> (DOE_CE): ordinary and complementary laws from the Assembly lists; the law text is read when the summary produces a finding. Ceará government decrees are not on that site.</li>'
            . '<li>The three sources start <strong>off</strong>: after checking the simulation, the ADMINISTRADOR marks Active. Pernambuco has no reader yet (the ALEPE site was down). The UNALE law bank is not used: it is months behind.</li>'
            . '<li>The server must resolve these site names (DNS) and reach them; see the installation guide, item 15.</li></ul></div>',
            '<div data-ajuda="ajuda-519"><h6>Lectores de Río de Janeiro, Sergipe y Ceará</h6><ul>'
            . '<li><strong>RJ — ALERJ</strong> (fuente DOE_RJ): leyes ordinarias. El sitio de la ALERJ solo permite leer la primera página de la lista, con las <strong>15 leyes más recientes</strong> (cerca de una semana); la fecha viene de la página de cada ley. Si las 15 están en el período leído, el informe avisa que puede haber faltado una ley. Las leyes complementarias y decretos de RJ no se leen.</li>'
            . '<li><strong>SE — LegisOn</strong> (DOE_SE): leyes, leyes complementarias, decretos y enmiendas por la consulta pública de la Procuraduría General del Estado. El texto completo es PDF, así que el hallazgo sale del <strong>resumen</strong>.</li>'
            . '<li><strong>CE — ALECE</strong> (DOE_CE): leyes ordinarias y complementarias por las listas de la Asamblea; el texto de la ley se lee cuando el resumen genera un hallazgo. Los decretos del gobierno de Ceará no están en ese sitio.</li>'
            . '<li>Las tres fuentes empiezan <strong>desactivadas</strong>: después de revisar la simulación, el ADMINISTRADOR marca Activa. Pernambuco aún no tiene lector (el sitio de la ALEPE estaba caído). El Banco de Leyes de la UNALE no se usa: tiene meses de atraso.</li>'
            . '<li>El servidor debe resolver los nombres de estos sitios (DNS) y acceder a ellos; vea el manual de instalación, ítem 15.</li></ul></div>',
        ],
    ],
    'LEGISLACAO_MONITOR_PENDENCIAS' => [
        'titulos' => ['Acompanhamento das leis', 'Law monitoring', 'Seguimiento de leyes'],
        'textos' => [
            '<div data-ajuda="ajuda-519"><h6>Temas de norma nova e limpeza da fila</h6><ul>'
            . '<li>Uma norma nova só entra na fila quando a ementa cai num <strong>tema de aplicabilidade</strong>. Em 15/12/2026 três temas ficaram mais precisos: Frota (só "veículo" e "veicular", não "veiculado pela internet"), Trabalhista ("deficiência" só perto de emprego, empresa, vagas ou acessibilidade) e Política ambiental ("política estadual" só com assunto ambiental). Atos de repasse de receita a municípios e de ponto facultativo também deixaram de entrar.</li>'
            . '<li>A fila foi limpa com essas regras: 7 pendências brasileiras e 189 argentinas de faixa média (comércio de fauna silvestre, regime das seguradoras de riscos do trabalho, atos administrativos e comercialização de combustível) ficaram <strong>Descartadas</strong>, com o motivo na observação ("Limpeza automática da fila…").</li>'
            . '<li>Qualquer uma pode ser <strong>Reaberta</strong> se interessar. A faixa alta da Argentina ficou toda para revisão; as normas argentinas vêm do funil em espanhol (Fontes › Filtros da busca de normas).</li></ul></div>',
            '<div data-ajuda="ajuda-519"><h6>New-rule themes and queue cleanup</h6><ul>'
            . '<li>A new rule only enters the queue when its summary falls into an <strong>applicability theme</strong>. On 12/15/2026 three themes became more precise: Fleet (only "vehicle", not "spread on the internet"), Labor ("disability" only near employment, company, vacancies or accessibility) and Environmental policy ("state policy" only with an environmental subject). Acts transferring revenue to municipalities and optional holidays no longer enter either.</li>'
            . '<li>The queue was cleaned with these rules: 7 Brazilian items and 189 medium-band Argentine items (wildlife trade, occupational-risk insurers, administrative acts and fuel trading) were <strong>Discarded</strong>, with the reason in the note ("Limpeza automática da fila…").</li>'
            . '<li>Any of them can be <strong>Reopened</strong> if relevant. The Argentine high band stays entirely for review; Argentine rules come from the Spanish funnel (Sources › Rule search filters).</li></ul></div>',
            '<div data-ajuda="ajuda-519"><h6>Temas de norma nueva y limpieza de la cola</h6><ul>'
            . '<li>Una norma nueva solo entra en la cola cuando su resumen cae en un <strong>tema de aplicabilidad</strong>. El 15/12/2026 tres temas se volvieron más precisos: Flota (solo "vehículo", no "difundido por internet"), Laboral ("discapacidad" solo cerca de empleo, empresa, vacantes o accesibilidad) y Política ambiental ("política estatal" solo con asunto ambiental). Los actos de transferencia de ingresos a municipios y de feriado opcional tampoco entran.</li>'
            . '<li>La cola se limpió con estas reglas: 7 pendientes brasileños y 189 argentinos de banda media (comercio de fauna silvestre, régimen de las aseguradoras de riesgos del trabajo, actos administrativos y comercialización de combustible) quedaron <strong>Descartados</strong>, con el motivo en la observación ("Limpeza automática da fila…").</li>'
            . '<li>Cualquiera puede <strong>Reabrirse</strong> si interesa. La banda alta de Argentina quedó toda para revisión; las normas argentinas vienen del embudo en español (Fuentes › Filtros de búsqueda de normas).</li></ul></div>',
        ],
    ],
];
try {
    $u = (new MenuCatalogoService(GreenPortalDatabase::env()))->universal();
    if (!MigracaoCrud::existe($u, 'ajuda_transacoes')) throw new RuntimeException('tabela ajuda_transacoes não existe');
    $achar = static function (string $tr) use ($u): ?array { foreach (MigracaoCrud::selecionar($u, 'ajuda_transacoes', ['transacao' => $tr]) as $r) { $r = array_change_key_case($r); if (strtoupper((string)$r['transacao']) === $tr) return $r; } return null; };
    $chave = static function (array $a, string $tr): array { foreach (['id', 'codajuda', 'codigo', 'codajudatransacao'] as $pk) if (isset($a[$pk]) && $a[$pk] !== '') return [$pk => $a[$pk]]; return ['transacao' => $tr]; };
    foreach ($T as $tr => $d) {
        $a = $achar($tr);
        if ($a && str_contains((string)($a['texto_pt'] ?? ''), 'ajuda-519')) { $rel[$tr] = 'trecho já presente'; continue; }
        if ($simular) { $rel[$tr] = $a ? 'trecho será acrescentado' : 'ajuda será criada com o trecho'; continue; }
        if ($a) {
            $novo = []; foreach (['pt', 'en', 'es'] as $i => $lg) $novo['texto_' . $lg] = rtrim((string)($a['texto_' . $lg] ?? '')) . $d['textos'][$i];
            MigracaoCrud::atualizar($u, 'ajuda_transacoes', $chave($a, $tr), $novo); $rel[$tr] = 'trecho acrescentado';
        } else {
            MigracaoCrud::inserir($u, 'ajuda_transacoes', ['transacao' => $tr, 'titulo_pt' => $d['titulos'][0], 'titulo_en' => $d['titulos'][1], 'titulo_es' => $d['titulos'][2],
                'texto_pt' => $d['textos'][0], 'texto_en' => $d['textos'][1], 'texto_es' => $d['textos'][2], 'ativo' => 1]);
            $rel[$tr] = 'ajuda criada';
        }
    }
} catch (Throwable $e) { $rel['ok'] = false; $rel['erro'] = 'ERRO: ' . $e->getMessage(); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($rel['ok'] ? 0 : 1);
