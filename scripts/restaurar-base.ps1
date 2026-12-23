<#
.SYNOPSIS
  Restaura no MySQL local as bases de uma empresa a partir do backup da semana.

.DESCRIPTION
  Bases restauradas, nesta ordem:
    green_legislacao, green_seguranca, green_universal   (comuns)
    <DatabaseName>, <DatabaseName>_seguranca              (da empresa)

  Para cada base, o script:
    1. Procura <base>.zip em E:\projetoGreen\backup\<Semana> (na pasta e nas subpastas).
       - <DatabaseName>.zip e <DatabaseName>_seguranca.zip são obrigatórios e precisam ser recentes
         (modificados há no máximo -MaxDias dias).
       - Para as comuns, sem .zip, usa o .sql que já estiver em <Semana>\<base>\<base>.sql.
    2. Descompacta do .zip só o arquivo <base>.sql, para E:\projetoGreen\backup\<Semana>\<base>\<base>.sql, e só se o .zip
       for mais novo que o .sql que já estiver lá. Se o .sql existente for igual ou mais novo, ele é mantido e usado.
       Se o .zip não trouxer <base>.sql, essa base não é restaurada.
    3. Cria a base se não existir e importa o .sql com o mysql.exe.

  Senha: o script NÃO guarda senha. Ela é pedida na hora (ou lida de um arquivo de opções do MySQL
  que você já tenha, via -ArquivoOpcoes) e vai para um arquivo temporário, legível só pelo seu usuário,
  apagado no fim — assim ela não aparece na linha de comando nem na lista de processos.

.EXAMPLE
  .\restaurar-base.ps1 -Semana 2026-52 -DatabaseName gcrown_dbp
.EXAMPLE
  .\restaurar-base.ps1 2026-52 gcrown_dbp -MaxDias 3 -Force
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true, Position = 0)][string]$Semana,
    [Parameter(Mandatory = $true, Position = 1)][string]$DatabaseName,
    [string]$BackupRaiz  = 'E:\projetoGreen\backup',
    [string]$MySqlExe    = 'E:\wamp\bin\mysql\mysql8.4.7\bin\mysql.exe',
    [string]$Servidor    = 'localhost',
    [string]$Usuario     = 'root',
    [int]$MaxDias        = 7,
    [string]$ArquivoOpcoes = '',     # opcional: um .cnf seu com [client] user/password
    [switch]$Force                   # não pede confirmação antes de sobrescrever as bases
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
Set-StrictMode -Version Latest

function Escrever([string]$msg, [string]$cor = 'Gray') { Write-Host ("[{0:HH:mm:ss}] {1}" -f (Get-Date), $msg) -ForegroundColor $cor }

# ---------- validações ----------
if ($DatabaseName -notmatch '^[A-Za-z0-9_]+$') { throw "Nome de base inválido: '$DatabaseName' (use só letras, números e _)." }
if ($Semana -match '[\\/:*?"<>|]')             { throw "Semana inválida: '$Semana'." }
if (-not (Test-Path -LiteralPath $MySqlExe))   { throw "mysql.exe não encontrado em $MySqlExe" }
$pastaSemana = Join-Path $BackupRaiz $Semana
if (-not (Test-Path -LiteralPath $pastaSemana)) { throw "Pasta da semana não encontrada: $pastaSemana" }

$bases = @(
    @{ Nome = 'green_legislacao';          Obrigatorio = $false },
    @{ Nome = 'green_seguranca';           Obrigatorio = $false },
    @{ Nome = 'green_universal';           Obrigatorio = $false },
    @{ Nome = $DatabaseName;               Obrigatorio = $true  },
    @{ Nome = "${DatabaseName}_seguranca"; Obrigatorio = $true  }
)
$limite = (Get-Date).AddDays(-$MaxDias)

