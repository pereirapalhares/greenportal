<?php
declare(strict_types=1);

/*
 * Transação: Administração › Gestão de solicitações (ADMINISTRACAO_SOLICITACOES_MELHORIA).
 * ADMINISTRADOR e ADM DA EMPRESA acompanham as solicitações de melhoria da própria empresa: situação, escopo
 * (cliente ou produto), duplicidade e resposta para quem pediu (que recebe um alerta). A aba "Sinais do assistente"
 * mostra as perguntas em que o assistente não ajudou, dificuldades, erros e funcionalidades inexistentes.
 * Dados: solicitacoes_melhoria e ia_assistente_mensagens, via api/solicitacoes_melhoria.php.
 */

$solicitacoesModo = 'gestao';
require dirname(__DIR__) . '/components/solicitacoes_pagina.php';
$solicitacoesCabecalho($ui['titulo_gestao']);
?>
<body class="sol-pagina" data-modo="gestao">
<main class="sol-conteudo">
    <header class="sol-topo">
        <div>
            <h1><i class="bi bi-kanban" aria-hidden="true"></i> <?= $e($ui['titulo_gestao']) ?></h1>
            <p><?= $e($ui['sub_gestao']) ?></p>
        </div>
    </header>
    <?php if (!$solicitacoesInstalado): ?>
    <div class="alert alert-warning"><?= $e($ui['nao_instalado']) ?></div>
    <?php else: ?>
    <ul class="nav nav-tabs sol-abas" role="tablist">
        <li class="nav-item" role="presentation"><button class="nav-link active" type="button" data-bs-toggle="tab" data-bs-target="#solAbaLista" role="tab"><i class="bi bi-list-check" aria-hidden="true"></i> <?= $e($ui['abas_solicitacoes']) ?></button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" type="button" data-bs-toggle="tab" data-bs-target="#solAbaSinais" role="tab" data-sol-aba-sinais><i class="bi bi-activity" aria-hidden="true"></i> <?= $e($ui['abas_sinais']) ?></button></li>
    </ul>
    <div class="tab-content">
        <section class="tab-pane fade show active" id="solAbaLista" role="tabpanel">
            <div class="sol-totais" data-sol-totais></div>
            <?php
            // 06/12/2026: grid padrão do portal (barra de ícones + Ajuda, Buscar no grid, filtro e ordenação por coluna, paginação);
            // as linhas vêm da API (solicitacoes.js → section.gridLocalLinhas). A Situação filtra na API (abertas por padrão).
            $solStatus = '<select class="form-select form-select-sm sol-filtro-barra" data-sol-filtro="status" aria-label="' . $e($ui['c_situacao']) . '" title="' . $e($ui['c_situacao']) . '"><option value="ABERTAS">' . $e($ui['abertas']) . '</option><option value="">' . $e($ui['todas']) . '</option>';
            foreach ($solicitacoesConfig['status'] as $codigo => $rotulo) $solStatus .= '<option value="' . $e($codigo) . '">' . $e($rotulo) . '</option>';
            $solStatus .= '</select>';
            ?>
            <div class="sol-gestao">
                <div class="sol-grid-caixa">
                <?php greenPortalGridLocal([
                    'transaction' => 'ADMINISTRACAO_SOLICITACOES_MELHORIA', 'fragment_class' => 'sol-grid', 'id' => 'solGrid',
                    'columns' => [
                        'COD' => ['label' => '#', 'filter' => 'none', 'width' => '60px'], 'TITULO' => ['label' => $ui['c_titulo']],
                        'TIPO' => ['label' => $ui['c_tipo'], 'filter' => 'select'], 'MODULO' => ['label' => $ui['c_modulo'], 'filter' => 'select'],
                        'SOLICITANTE' => ['label' => $ui['c_solicitante'], 'filter' => 'select'], 'IMPORTANCIA' => ['label' => $ui['c_importancia'], 'filter' => 'select', 'width' => '110px'],
                        'SITUACAO' => ['label' => $ui['c_situacao'], 'filter' => 'select', 'width' => '130px'], 'DATA' => ['label' => $ui['c_data'], 'filter' => 'none', 'width' => '95px'],
                    ],
                    'rows' => [], 'default_sort' => ['DATA', 'desc'], 'buttons' => ['columns' => true], 'extras' => $solStatus, 'empty' => $ui['vazio'],
                ]); ?>
                </div>
                <aside class="sol-detalhe" data-sol-detalhe><div class="sol-vazio"><?= $e($ui['g_selecione']) ?></div></aside>
            </div>
        </section>
        <section class="tab-pane fade" id="solAbaSinais" role="tabpanel">
            <p class="sol-explica"><?= $e($ui['s_explica']) ?></p>
            <?php
            $solDias = '<select class="form-select form-select-sm sol-filtro-barra" id="solDias" data-sol-dias aria-label="' . $e($ui['s_periodo']) . '" title="' . $e($ui['s_periodo']) . '">';
            foreach ([7, 30, 90] as $dias) $solDias .= '<option value="' . $dias . '"' . ($dias === 30 ? ' selected' : '') . '>' . $e(str_replace('{n}', (string)$dias, $ui['s_dias'])) . '</option>';
            $solDias .= '</select>';
            ?>
            <div class="sol-resumo" data-sol-resumo></div>
            <div class="sol-grid-caixa">
            <?php greenPortalGridLocal([
                'transaction' => 'ADMINISTRACAO_SOLICITACOES_MELHORIA', 'fragment_class' => 'sol-grid', 'id' => 'solSinaisGrid',
                'columns' => [
                    'QUANDO' => ['label' => $ui['s_c_quando'], 'filter' => 'none', 'width' => '120px'], 'USUARIO' => ['label' => $ui['s_c_usuario'], 'filter' => 'select'],
                    'TELA' => ['label' => $ui['s_c_tela'], 'filter' => 'select'], 'SINAL' => ['label' => $ui['s_c_motivo'], 'filter' => 'select', 'width' => '170px'],
                    'PERGUNTA' => ['label' => $ui['s_c_pergunta']],
                ],
                'rows' => [], 'default_sort' => ['QUANDO', 'desc'], 'extras' => $solDias, 'empty' => $ui['s_vazio'],
            ]); ?>
            </div>
        </section>
    </div>
    <?php endif; ?>
</main>
<?php $solicitacoesRodape(); ?>
