<#
.SYNOPSIS
  Dump completo (tabelas com dados, views, procedures, funções, triggers e eventos) dos bancos do GreenPortal.

.DESCRIPTION
  Um arquivo .sql por banco, com CREATE DATABASE/USE, numa pasta com data e hora.
  A senha é pedida na hora (não fica no script nem no histórico). O arquivo de credenciais é temporário,
  só o usuário atual pode lê-lo, e é apagado ao final, mesmo em caso de erro.
  No fim, confere quantas procedures/funções, views e tabelas cada dump trouxe contra o banco.
  A sessão do mysqldump usa utf8mb4_general_ci (a collation em que o portal criou as views): na padrão do MySQL 8
  (utf8mb4_0900_ai_ci) o SHOW CREATE de views como vw_fornecedor_ranking_calculo falha com "Illegal mix of collations"
  e o dump para no meio do banco (mesma regra do backup-worker.php).

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\dump-bancos.ps1
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\dump-bancos.ps1 -Destino D:\backup -Compactar
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\dump-bancos.ps1 -Bancos gcrown_dbp,guniversal_dbp
#>
param(
    [string[]]$Bancos = @('gatlas_dbp','gcrown_dbp','gganchieta_dbp','ggdamericana_dbp','ghype_dbp',
                          'glegislacao_dbp','gluxottica_dbp','gmodelo2_dbp','gmodelo_dbp','guniversal_dbp'),
    [string]$Destino  = 'E:\backup',
    [string]$MysqlBin = 'E:\wamp\bin\mysql\mysql8.4.7\bin',
    [string]$Usuario  = 'root',
    [string]$Servidor = 'localhost',
    [int]$Porta       = 3306,
    [switch]$Compactar
)

$ErrorActionPreference = 'Stop'
$dump  = Join-Path $MysqlBin 'mysqldump.exe'
$mysql = Join-Path $MysqlBin 'mysql.exe'
foreach ($exe in $dump, $mysql) { if (-not (Test-Path $exe)) { throw "Não encontrei $exe. Ajuste -MysqlBin." } }

$pasta = Join-Path $Destino ('dump_' + (Get-Date -Format 'yyyyMMdd_HHmm'))
New-Item -ItemType Directory -Force -Path $pasta | Out-Null
$logGeral = Join-Path $pasta 'dump.log'
function Log([string]$msg, [string]$cor = 'Gray') {
    $linha = (Get-Date -Format 'HH:mm:ss') + '  ' + $msg
    Write-Host $linha -ForegroundColor $cor
    Add-Content -Path $logGeral -Value $linha -Encoding UTF8
}

# senha pedida na hora
$seg   = Read-Host "Senha do MySQL para $Usuario@$Servidor" -AsSecureString
$bstr  = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($seg)
$senha = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)

