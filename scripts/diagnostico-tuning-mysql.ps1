<#
.SYNOPSIS
  Coleta, só com leituras, os dados para a análise de tuning do MySQL do GreenPortal.

.DESCRIPTION
  Grava um relatório em texto (sem senhas) com: memória e discos do servidor, my.ini (linhas de senha mascaradas),
  variáveis e contadores do MySQL, tamanho e motor das tabelas por banco, tabelas sem chave primária, fragmentação,
  collations misturadas, views inválidas e, pelo schema sys (performance_schema), as consultas mais pesadas,
  as tabelas lidas inteiras e os índices sem uso ou redundantes. Não altera nada no banco.
  A senha é pedida na hora; o arquivo de credenciais é temporário e apagado ao final.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\diagnostico-tuning-mysql.ps1
#>
param(
    [string[]]$Bancos = @('gatlas_dbp','gcrown_dbp','gganchieta_dbp','ggdamericana_dbp','ghype_dbp',
                          'glegislacao_dbp','gluxottica_dbp','gmodelo2_dbp','gmodelo_dbp','guniversal_dbp'),
    [string]$Destino  = 'E:\backup\dump_20261130_1544',
    [string]$MysqlBin = 'E:\wamp\bin\mysql\mysql8.4.7\bin',
    [string]$Usuario  = 'root',
    [string]$Servidor = 'localhost',
    [int]$Porta       = 3306
)

$ErrorActionPreference = 'Stop'
$mysql = Join-Path $MysqlBin 'mysql.exe'
if (-not (Test-Path $mysql)) { throw "Não encontrei $mysql. Ajuste -MysqlBin." }
New-Item -ItemType Directory -Force -Path $Destino | Out-Null
$rel = Join-Path $Destino ('tuning_' + (Get-Date -Format 'yyyyMMdd_HHmm') + '.txt')
function Esc([string]$t) { Add-Content -Path $rel -Value $t -Encoding UTF8 }
function Titulo([string]$t) { Esc ''; Esc ('=' * 100); Esc $t; Esc ('=' * 100); Write-Host $t -ForegroundColor Cyan }

