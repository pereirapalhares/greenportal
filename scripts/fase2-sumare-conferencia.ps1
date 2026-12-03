<#
.SYNOPSIS
  Fase 2 (Sumaré) — conferência antes de pedir a Migração geral. Só faz leituras; nada é gravado no banco.

.DESCRIPTION
  Confere o que o migracao-worker vai precisar para criar o gluxotticasumare_dbp:
    1. o banco destino ainda não existe e os bancos do legado existem;
    2. a pasta do GED da Sumaré existe (o worker recusa a solicitação se não existir);
    3. o mysqldump da estrutura do gmodelo_dbp, com as MESMAS opções do worker, termina sem erro
       (em 30/11 o dump do Atlas parou numa view por collation; aqui confirmamos que o do gmodelo passa);
    4. cadastro da empresa 141 no universal e a tarefa agendada do worker.
  Grava em E:\backup\fase2_precheck_AAAAMMDD_HHMM (o arquivo do dump é apagado no fim; fica só o log).

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\fase2-sumare-conferencia.ps1
#>
param(
    [string]$Destino   = 'gluxotticasumare_dbp',
    [string[]]$Origens = @('green_luxottica_sumare','green_luxottica_sumare_seguranca'),
    [string]$PastaGed  = 'E:\projetoGreen\GED\green_luxottica_sumare',
    [string]$Backup    = 'E:\backup',
    [string]$MysqlBin  = 'E:\wamp\bin\mysql\mysql8.4.7\bin',
    [string]$Usuario   = 'root',
    [string]$Servidor  = 'localhost',
    [int]$Porta        = 3306
)

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = New-Object Text.UTF8Encoding($false)
$mysql = Join-Path $MysqlBin 'mysql.exe'; $mysqldump = Join-Path $MysqlBin 'mysqldump.exe'
$pasta = Join-Path $Backup ('fase2_precheck_' + (Get-Date -Format 'yyyyMMdd_HHmm'))
New-Item -ItemType Directory -Force -Path $pasta | Out-Null
$utf8 = New-Object Text.UTF8Encoding($false)
$rel = New-Object Text.StringBuilder
function Rel([string]$m, [string]$cor = 'Gray') { Write-Host ((Get-Date -Format 'HH:mm:ss') + '  ' + $m) -ForegroundColor $cor; [void]$script:rel.AppendLine($m) }
$problemas = 0
function Problema([string]$m) { $script:problemas++; Rel ("  PROBLEMA: " + $m) 'Red' }

