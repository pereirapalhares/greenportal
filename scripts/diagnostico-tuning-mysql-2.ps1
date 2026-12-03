<#
.SYNOPSIS
  Segunda coleta (só leituras) para o tuning do MySQL do GreenPortal: consultas mais pesadas, índices das tabelas
  mais lidas por inteiro e origem das conexões recusadas.

.DESCRIPTION
  Grava um relatório em texto (sem senhas). Não altera nada no banco.
  A senha é pedida na hora; o arquivo de credenciais é temporário e apagado ao final.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\diagnostico-tuning-mysql-2.ps1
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
$rel = Join-Path $Destino ('tuning2_' + (Get-Date -Format 'yyyyMMdd_HHmm') + '.txt')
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
    # sem forçar a collation da sessão: as views do schema sys comparam com a padrão do servidor (utf8mb4_0900_ai_ci)
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $saida = & $mysql "--defaults-extra-file=$cnf" --table -e $sql 2>&1
    $ErrorActionPreference = $eap
    Esc (($saida | ForEach-Object { "$_" }) -join "`r`n")
}
$lista = ($Bancos | ForEach-Object { "'$_'" }) -join ','

try {
    Q 'CONSULTAS MAIS PESADAS POR TEMPO TOTAL (sys.x$statement_analysis, top 30)' "SELECT db banco, exec_count execucoes, ROUND(total_latency/1e12,1) total_s, ROUND(avg_latency/1e9,1) media_ms, ROUND(rows_examined_avg) lidas_media, ROUND(rows_sent_avg) enviadas_media, IF(full_scan='*','sim','') leitura_inteira, tmp_disk_tables tmp_disco, LEFT(REPLACE(REPLACE(query,'\n',' '),'\r',' '),700) consulta FROM sys.x`$statement_analysis WHERE db IN ($lista) ORDER BY total_latency DESC LIMIT 30"
    Q 'CONSULTAS QUE LEEM TABELAS INTEIRAS (sys.x$statements_with_full_table_scans, top 30 por linhas lidas)' "SELECT db banco, exec_count execucoes, ROUND(total_latency/1e12,1) total_s, no_index_used_count sem_indice, rows_examined linhas_lidas, ROUND(rows_examined_avg) lidas_media, LEFT(REPLACE(REPLACE(query,'\n',' '),'\r',' '),700) consulta FROM sys.x`$statements_with_full_table_scans WHERE db IN ($lista) ORDER BY rows_examined DESC LIMIT 30"
    Q 'ÍNDICES DAS TABELAS MAIS LIDAS POR INTEIRO' "SELECT s.TABLE_SCHEMA banco, s.TABLE_NAME tabela, s.INDEX_NAME indice, IF(s.NON_UNIQUE=0,'único','') unico, GROUP_CONCAT(s.COLUMN_NAME ORDER BY s.SEQ_IN_INDEX) colunas, MAX(s.CARDINALITY) cardinalidade FROM information_schema.STATISTICS s WHERE s.TABLE_SCHEMA IN ($lista) AND s.TABLE_NAME IN ('li_licencas','responsabilidade_atribuicoes','legislacaoxalteracao','nc_planodeacao','busca_embedding','busca_indice','agenda_eventos','nc_indicacao_ocorrencia','fo_fornecedorxcriterios_historico','legislacao','menus','legislacaoxsituacao','fo_fornecedores','fo_funcionarios','green_tasks') AND s.TABLE_SCHEMA IN ('gcrown_dbp','gmodelo_dbp','glegislacao_dbp','guniversal_dbp','gluxottica_dbp') GROUP BY 1,2,3,4 ORDER BY 1,2,3"
    Q 'LINHAS E TAMANHO DESSAS TABELAS' "SELECT TABLE_SCHEMA banco, TABLE_NAME tabela, TABLE_ROWS linhas_aprox, ROUND(DATA_LENGTH/1048576) dados_mb, ROUND(INDEX_LENGTH/1048576) indices_mb FROM information_schema.TABLES WHERE TABLE_SCHEMA IN ('gcrown_dbp','gmodelo_dbp','glegislacao_dbp','guniversal_dbp','gluxottica_dbp') AND TABLE_NAME IN ('li_licencas','responsabilidade_atribuicoes','legislacaoxalteracao','nc_planodeacao','busca_embedding','busca_indice','agenda_eventos','nc_indicacao_ocorrencia','fo_fornecedorxcriterios_historico','legislacao','menus','legislacaoxsituacao','fo_fornecedores','fo_funcionarios','green_tasks') ORDER BY 1,2"
    Q 'CONEXÕES RECUSADAS POR ORIGEM (performance_schema.host_cache)' "SELECT IP, HOST, SUM_CONNECT_ERRORS erros, COUNT_AUTHENTICATION_ERRORS autenticacao, COUNT_HANDSHAKE_ERRORS handshake, COUNT_HOST_BLOCKED_ERRORS bloqueado, FIRST_SEEN primeira, LAST_SEEN ultima FROM performance_schema.host_cache ORDER BY SUM_CONNECT_ERRORS+COUNT_AUTHENTICATION_ERRORS+COUNT_HANDSHAKE_ERRORS DESC LIMIT 25"
    Q 'CONTAS QUE CONECTAM (performance_schema.accounts)' "SELECT USER usuario, HOST origem, CURRENT_CONNECTIONS atuais, TOTAL_CONNECTIONS total FROM performance_schema.accounts ORDER BY TOTAL_CONNECTIONS DESC LIMIT 20"
    Q 'REDE DO MYSQL' "SELECT VARIABLE_NAME, VARIABLE_VALUE FROM performance_schema.global_variables WHERE VARIABLE_NAME IN ('bind_address','skip_networking','max_connect_errors','host_cache_size','mysqlx','require_secure_transport') ORDER BY 1"
    Q 'USUÁRIOS DO MYSQL E DE ONDE PODEM ENTRAR (sem senha)' "SELECT User usuario, Host origem, plugin, account_locked bloqueada FROM mysql.user ORDER BY 1,2"
}
finally {
    if (Test-Path $cnf) { Remove-Item $cnf -Force }
}
Write-Host "Relatório gravado em $rel" -ForegroundColor Green
