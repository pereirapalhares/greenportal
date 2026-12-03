<#
.SYNOPSIS
  Coleta, só com leituras, os dados para a análise de performance das views do GreenPortal.

.DESCRIPTION
  Grava em E:\backup\analise_views_AAAAMMDD_HHMM:
    views_<banco>.tsv     nome e definição de cada view (information_schema.VIEWS)
    explain_<banco>.txt   plano (EXPLAIN) de SELECT * de cada view
    tempo_<banco>.tsv     tempo de um SELECT COUNT(*) de cada view, com limite por view (MAX_EXECUTION_TIME)
    consultas.txt         as consultas mais pesadas desde o último início do MySQL (sys.x$statement_analysis)
    indices_<banco>.tsv   índices de todas as tabelas
    tabelas_<banco>.tsv   linhas e tamanho de todas as tabelas
  Nada é alterado. A senha é pedida na hora; o arquivo de credenciais fica em %LOCALAPPDATA%\GreenPortal\dump e é apagado ao final.
  A medição de tempo executa as views de verdade: rode fora do horário de pico. Cada view é interrompida em -LimiteMs.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\diagnostico-views-mysql.ps1
#>
param(
    [string[]]$Bancos      = @('gatlas_dbp','gcrown_dbp','gganchieta_dbp','ggdamericana_dbp','ghype_dbp',
                               'glegislacao_dbp','gluxottica_dbp','gmodelo2_dbp','gmodelo_dbp','guniversal_dbp'),
    [string[]]$ExplainEm   = @('gcrown_dbp','gatlas_dbp','gluxottica_dbp','glegislacao_dbp','guniversal_dbp'),
    [string[]]$MedirEm     = @('gcrown_dbp','gatlas_dbp','glegislacao_dbp','guniversal_dbp'),
    [int]$LimiteMs         = 15000,
    [string]$Destino       = 'E:\backup',
    [string]$MysqlBin      = 'E:\wamp\bin\mysql\mysql8.4.7\bin',
    [string]$Usuario       = 'root',
    [string]$Servidor      = 'localhost',
    [int]$Porta            = 3306
)

$ErrorActionPreference = 'Stop'
$mysql = Join-Path $MysqlBin 'mysql.exe'
if (-not (Test-Path $mysql)) { throw "Não encontrei $mysql. Ajuste -MysqlBin." }
$pasta = Join-Path $Destino ('analise_views_' + (Get-Date -Format 'yyyyMMdd_HHmm'))
New-Item -ItemType Directory -Force -Path $pasta | Out-Null
$utf8 = New-Object Text.UTF8Encoding($false)
function Log([string]$m, [string]$cor = 'Gray') { Write-Host ((Get-Date -Format 'HH:mm:ss') + '  ' + $m) -ForegroundColor $cor }