# arquivo de credenciais temporário, legível só pelo usuário atual, numa pasta própria (fora do %TEMP%, que é limpo por
# outros processos). É regravado antes de cada chamada ao MySQL se tiver sumido e apagado ao final.
$pastaCnf = Join-Path $env:LOCALAPPDATA 'GreenPortal\dump'
New-Item -ItemType Directory -Force -Path $pastaCnf | Out-Null
$cnf = Join-Path $pastaCnf ('gp_dump_' + [guid]::NewGuid().ToString('N') + '.cnf')
$senhaCnf = $senha.Replace('\', '\\').Replace('"', '\"')
$conteudoCnf = "[client]`r`nuser=$Usuario`r`npassword=`"$senhaCnf`"`r`nhost=$Servidor`r`nport=$Porta`r`ndefault-character-set=utf8mb4`r`n"
$senha = $null; $senhaCnf = $null
function Garantir-Cnf {
    if (Test-Path $script:cnf) { return }
    [IO.File]::WriteAllText($script:cnf, $script:conteudoCnf, (New-Object Text.UTF8Encoding($false)))
    $acl = Get-Acl $script:cnf
    $acl.SetAccessRuleProtection($true, $false)
    $acl.Access | ForEach-Object { [void]$acl.RemoveAccessRule($_) }
    $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule([Security.Principal.WindowsIdentity]::GetCurrent().Name, 'FullControl', 'Allow')))
    Set-Acl $script:cnf $acl
}

function Consulta([string]$sql) {
    Garantir-Cnf
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $saida = & $mysql "--defaults-extra-file=$cnf" --batch --skip-column-names -e $sql 2>&1
    $codigo = $LASTEXITCODE
    $ErrorActionPreference = $eap
    if ($codigo -ne 0) { throw ("Erro do mysql: " + ($saida | Out-String)) }
    return ($saida | Out-String).Trim()
}

$resumo = @()
try {
    Log ("Destino: $pasta") 'Cyan'
    Log ("Conexão: " + (Consulta 'SELECT CONCAT(CURRENT_USER(), '' - MySQL '', VERSION())')) 'Cyan'

    foreach ($b in $Bancos) {
        $arq = Join-Path $pasta "$b.sql"
        $err = Join-Path $pasta "$b.erro.log"
        $existe = Consulta "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$b'"
        if ($existe -ne '1') { Log "$b : banco não existe, pulado" 'Yellow'; $resumo += [pscustomobject]@{Banco=$b; Situacao='não existe'}; continue }

        Log "$b : iniciando dump..."
        $ini = Get-Date
        Garantir-Cnf
        & $dump "--defaults-extra-file=$cnf" `
            --single-transaction --quick `
            --routines --triggers --events `
            --hex-blob --no-tablespaces --set-gtid-purged=OFF `
            --default-character-set=utf8mb4 `
            "--init-command=SET SESSION collation_connection='utf8mb4_general_ci'" `
            --databases $b `
            "--result-file=$arq" `
            "--log-error=$err"
        $codigo = $LASTEXITCODE
        $seg = [int]((Get-Date) - $ini).TotalSeconds
        $mb = if (Test-Path $arq) { [math]::Round((Get-Item $arq).Length / 1MB, 1) } else { 0 }

        # conferência: o que existe no banco x o que entrou no arquivo
        $tabBanco  = [int](Consulta "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$b' AND TABLE_TYPE='BASE TABLE'")
        $viewBanco = [int](Consulta "SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA='$b'")
        $rotBanco  = [int](Consulta "SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='$b'")
        $tabArq = 0; $viewArq = 0; $rotArq = 0
        if (Test-Path $arq) {
            $tabArq  = (Select-String -Path $arq -Pattern '^CREATE TABLE ' | Measure-Object).Count
            $viewArq = (Select-String -Path $arq -Pattern '^/\*!50001 VIEW `' | Measure-Object).Count
            $rotArq  = (Select-String -Path $arq -Pattern '^CREATE DEFINER=.*(PROCEDURE|FUNCTION) ' | Measure-Object).Count
        }
        $ok = ($codigo -eq 0) -and ($tabArq -ge $tabBanco) -and ($viewArq -ge $viewBanco) -and ($rotArq -ge $rotBanco)
        if ((Test-Path $err) -and (Get-Item $err).Length -eq 0) { Remove-Item $err }
        $sit = if ($ok) { 'ok' } elseif ($codigo -ne 0) { "ERRO (código $codigo, veja $b.erro.log)" } else { 'CONFERIR contagens' }
        Log ("$b : $sit - $mb MB em $seg s; tabelas $tabArq/$tabBanco, views $viewArq/$viewBanco, procedures+funções $rotArq/$rotBanco") ($(if ($ok) { 'Green' } else { 'Red' }))
        $resumo += [pscustomobject]@{Banco=$b; Situacao=$sit; MB=$mb; Segundos=$seg; Tabelas="$tabArq/$tabBanco"; Views="$viewArq/$viewBanco"; Rotinas="$rotArq/$rotBanco"}
    }
}
finally {
    if (Test-Path $cnf) { Remove-Item $cnf -Force }
    $conteudoCnf = $null
}

$resumo | Format-Table -AutoSize | Out-String | ForEach-Object { Write-Host $_; Add-Content -Path $logGeral -Value $_ -Encoding UTF8 }

if ($Compactar) {
    $zip = "$pasta.zip"
    Log "Compactando em $zip ..."
    Compress-Archive -Path (Join-Path $pasta '*') -DestinationPath $zip -Force
    Log ("Zip: " + [math]::Round((Get-Item $zip).Length / 1MB, 1) + " MB") 'Green'
}

$falhas = @($resumo | Where-Object { $_.Situacao -ne 'ok' -and $_.Situacao -ne 'não existe' }).Count
if ($falhas -gt 0) { Log "$falhas banco(s) com problema. Veja $logGeral" 'Red'; exit 1 }
Log 'Concluído sem erros.' 'Green'
exit 0