$seg   = Read-Host "Senha do MySQL para $Usuario@$Servidor" -AsSecureString
$bstr  = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($seg)
$senha = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
$pastaCnf = Join-Path $env:LOCALAPPDATA 'GreenPortal\dump'
New-Item -ItemType Directory -Force -Path $pastaCnf | Out-Null
$cnf = Join-Path $pastaCnf ('gp_f2_' + [guid]::NewGuid().ToString('N') + '.cnf')
$senhaCnf = $senha.Replace('\', '\\').Replace('"', '\"')
$conteudoCnf = "[client]`r`nuser=$Usuario`r`npassword=`"$senhaCnf`"`r`nhost=$Servidor`r`nport=$Porta`r`n"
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
function Valor([string]$sql) {
    Garantir-Cnf
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $out = & $mysql "--defaults-extra-file=$cnf" --batch --skip-column-names -e $sql 2>&1
    $cod = $LASTEXITCODE; $ErrorActionPreference = $eap
    if ($cod -ne 0) { throw ("Erro no MySQL: " + ($out | Out-String).Trim()) }
    return @($out | ForEach-Object { "$_" })
}

try {
    Rel ("Conexão: " + (Valor "SELECT CURRENT_USER()")[0]) 'Cyan'
    Rel "Pasta: $pasta" 'Cyan'

    Rel '1. Bancos' 'White'
    $existe = (Valor "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$Destino'")[0]
    if ($existe -ne '0') { Problema "o banco $Destino JÁ EXISTE — o worker não recria a estrutura de um banco existente" } else { Rel "  $Destino ainda não existe (ok)" 'Green' }
    foreach ($o in $Origens) {
        $e = (Valor "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$o'")[0]
        if ($e -eq '0') { Problema "banco do legado $o não encontrado" } else {
            $n = (Valor "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$o' AND TABLE_TYPE='BASE TABLE'")[0]
            Rel "  $o existe ($n tabelas) (ok)" 'Green'
        }
    }

    Rel '2. Pasta do GED' 'White'
    if (Test-Path -LiteralPath $PastaGed -PathType Container) {
        $qtd = (Get-ChildItem -LiteralPath $PastaGed -Recurse -File -ErrorAction SilentlyContinue | Measure-Object).Count
        Rel "  $PastaGed existe ($qtd arquivos) (ok)" 'Green'
    } else {
        Problema "a pasta $PastaGed não existe; o worker recusa a solicitação sem ela"
        $raiz = Split-Path $PastaGed -Parent
        if (Test-Path -LiteralPath $raiz) {
            $parecidas = Get-ChildItem -LiteralPath $raiz -Directory -ErrorAction SilentlyContinue | Where-Object { $_.Name -match 'luxot|sumar' } | ForEach-Object { $_.Name }
            Rel ("  Pastas parecidas em ${raiz}: " + $(if ($parecidas) { $parecidas -join ', ' } else { 'nenhuma' })) 'Yellow'
        } else { Rel "  A pasta $raiz também não existe" 'Yellow' }
    }

    Rel '3. Estrutura do gmodelo_dbp com as mesmas opções do worker' 'White'
    Garantir-Cnf
    $arqDump = Join-Path $pasta 'estrutura_gmodelo.sql'; $arqErr = Join-Path $pasta 'mysqldump_erros.log'
    $ini = Get-Date
    $p = Start-Process -FilePath $mysqldump -ArgumentList @("--defaults-extra-file=`"$cnf`"", '--no-data', '--routines', '--triggers', '--events', '--hex-blob', 'gmodelo_dbp') `
         -RedirectStandardOutput $arqDump -RedirectStandardError $arqErr -NoNewWindow -Wait -PassThru
    $seg2 = [int]((Get-Date) - $ini).TotalSeconds
    $erros = if (Test-Path $arqErr) { (Get-Content -Raw $arqErr) } else { '' }
    $tam = if (Test-Path $arqDump) { (Get-Item $arqDump).Length } else { 0 }
    if ($p.ExitCode -ne 0) { Problema ("mysqldump terminou com código $($p.ExitCode) em $seg2 s: " + "$erros".Trim()) }
    else {
        $txt = Get-Content -Raw -Encoding UTF8 $arqDump
        $tabs = ([regex]::Matches($txt, '(?m)^CREATE TABLE ')).Count
        $views = ([regex]::Matches($txt, '(?m)^/\*!50001 VIEW ')).Count
        $rots = ([regex]::Matches($txt, '(?m)^CREATE DEFINER=\S+ (PROCEDURE|FUNCTION) ')).Count + ([regex]::Matches($txt, '(?m)^/\*!50003 CREATE\*/ /\*!50020 DEFINER=\S+\*/ /\*!50003 (PROCEDURE|FUNCTION) ')).Count
        $gats = ([regex]::Matches($txt, '(?m)TRIGGER `')).Count
        Rel ("  dump ok em $seg2 s ({0:n0} KB): {1} tabelas, {2} views, {3} procedures/funções, {4} gatilhos" -f ($tam/1KB), $tabs, $views, $rots, $gats) 'Green'
        if ("$erros".Trim()) { Rel ("  avisos: " + "$erros".Trim()) 'Yellow' }
        $esperado = Valor "SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='gmodelo_dbp' AND TABLE_TYPE='BASE TABLE'), (SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA='gmodelo_dbp'), (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='gmodelo_dbp'), (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='gmodelo_dbp')"
        Rel ("  no banco: tabelas, views, rotinas, gatilhos = " + ($esperado[0] -replace "`t", ', ')) 'Gray'
        $outrosBancos = [regex]::Matches($txt, '`(g[a-z0-9]+_dbp|green_[a-z0-9_]+)`\.') | ForEach-Object { $_.Groups[1].Value } | Where-Object { $_ -ne 'gmodelo_dbp' } | Group-Object | ForEach-Object { "$($_.Name) ($($_.Count))" }
        Rel ("  referências a outros bancos na estrutura: " + $(if ($outrosBancos) { $outrosBancos -join ', ' } else { 'nenhuma' })) 'Gray'
        $proprio = ([regex]::Matches($txt, '`gmodelo_dbp`\.')).Count
        if ($proprio -gt 0) { Problema "a estrutura cita gmodelo_dbp pelo nome $proprio vez(es): esses objetos no banco novo apontariam para o gmodelo" } else { Rel '  nenhum objeto cita gmodelo_dbp pelo nome (ok)' 'Green' }
    }
    Remove-Item $arqDump -ErrorAction SilentlyContinue

    Rel '4. Cadastro no universal' 'White'
    $cad = Valor "SELECT CONCAT_WS(' | ', e.codempresa, e.banco_dados, c.banco_legado, c.banco_legado_seguranca, c.banco_novo, c.status_migracao, CONCAT('sincronismo=', c.sincronismo_ativo)) FROM guniversal_dbp.empresa e LEFT JOIN guniversal_dbp.empresa_migracao_config c ON c.codempresa=e.codempresa WHERE e.codempresa=141"
    Rel ("  empresa 141: " + ($cad -join ' ; ')) 'Gray'
    $sol = Valor "SELECT CONCAT_WS(' | ', codsolicitacao, status, criado_em, IFNULL(erro,'')) FROM guniversal_dbp.migracao_solicitacoes WHERE codempresa=141 OR banco_destino='$Destino' ORDER BY codsolicitacao"
    Rel ("  solicitações já feitas para a Sumaré: " + $(if ($sol) { $sol -join ' ; ' } else { 'nenhuma' })) 'Gray'
    $fila = Valor "SELECT COUNT(*) FROM guniversal_dbp.migracao_solicitacoes WHERE status NOT LIKE 'FINALIZADO%' AND status NOT LIKE 'ERRO%' AND status NOT LIKE 'CANCEL%'"
    Rel ("  solicitações de outras empresas ainda abertas na fila: " + $fila[0]) 'Gray'

    Rel '5. Tarefa agendada do worker' 'White'
    $t = Get-ScheduledTask -ErrorAction SilentlyContinue | Where-Object { $_.TaskName -match 'migrac' }
    if ($t) { foreach ($x in $t) { $i = $x | Get-ScheduledTaskInfo; Rel ("  {0}{1}: {2}, última execução {3}, resultado {4}" -f $x.TaskPath, $x.TaskName, $x.State, $i.LastRunTime, $i.LastTaskResult) 'Gray' } }
    else { Problema 'nenhuma tarefa agendada com "migrac" no nome — o worker não vai pegar a solicitação' }
}
finally {
    if (Test-Path $cnf) { Remove-Item $cnf -Force }
    $conteudoCnf = $null
    Rel $(if ($problemas) { "$problemas problema(s) — corrigir antes de pedir a migração" } else { 'Nenhum problema: pode pedir a Migração geral' }) $(if ($problemas) { 'Red' } else { 'Green' })
    [IO.File]::WriteAllText((Join-Path $pasta 'resultado.txt'), $rel.ToString(), $utf8)
}
