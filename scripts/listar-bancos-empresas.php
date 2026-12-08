<?php
declare(strict_types=1);
/* Imprime, um por linha, os bancos de empresa (classes/EmpresasBancos.php). Usado por scripts\aplicar_sql_bancos.ps1.
 * Uso: php scripts\listar-bancos-empresas.php [--so-ativas] */
require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
require_once dirname(__DIR__) . '/classes/EmpresasBancos.php';
echo implode(PHP_EOL, EmpresasBancos::lista(GreenPortalDatabase::env(), [], in_array('--so-ativas', $argv ?? [], true))) . PHP_EOL;