$seg   = Read-Host "Senha do MySQL para $Usuario@$Servidor" -AsSecureString
$bstr  = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($seg)
$senha = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
$pastaCnf = Join-Path $env:LOCALAPPDATA 'GreenPortal\dump'
New-Item -ItemType Directory -Force -Path $pastaCnf | Out-Null
$cnf = Join-Path $pastaCnf ('gp_views_' + [guid]::NewGuid().ToString('N') + '.cnf')
$senhaCnf = $senha.Replace('\', '\\').Replace('"', '\"')
$conteudoCnf = "[client]`r`nuser=$Usuario`r`npassword=`"$senhaCnf`"`r`nhost=$Servidor`r`nport=$Porta`r`ndefault-character-set=utf8mb4`r`n"
$senha = $null; $senhaCnf = $null
function Garantir-Cnf {
    if (Test-Path $script:cnf) { return }
    [IO.File]::WriteAllText($script:cnf, $script:conteudoCnf, $script:utf8)
    $acl = Get-Acl $script:cnf
    $acl.SetAccessRuleProtection($true, $false)
    $acl.Access | ForEach-Object { [void]$acl.RemoveAccessRule($_) }
    $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule([Security.Principal.WindowsIdentity]::GetCurrent().Name, 'FullControl', 'Allow')))
    Set-Acl $script:cnf $acl
}
# Roda um SQL (texto ou arquivo) e grava a saída; --force segue depois de erro (views inválidas, tempo esgotado).
function Rodar([string]$banco, [string]$sqlTexto, [string]$saida, [switch]$Tabela) {
    Garantir-Cnf
    $arqSql = Join-Path $pastaCnf ('q_' + [guid]::NewGuid().ToString('N') + '.sql')
    [IO.File]::WriteAllText($arqSql, $sqlTexto, $script:utf8)
    $fmt = if ($Tabela) { '--table' } else { '--batch' }
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $argsMy = @("--defaults-extra-file=$cnf", $fmt, '--force', "--init-command=SET SESSION collation_connection='utf8mb4_general_ci'")
    if ($banco) { $argsMy += $banco }
    $out = Get-Content -Raw -Encoding UTF8 $arqSql | & $mysql @argsMy 2>&1
    $ErrorActionPreference = $eap
    Remove-Item $arqSql -Force -ErrorAction SilentlyContinue
    [IO.File]::WriteAllLines($saida, [string[]]($out | ForEach-Object { "$_" }), $script:utf8)
}
function Nomes([string]$banco) {
    Garantir-Cnf
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $r = & $mysql "--defaults-extra-file=$cnf" --batch --skip-column-names -e "SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA='$banco' ORDER BY TABLE_NAME" 2>&1
    $ErrorActionPreference = $eap
    return @($r | ForEach-Object { "$_".Trim() } | Where-Object { $_ -match '^[A-Za-z0-9_]+$' })
}

try {
    Log "Destino: $pasta" 'Cyan'
    Log 'Consultas mais pesadas desde o último início...'
    Rodar '' "SELECT VARIABLE_VALUE AS uptime_s FROM performance_schema.global_status WHERE VARIABLE_NAME='Uptime';
SELECT db, exec_count, ROUND(total_latency/1e12,2) total_s, ROUND(avg_latency/1e9,2) media_ms, ROUND(max_latency/1e9,2) max_ms,
       rows_examined, ROUND(rows_examined_avg) lidas_media, ROUND(rows_sent_avg) enviadas_media, full_scan, tmp_tables, tmp_disk_tables, rows_sorted,
       REPLACE(REPLACE(query,'\n',' '),'\r',' ') AS consulta
  FROM sys.x`$statement_analysis WHERE db IS NOT NULL ORDER BY total_latency DESC LIMIT 200;" (Join-Path $pasta 'consultas.tsv')

    foreach ($b in $Bancos) {
        Log "$b : definições das views, índices e tabelas..."
        Rodar '' "SELECT TABLE_NAME AS view_name, REPLACE(REPLACE(VIEW_DEFINITION,'\n',' '),'\r',' ') AS definicao FROM information_schema.VIEWS WHERE TABLE_SCHEMA='$b' ORDER BY TABLE_NAME;" (Join-Path $pasta "views_$b.tsv")
        Rodar '' "SELECT TABLE_NAME tabela, INDEX_NAME indice, NON_UNIQUE nao_unico, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) colunas, MAX(CARDINALITY) cardinalidade FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='$b' GROUP BY 1,2,3 ORDER BY 1,2;" (Join-Path $pasta "indices_$b.tsv")
        Rodar '' "SELECT TABLE_NAME tabela, ENGINE motor, TABLE_ROWS linhas, ROUND(DATA_LENGTH/1048576,1) dados_mb, ROUND(INDEX_LENGTH/1048576,1) indices_mb, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA='$b' AND TABLE_TYPE='BASE TABLE' ORDER BY 1;" (Join-Path $pasta "tabelas_$b.tsv")
    }

    foreach ($b in $ExplainEm) {
        $vs = Nomes $b
        Log "$b : EXPLAIN de $($vs.Count) views..."
        $sb = New-Object Text.StringBuilder
        foreach ($v in $vs) { [void]$sb.AppendLine("SELECT '##VIEW $v' AS marca;"); [void]$sb.AppendLine("EXPLAIN SELECT * FROM ``$v``;") }
        Rodar $b $sb.ToString() (Join-Path $pasta "explain_$b.txt")
    }

    $inicioMedicao = Get-Date
    foreach ($b in $MedirEm) {
        $vs = Nomes $b
        Log "$b : medindo $($vs.Count) views (até $LimiteMs ms cada)..." 'Yellow'
        $sb = New-Object Text.StringBuilder
        [void]$sb.AppendLine("SET SESSION max_execution_time = $LimiteMs;")
        foreach ($v in $vs) {
            [void]$sb.AppendLine("SET @t := NOW(6), @c := NULL;")
            [void]$sb.AppendLine("SELECT /*+ MAX_EXECUTION_TIME($LimiteMs) */ COUNT(*) INTO @c FROM ``$v``;")
            [void]$sb.AppendLine("SELECT '$v' AS view_name, TIMESTAMPDIFF(MICROSECOND, @t, NOW(6)) DIV 1000 AS ms, @c AS linhas;")
        }
        Rodar $b $sb.ToString() (Join-Path $pasta "tempo_$b.tsv")
    }
    Log ("Medição: " + [int]((Get-Date) - $inicioMedicao).TotalMinutes + " min") 'Cyan'
}
finally {
    if (Test-Path $cnf) { Remove-Item $cnf -Force }
    $conteudoCnf = $null
}
Log "Concluído. Arquivos em $pasta" 'Green'