# ---------- 1. localizar os arquivos (antes de mexer em qualquer base) ----------
$plano = @()
foreach ($b in $bases) {
    $nome   = $b.Nome
    $pasta  = Join-Path $pastaSemana $nome
    $zip    = Get-ChildItem -LiteralPath $pastaSemana -Filter "$nome.zip" -File -Recurse -ErrorAction SilentlyContinue |
              Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if ($zip) {
        if ($zip.LastWriteTime -lt $limite) {
            $msg = "$($zip.FullName) é de $($zip.LastWriteTime.ToString('dd/MM/yyyy HH:mm')) (mais de $MaxDias dia(s))."
            if ($b.Obrigatorio) { throw "Backup antigo: $msg" } else { Escrever "Aviso — backup antigo: $msg" 'Yellow' }
        }
        $plano += [pscustomobject]@{ Base = $nome; Zip = $zip.FullName; Pasta = $pasta; Sql = $null; Data = $zip.LastWriteTime }
        continue
    }
    if ($b.Obrigatorio) { throw "Não encontrei $nome.zip em $pastaSemana (nem nas subpastas)." }
    $sql = Join-Path $pasta "$nome.sql"
    if (-not (Test-Path -LiteralPath $sql)) { throw "Não encontrei $nome.zip nem $sql." }
    $item = Get-Item -LiteralPath $sql
    if ($item.LastWriteTime -lt $limite) { Escrever "Aviso — $sql é de $($item.LastWriteTime.ToString('dd/MM/yyyy HH:mm')) (mais de $MaxDias dia(s))." 'Yellow' }
    $plano += [pscustomobject]@{ Base = $nome; Zip = $null; Pasta = $pasta; Sql = $sql; Data = $item.LastWriteTime }
}

Escrever "Semana $Semana — bases que serão SUBSTITUÍDAS em ${Servidor}:" 'Cyan'
$plano | ForEach-Object { Write-Host ("   {0,-28} {1}  {2}" -f $_.Base, $_.Data.ToString('dd/MM/yyyy HH:mm'), ($(if ($_.Zip) { $_.Zip } else { $_.Sql }))) }
if (-not $Force) {
    $r = Read-Host 'Os dados atuais dessas bases serão sobrescritos. Digite SIM para continuar'
    if ($r -ne 'SIM') { Escrever 'Cancelado. Nada foi alterado.' 'Yellow'; exit 1 }
}

# ---------- 2. credencial em arquivo temporário ----------
$cnf = $null
if ($ArquivoOpcoes) {
    if (-not (Test-Path -LiteralPath $ArquivoOpcoes)) { throw "Arquivo de opções não encontrado: $ArquivoOpcoes" }
    $cnfUsar = $ArquivoOpcoes
} else {
    $seg = Read-Host "Senha do MySQL para $Usuario@$Servidor" -AsSecureString
    $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($seg)
    try { $senha = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
    $cnf = Join-Path $env:TEMP ("mysql-restaura-{0}.cnf" -f [guid]::NewGuid().ToString('N'))
    $senhaCnf = $senha.Replace('\', '\\').Replace('"', '\"')
    Set-Content -LiteralPath $cnf -Value "[client]`r`nuser=$Usuario`r`npassword=`"$senhaCnf`"`r`nhost=$Servidor`r`n" -Encoding ASCII
    $senha = $null; $senhaCnf = $null
    # só o usuário atual lê o arquivo
    $acl = New-Object Security.AccessControl.FileSecurity
    $acl.SetAccessRuleProtection($true, $false)
    $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule([Security.Principal.WindowsIdentity]::GetCurrent().Name, 'FullControl', 'Allow')))
    Set-Acl -LiteralPath $cnf -AclObject $acl
    $cnfUsar = $cnf
}

function MySql([string[]]$argumentos, [string]$entrada = '') {
    $err = [IO.Path]::GetTempFileName(); $out = [IO.Path]::GetTempFileName()
    try {
        $p = @{ FilePath = $MySqlExe; ArgumentList = (@("--defaults-extra-file=`"$cnfUsar`"") + $argumentos); NoNewWindow = $true; Wait = $true; PassThru = $true
                RedirectStandardError = $err; RedirectStandardOutput = $out }
        if ($entrada) { $p.RedirectStandardInput = $entrada }
        $proc = Start-Process @p
        $msgErro = (Get-Content -LiteralPath $err -Raw -ErrorAction SilentlyContinue)
        if ($proc.ExitCode -ne 0) { throw "mysql saiu com código $($proc.ExitCode): $msgErro" }
    } finally { Remove-Item -LiteralPath $err, $out -Force -ErrorAction SilentlyContinue }
}

