<?php
declare(strict_types=1);

// Migração 427 — Ajuda da Caixa de e-mails (Administração › E-mails enviados, transação administracao_emailsenviados).
// Gravada em ajuda_transacoes entre <!-- ml427 --> e <!-- /ml427 -->. Só as marcas aceitas pela Ajuda: p, ul/ol/li, strong/b, em/i e a.
$L = static fn(string $pt, string $en, string $es): array => ['pt' => $pt, 'en' => $en, 'es' => $es];

$pt = '<p><strong>Caixa de e-mails</strong>: tudo o que foi enviado pela empresa, inclusive o histórico do sistema anterior, e a fila de envio do greenportal.</p>'
    . '<ul><li><strong>Enviados</strong>: o histórico. Use os filtros do topo e clique em <em>Pesquisar</em>:'
    . '<ul><li><em>Ver</em>: <em>uma linha por envio</em> (padrão: mostra o que saiu em cada data) ou <em>e-mails distintos</em> (cada conteúdo uma vez, com o número de envios, o primeiro e o último);</li>'
    . '<li><em>Enviado de / até</em>: período do envio (ao abrir, os últimos 30 dias);</li>'
    . '<li><em>Destinatário</em>: o e-mail completo, o começo dele (ex.: joao.silva) ou o domínio com @ (ex.: @fornecedor.com.br);</li>'
    . '<li><em>Palavras do assunto</em>: todas as palavras precisam aparecer e vale o começo da palavra (venc encontra vencida e vencendo); marque <em>e no texto</em> para procurar também no corpo do e-mail. Palavras com menos de 3 letras são ignoradas;</li>'
    . '<li><em>Módulo</em>, <em>Situação</em> (Enviado, Não enviado, Erro), <em>Saneamento</em> (um tipo) e <em>Válidos</em> (ao abrir, só os válidos).</li></ul>'
    . 'A pesquisa traz 500 resultados por vez (setas ao lado do total); no grid abaixo, o filtro de cada coluna, <em>Buscar no grid</em> e a ordenação trabalham sobre esses resultados. '
    . 'Duplo clique (ou <em>Abrir</em>) mostra o e-mail: remetente, destinatários, saneamento, o texto e a lista de todos os envios.</li>'
    . '<li><strong>Pendentes</strong>: e-mails do greenportal esperando o envio. <em>Cancelar</em> (grupo Outros) tira o selecionado da fila.</li>'
    . '<li><strong>Erro</strong>: os que falharam depois de 5 tentativas. <em>Reenviar</em> põe o selecionado de volta na fila.</li>'
    . '<li><strong>Cancelados</strong>: os cancelados, que também podem ser reenviados.</li></ul>'
    . '<p><strong>Saneamento</strong>: na carga do sistema anterior e no sincronismo diário, cada e-mail é conferido e ligado aos problemas encontrados:</p>'
    . '<ul><li><em>Inválido</em> (fica fora dos válidos): sem dados, teste, sem destinatário, nenhum endereço válido, não enviado, erro no envio, sem texto;</li>'
    . '<li><em>Aviso</em>: repetido, repetido no mesmo dia, vários destinatários, algum destinatário com endereço inválido (os outros receberam), destinatário inativo no portal, destinatário externo, remetente inválido, sem assunto, texto cortado em 5.000 caracteres, acentos perdidos, sem data;</li>'
    . '<li><em>Correção</em> (arrumado na carga): acentos corrigidos, endereço normalizado, domínio corrigido (gmail.com.br), scripts tirados do texto.</li></ul>'
    . '<p>Nada do que foi enviado se perde: e-mails iguais ficam numa linha só, e cada envio continua guardado com a data, a situação, o remetente e a transação.</p>';
$en = '<p><strong>E-mail box</strong>: everything the company sent, including the previous system history, and the greenportal sending queue.</p>'
    . '<ul><li><strong>Sent</strong>: the history. Use the filters and click <em>Search</em>: <em>View</em> one row per sending (default) or distinct e-mails (with the number of sendings); '
    . 'sending period (last 30 days when opening); recipient (full e-mail, its start or @domain); subject words (all words, start of word accepted; tick <em>and text</em> to search the body); module, status, clean-up type and valid only. '
    . 'Results come 500 at a time; the grid filters and sorts them. Double-click (or <em>Open</em>) shows the e-mail with all its sendings.</li>'
    . '<li><strong>Pending</strong>: greenportal e-mails waiting; <em>Cancel</em> removes the selected one.</li>'
    . '<li><strong>Error</strong>: failed after 5 attempts; <em>Resend</em> puts it back in the queue.</li><li><strong>Cancelled</strong>: can also be resent.</li></ul>'
    . '<p><strong>Clean-up</strong>: each e-mail loaded from the previous system is checked and linked to the problems found (Invalid, Warning or Fix). Nothing sent is lost: equal e-mails share one row and every sending is kept.</p>';
$es = '<p><strong>Bandeja de correos</strong>: todo lo que la empresa envió, incluido el historial del sistema anterior, y la cola de envío del greenportal.</p>'
    . '<ul><li><strong>Enviados</strong>: el historial. Use los filtros y haga clic en <em>Buscar</em>: <em>Ver</em> una fila por envío (estándar) o correos distintos (con el número de envíos); '
    . 'período del envío (al abrir, los últimos 30 días); destinatario (correo completo, su inicio o @dominio); palabras del asunto (todas, acepta el inicio de la palabra; marque <em>y texto</em> para buscar en el cuerpo); módulo, situación, tipo de saneamiento y solo válidos. '
    . 'Los resultados llegan de 500 en 500; la cuadrícula los filtra y ordena. Doble clic (o <em>Abrir</em>) muestra el correo con todos sus envíos.</li>'
    . '<li><strong>Pendientes</strong>: correos del greenportal en espera; <em>Cancelar</em> quita el seleccionado.</li>'
    . '<li><strong>Error</strong>: fallaron tras 5 intentos; <em>Reenviar</em> los devuelve a la cola.</li><li><strong>Cancelados</strong>: también pueden reenviarse.</li></ul>'
    . '<p><strong>Saneamiento</strong>: cada correo del sistema anterior se revisa y se vincula a los problemas encontrados (Inválido, Aviso o Corrección). Nada enviado se pierde: los correos iguales comparten una fila y cada envío se conserva.</p>';

return [
    'administracao_emailsenviados' => ['titulo' => $L('Caixa de e-mails', 'E-mail box', 'Bandeja de correos'), 'texto' => $L($pt, $en, $es)],
];