$seg   = Read-Host "Senha do MySQL para $Usuario@$Servidor" -AsSecureString
$bstr  = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($seg)
$senha = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
$cnf = Join-Path $env:TEMP ('gp_tun_' + [guid]::NewGuid().ToString('N') + '.cnf')
$senhaCnf = $senha.Replace('\', '\\').Replace('"', '\"')
[IO.File]::WriteAllText($cnf, "[client]`r`nuser=$Usuario`r`npassword=`"$senhaCnf`"`r`nhost=$Servidor`r`nport=$Porta`r`ndefault-character-set=utf8mb4`r`n", (New-Object Text.UTF8Encoding($false)))
$senha = $null; $senhaCnf = $null
$acl = Get-Acl $cnf; $acl.SetAccessRuleProtection($true, $false); $acl.Access | ForEach-Object { [void]$acl.RemoveAccessRule($_) }
$acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule([Security.Principal.WindowsIdentity]::GetCurrent().Name, 'FullControl', 'Allow'))); Set-Acl $cnf $acl

function Q([string]$titulo, [string]$sql) {
    Titulo $titulo
    $saida = & $mysql "--defaults-extra-file=$cnf" --table "--init-command=SET SESSION collation_connection='utf8mb4_general_ci'" -e $sql 2>&1
    Esc (($saida | ForEach-Object { "$_" }) -join "`r`n")
}
$lista = ($Bancos | ForEach-Object { "'$_'" }) -join ','

try {
    Titulo 'SERVIDOR (Windows)'
    $os = Get-CimInstance Win32_OperatingSystem
    $cs = Get-CimInstance Win32_ComputerSystem
    $cpu = Get-CimInstance Win32_Processor
    Esc ("Windows: " + $os.Caption + ' ' + $os.Version)
    Esc ("Memória total: " + [math]::Round($cs.TotalPhysicalMemory / 1GB, 1) + " GB; livre agora: " + [math]::Round($os.FreePhysicalMemory * 1KB / 1GB, 1) + " GB")
    Esc ("CPU: " + (($cpu | ForEach-Object { $_.Name + ' (' + $_.NumberOfCores + ' núcleos, ' + $_.NumberOfLogicalProcessors + ' lógicos)' }) -join '; '))
    Get-CimInstance Win32_LogicalDisk -Filter 'DriveType=3' | ForEach-Object { Esc ("Disco " + $_.DeviceID + ": " + [math]::Round($_.Size / 1GB) + " GB, livre " + [math]::Round($_.FreeSpace / 1GB) + " GB") }
    $p = Get-Process mysqld -ErrorAction SilentlyContinue
    if ($p) { Esc ("mysqld: memória em uso " + [math]::Round(($p | Measure-Object WorkingSet64 -Sum).Sum / 1GB, 2) + " GB") }
    Get-Process httpd, php, php-cgi -ErrorAction SilentlyContinue | Group-Object Name | ForEach-Object { Esc ($_.Name + ": " + $_.Count + " processo(s), " + [math]::Round(($_.Group | Measure-Object WorkingSet64 -Sum).Sum / 1GB, 2) + " GB") }

    Titulo 'my.ini (linhas de senha mascaradas)'
    foreach ($ini in @((Join-Path (Split-Path $MysqlBin) 'my.ini'), 'E:\wamp\bin\mysql\my.ini', 'C:\ProgramData\MySQL\MySQL Server 8.4\my.ini')) {
        if (Test-Path $ini) { Esc "--- $ini"; Get-Content $ini | ForEach-Object { if ($_ -match '(?i)pass') { Esc '(linha com senha omitida)' } else { Esc $_ } } }
    }

    Q 'VARIÁVEIS' "SELECT VARIABLE_NAME, VARIABLE_VALUE FROM performance_schema.global_variables WHERE VARIABLE_NAME IN ('version','innodb_buffer_pool_size','innodb_buffer_pool_instances','innodb_redo_log_capacity','innodb_log_buffer_size','innodb_flush_log_at_trx_commit','innodb_flush_method','innodb_io_capacity','innodb_io_capacity_max','innodb_file_per_table','innodb_read_io_threads','innodb_write_io_threads','innodb_dedicated_server','innodb_stats_persistent','innodb_adaptive_hash_index','max_connections','thread_cache_size','table_open_cache','table_definition_cache','open_files_limit','tmp_table_size','max_heap_table_size','temptable_max_ram','sort_buffer_size','join_buffer_size','read_buffer_size','read_rnd_buffer_size','key_buffer_size','max_allowed_packet','wait_timeout','interactive_timeout','slow_query_log','long_query_time','log_queries_not_using_indexes','slow_query_log_file','log_bin','binlog_expire_logs_seconds','sync_binlog','performance_schema','character_set_server','collation_server','default_collation_for_utf8mb4','sql_mode','lower_case_table_names','transaction_isolation','skip_name_resolve','max_execution_time') ORDER BY 1"

    Q 'CONTADORES (desde o último início)' "SELECT VARIABLE_NAME, VARIABLE_VALUE FROM performance_schema.global_status WHERE VARIABLE_NAME IN ('Uptime','Connections','Max_used_connections','Threads_created','Threads_connected','Threads_running','Aborted_connects','Aborted_clients','Questions','Slow_queries','Select_full_join','Select_scan','Sort_merge_passes','Created_tmp_tables','Created_tmp_disk_tables','Opened_tables','Open_tables','Opened_table_definitions','Open_files','Table_open_cache_misses','Table_open_cache_overflows','Innodb_buffer_pool_read_requests','Innodb_buffer_pool_reads','Innodb_buffer_pool_pages_total','Innodb_buffer_pool_pages_free','Innodb_buffer_pool_pages_dirty','Innodb_buffer_pool_wait_free','Innodb_log_waits','Innodb_row_lock_waits','Innodb_row_lock_time_avg','Innodb_deadlocks','Handler_read_rnd_next','Handler_read_key','Key_reads','Key_read_requests') ORDER BY 1"

    Q 'TAMANHO E MOTOR POR BANCO' "SELECT TABLE_SCHEMA banco, ENGINE motor, COUNT(*) tabelas, ROUND(SUM(DATA_LENGTH)/1048576) dados_mb, ROUND(SUM(INDEX_LENGTH)/1048576) indices_mb, ROUND(SUM(DATA_FREE)/1048576) livre_mb, SUM(TABLE_ROWS) linhas_aprox FROM information_schema.TABLES WHERE TABLE_SCHEMA IN ($lista) AND TABLE_TYPE='BASE TABLE' GROUP BY 1,2 ORDER BY 1,2"
    Q 'TOTAL GERAL INNODB (para o buffer pool)' "SELECT ROUND(SUM(DATA_LENGTH+INDEX_LENGTH)/1073741824,2) innodb_gb FROM information_schema.TABLES WHERE ENGINE='InnoDB'"
    Q 'VIEWS, PROCEDURES E FUNÇÕES POR BANCO' "SELECT s.SCHEMA_NAME banco, (SELECT COUNT(*) FROM information_schema.VIEWS v WHERE v.TABLE_SCHEMA=s.SCHEMA_NAME) views, (SELECT COUNT(*) FROM information_schema.ROUTINES r WHERE r.ROUTINE_SCHEMA=s.SCHEMA_NAME) rotinas, s.DEFAULT_COLLATION_NAME collation_banco FROM information_schema.SCHEMATA s WHERE s.SCHEMA_NAME IN ($lista) ORDER BY 1"
    Q '30 MAIORES TABELAS' "SELECT TABLE_SCHEMA banco, TABLE_NAME tabela, ENGINE motor, TABLE_ROWS linhas_aprox, ROUND(DATA_LENGTH/1048576) dados_mb, ROUND(INDEX_LENGTH/1048576) indices_mb, ROUND(DATA_FREE/1048576) livre_mb FROM information_schema.TABLES WHERE TABLE_SCHEMA IN ($lista) AND TABLE_TYPE='BASE TABLE' ORDER BY DATA_LENGTH+INDEX_LENGTH DESC LIMIT 30"
    Q 'TABELAS NÃO INNODB' "SELECT TABLE_SCHEMA banco, TABLE_NAME tabela, ENGINE motor, TABLE_ROWS linhas_aprox, ROUND((DATA_LENGTH+INDEX_LENGTH)/1048576) mb FROM information_schema.TABLES WHERE TABLE_SCHEMA IN ($lista) AND TABLE_TYPE='BASE TABLE' AND ENGINE<>'InnoDB' ORDER BY 1,2"
    Q 'TABELAS SEM CHAVE PRIMÁRIA (com mais de 1.000 linhas)' "SELECT t.TABLE_SCHEMA banco, t.TABLE_NAME tabela, t.TABLE_ROWS linhas_aprox FROM information_schema.TABLES t LEFT JOIN information_schema.TABLE_CONSTRAINTS c ON c.TABLE_SCHEMA=t.TABLE_SCHEMA AND c.TABLE_NAME=t.TABLE_NAME AND c.CONSTRAINT_TYPE='PRIMARY KEY' WHERE t.TABLE_SCHEMA IN ($lista) AND t.TABLE_TYPE='BASE TABLE' AND c.CONSTRAINT_NAME IS NULL AND t.TABLE_ROWS>1000 ORDER BY t.TABLE_ROWS DESC LIMIT 60"
    Q 'FRAGMENTAÇÃO (livre > 100 MB ou > 30% da tabela)' "SELECT TABLE_SCHEMA banco, TABLE_NAME tabela, ROUND((DATA_LENGTH+INDEX_LENGTH)/1048576) usado_mb, ROUND(DATA_FREE/1048576) livre_mb FROM information_schema.TABLES WHERE TABLE_SCHEMA IN ($lista) AND TABLE_TYPE='BASE TABLE' AND DATA_FREE>0 AND (DATA_FREE>104857600 OR (DATA_FREE>10485760 AND DATA_FREE>0.3*(DATA_LENGTH+INDEX_LENGTH))) ORDER BY DATA_FREE DESC LIMIT 40"
    Q 'COLLATION DAS TABELAS POR BANCO' "SELECT TABLE_SCHEMA banco, TABLE_COLLATION collation_tabela, COUNT(*) tabelas FROM information_schema.TABLES WHERE TABLE_SCHEMA IN ($lista) AND TABLE_TYPE='BASE TABLE' GROUP BY 1,2 ORDER BY 1,2"
    Q 'COLLATION COM QUE AS VIEWS FORAM CRIADAS' "SELECT TABLE_SCHEMA banco, COLLATION_CONNECTION, COUNT(*) views FROM information_schema.VIEWS WHERE TABLE_SCHEMA IN ($lista) GROUP BY 1,2 ORDER BY 1,2"
    Q 'COLUNAS DE TEXTO COM COLLATION DIFERENTE DA TABELA (top 40)' "SELECT c.TABLE_SCHEMA banco, c.TABLE_NAME tabela, c.COLUMN_NAME coluna, c.COLLATION_NAME col_coluna, t.TABLE_COLLATION col_tabela FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME AND t.TABLE_TYPE='BASE TABLE' WHERE c.TABLE_SCHEMA IN ($lista) AND c.COLLATION_NAME IS NOT NULL AND c.COLLATION_NAME<>t.TABLE_COLLATION LIMIT 40"

    Q 'CONSULTAS MAIS PESADAS (sys.statement_analysis, top 25 por tempo total)' "SELECT db banco, exec_count execucoes, total_latency tempo_total, avg_latency tempo_medio, rows_examined_avg linhas_lidas_media, rows_sent_avg linhas_enviadas_media, full_scan, tmp_disk_tables tmp_disco, LEFT(REPLACE(query,'\n',' '),220) consulta FROM sys.statement_analysis WHERE db IN ($lista) ORDER BY total_latency DESC LIMIT 25"
    Q 'TABELAS MAIS LIDAS POR INTEIRO (sys.schema_tables_with_full_table_scans, top 30)' "SELECT object_schema banco, object_name tabela, rows_full_scanned linhas_lidas, latency tempo FROM sys.schema_tables_with_full_table_scans WHERE object_schema IN ($lista) ORDER BY rows_full_scanned DESC LIMIT 30"
    Q 'ÍNDICES REDUNDANTES (sys.schema_redundant_indexes, top 60)' "SELECT table_schema banco, table_name tabela, redundant_index_name indice_redundante, dominant_index_name coberto_por, sql_drop_index FROM sys.schema_redundant_indexes WHERE table_schema IN ($lista) LIMIT 60"
    Q 'ÍNDICES SEM USO DESDE O ÚLTIMO INÍCIO (contagem por banco)' "SELECT object_schema banco, COUNT(*) indices_sem_uso FROM sys.schema_unused_indexes WHERE object_schema IN ($lista) GROUP BY 1 ORDER BY 2 DESC"
    Q 'TEMPO DE ESPERA POR TABELA (I/O, top 25)' "SELECT table_schema banco, table_name tabela, total_latency tempo_total, rows_fetched linhas_lidas, rows_inserted, rows_updated, rows_deleted FROM sys.schema_table_statistics WHERE table_schema IN ($lista) ORDER BY total_latency DESC LIMIT 25"
}
finally {
    if (Test-Path $cnf) { Remove-Item $cnf -Force }
}
Write-Host "Relatório gravado em $rel" -ForegroundColor Green