$inicioGeral = Get-Date
$falhas = 0
try {
    MySql @('-e', '"SELECT 1"')   # testa a conexão antes de começar
    foreach ($item in $plano) {
        $t0 = Get-Date
        try {
            # ---------- 3. descompactar ----------
            if ($item.Zip) {
                # O .zip só substitui o .sql quando: (a) traz o MESMO arquivo <base>.sql e (b) é mais novo que o .sql que já está na pasta.
                New-Item -ItemType Directory -Path $item.Pasta -Force | Out-Null
                $destino  = Join-Path $item.Pasta "$($item.Base).sql"
                $zipData  = (Get-Item -LiteralPath $item.Zip).LastWriteTime
                $zipArq   = [IO.Compression.ZipFile]::OpenRead($item.Zip)
                try {
                    $entrada = $zipArq.Entries | Where-Object { $_.Name -ieq "$($item.Base).sql" } | Select-Object -First 1
                    if (-not $entrada) {
                        $nomes = ($zipArq.Entries | Where-Object { $_.Name -like '*.sql' } | ForEach-Object { $_.FullName }) -join ', '
                        throw "o .zip não traz $($item.Base).sql (tem: $(if ($nomes) { $nomes } else { 'nenhum .sql' }))."
                    }
                    $existe  = Test-Path -LiteralPath $destino
                    $sqlData = if ($existe) { (Get-Item -LiteralPath $destino).LastWriteTime } else { $null }
                    if ($existe -and $sqlData -ge $zipData) {
                        Escrever ("{0}: o .sql existente ({1:dd/MM/yyyy HH:mm}) é igual ou mais novo que o .zip ({2:dd/MM/yyyy HH:mm}) — não descompactei; uso o .sql existente." -f $item.Base, $sqlData, $zipData) 'Yellow'
                    } else {
                        $sobre = if ($existe) { " sobre o .sql de {0:dd/MM/yyyy HH:mm}" -f $sqlData } else { '' }
                        Escrever ("{0}: descompactando {1} ({2:dd/MM/yyyy HH:mm}){3}…" -f $item.Base, (Split-Path $item.Zip -Leaf), $zipData, $sobre) 'Cyan'
                        [IO.Compression.ZipFileExtensions]::ExtractToFile($entrada, $destino, $true)
                        (Get-Item -LiteralPath $destino).LastWriteTime = $zipData   # o .sql fica com a data do .zip de onde saiu
                    }
                } finally { $zipArq.Dispose() }
                $item.Sql = $destino
            }
            $mb = [math]::Round((Get-Item -LiteralPath $item.Sql).Length / 1MB, 1)
            # ---------- 4. importar ----------
            Escrever "$($item.Base): importando $(Split-Path $item.Sql -Leaf) ($mb MB)…" 'Cyan'
            MySql @('-e', "`"CREATE DATABASE IF NOT EXISTS ``$($item.Base)`` CHARACTER SET utf8mb4`"")
            MySql @('--default-character-set=utf8mb4', $item.Base) $item.Sql
            Escrever ("{0}: OK em {1:n0} s" -f $item.Base, ((Get-Date) - $t0).TotalSeconds) 'Green'
        } catch {
            $falhas++
            Escrever "$($item.Base): FALHA — $($_.Exception.Message)" 'Red'
            if ($item.Base -like "$DatabaseName*") { throw "Parado: a base da empresa não foi restaurada." }
        }
    }
} finally {
    if ($cnf) { Remove-Item -LiteralPath $cnf -Force -ErrorAction SilentlyContinue }
}

$total = [math]::Round(((Get-Date) - $inicioGeral).TotalMinutes, 1)
if ($falhas) { Escrever "Terminado com $falhas falha(s) em $total min." 'Yellow'; exit 2 }
Escrever "Todas as bases restauradas em $total min." 'Green'
exit 0
