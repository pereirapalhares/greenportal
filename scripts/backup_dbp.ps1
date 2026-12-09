#Requires -Version 5.1
<#
.SYNOPSIS
    Backup (mysqldump) de todos os bancos MySQL 8 cujo nome termina em _dbp.

.DESCRIPTION
    Para cada banco *_dbp:
      1. Gera o dump com mysqldump (--single-transaction, rotinas, triggers e eventos).
      2. Confere se o dump terminou (codigo de saida 0 e linha final "-- Dump completed").
      3. Compacta o .sql em .zip.
      4. Valida o .zip: reabre o arquivo, descompacta a entrada e compara tamanho e SHA256
         com o .sql original.
      5. So depois da validacao apaga o .sql, ficando apenas o .zip.

    Se qualquer etapa falhar, o .sql nao e apagado e o script termina com codigo 1
    (util para o Agendador de Tarefas do Windows).

.PARAMETER BackupDir
    Pasta de destino dos backups.

.PARAMETER MysqlBinDir
    Pasta do mysql.exe e do mysqldump.exe. Se vazio, procura a versao mysql8* mais recente
    em E:\wamp\bin\mysql e depois no PATH.

.PARAMETER DefaultsFile
    Arquivo .cnf com as credenciais ([client] user/password/host/port).
    A senha nunca vai na linha de comando.

.PARAMETER RetentionDays
    Se maior que 0, apaga .zip de backups com mais de N dias (somente se a execucao
    atual nao teve erro). Padrao 0 = mantem todos.

.EXAMPLE
    powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\backup_dbp.ps1

.EXAMPLE
    powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\backup_dbp.ps1 -RetentionDays 30
#>
[CmdletBinding()]
param(
    [string]$BackupDir    = 'E:\wamp\apps\greenportal\backup_dbp',
    [string]$MysqlBinDir  = '',
    [string]$DefaultsFile = '',
    [string]$DbSuffix     = '_dbp',
    [int]$RetentionDays   = 0
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

# No Windows PowerShell 5.1, $PSScriptRoot pode vir vazio dentro do bloco param().
# Por isso a pasta do script e resolvida aqui.
$scriptDir = $PSScriptRoot
if (-not $scriptDir) { $scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Definition }
if (-not $DefaultsFile) { $DefaultsFile = Join-Path $scriptDir 'mysql_backup.cnf' }

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$stamp   = Get-Date -Format 'yyyyMMdd_HHmmss'
$logDir  = Join-Path $BackupDir 'logs'
New-Item -ItemType Directory -Path $logDir -Force | Out-Null
$logFile = Join-Path $logDir ('backup_dbp_{0}.log' -f $stamp)

function Write-Log {
    param(
        [string]$Message,
        [ValidateSet('INFO', 'WARN', 'ERRO')][string]$Level = 'INFO'
    )
    $line = '{0} [{1}] {2}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Level, $Message
    Write-Host $line
    Add-Content -Path $logFile -Value $line -Encoding UTF8
}

function ConvertTo-NativeArg {
    param([string]$Value)
    if ($Value -match '[\s"]') { return '"' + ($Value -replace '"', '\"') + '"' }
    return $Value
}

# Executa um .exe capturando stdout/stderr sem que avisos no stderr virem excecao do PowerShell.
function Invoke-Native {
    param([string]$FilePath, [string[]]$Arguments)

    $psi = New-Object System.Diagnostics.ProcessStartInfo
    $psi.FileName               = $FilePath
    $psi.Arguments              = ($Arguments | ForEach-Object { ConvertTo-NativeArg $_ }) -join ' '
    $psi.UseShellExecute        = $false
    $psi.RedirectStandardOutput = $true
    $psi.RedirectStandardError  = $true
    $psi.CreateNoWindow         = $true
    $psi.StandardOutputEncoding = [System.Text.Encoding]::UTF8
    $psi.StandardErrorEncoding  = [System.Text.Encoding]::UTF8

    $proc = [System.Diagnostics.Process]::Start($psi)
    $stdoutTask = $proc.StandardOutput.ReadToEndAsync()
    $stderr     = $proc.StandardError.ReadToEnd()
    $proc.WaitForExit()

    return [pscustomobject]@{
        ExitCode = $proc.ExitCode
        StdOut   = $stdoutTask.Result
        StdErr   = $stderr
    }
}

function Resolve-MysqlBin {
    param([string]$Hint)

    if ($Hint) {
        if (Test-Path (Join-Path $Hint 'mysqldump.exe')) { return $Hint }
        throw "mysqldump.exe nao encontrado em $Hint"
    }

    $wampMysql = 'E:\wamp\bin\mysql'
    if (Test-Path $wampMysql) {
        $found = Get-ChildItem -Path $wampMysql -Directory -Filter 'mysql8*' |
            Where-Object { Test-Path (Join-Path $_.FullName 'bin\mysqldump.exe') } |
            Sort-Object -Descending -Property @{ Expression = {
                try { [version]($_.Name -replace '^mysql', '') } catch { [version]'0.0' }
            } } |
            Select-Object -First 1
        if ($found) { return (Join-Path $found.FullName 'bin') }
    }

    $cmd = Get-Command 'mysqldump.exe' -ErrorAction SilentlyContinue
    if ($cmd) { return (Split-Path $cmd.Source -Parent) }

    throw 'mysqldump.exe nao encontrado. Informe -MysqlBinDir.'
}

function Test-ZipBackup {
    param(
        [string]$ZipPath,
        [string]$EntryName,
        [long]$ExpectedLength,
        [string]$ExpectedHash
    )

    $archive = [System.IO.Compression.ZipFile]::OpenRead($ZipPath)
    try {
        if ($archive.Entries.Count -ne 1) {
            throw "Zip com $($archive.Entries.Count) entradas (esperado 1)"
        }
        $entry = $archive.GetEntry($EntryName)
        if ($null -eq $entry) { throw "Entrada '$EntryName' nao encontrada no zip" }
        if ($entry.Length -ne $ExpectedLength) {
            throw "Tamanho divergente: zip=$($entry.Length) original=$ExpectedLength"
        }

        # Descompacta a entrada inteira e calcula o SHA256 do conteudo.
        $sha    = [System.Security.Cryptography.SHA256]::Create()
        $stream = $entry.Open()
        try {
            $hash = -join ($sha.ComputeHash($stream) | ForEach-Object { $_.ToString('X2') })
        }
        finally {
            $stream.Dispose()
            $sha.Dispose()
        }

        if ($hash -ne $ExpectedHash) {
            throw "SHA256 divergente: zip=$hash original=$ExpectedHash"
        }
    }
    finally {
        $archive.Dispose()
    }
}

$exitCode = 0

try {
    Write-Log "Inicio do backup. Destino: $BackupDir"

    if (-not (Test-Path $DefaultsFile)) {
        throw "Arquivo de credenciais nao encontrado: $DefaultsFile"
    }

    $bin       = Resolve-MysqlBin -Hint $MysqlBinDir
    $mysql     = Join-Path $bin 'mysql.exe'
    $mysqldump = Join-Path $bin 'mysqldump.exe'
    Write-Log "Binarios MySQL: $bin"

    # Lista os bancos e filtra pelo sufixo no PowerShell (no LIKE do MySQL o "_" e coringa).
    $list = Invoke-Native -FilePath $mysql -Arguments @(
        "--defaults-extra-file=$DefaultsFile",
        '--batch', '--skip-column-names',
        '--execute=SHOW DATABASES'
    )
    if ($list.ExitCode -ne 0) { throw "Falha ao listar bancos: $($list.StdErr.Trim())" }

    $databases = @(
        $list.StdOut -split "`r?`n" |
            ForEach-Object { $_.Trim() } |
            Where-Object { $_ -and $_.EndsWith($DbSuffix, [System.StringComparison]::OrdinalIgnoreCase) } |
            Sort-Object
    )

    if ($databases.Count -eq 0) {
        Write-Log "Nenhum banco terminando em '$DbSuffix' foi encontrado." 'WARN'
        $exitCode = 2
    }
    else {
        Write-Log ("Bancos encontrados ({0}): {1}" -f $databases.Count, ($databases -join ', '))
    }

    foreach ($db in $databases) {
        $sqlName = '{0}_{1}.sql' -f $db, $stamp
        $sqlPath = Join-Path $BackupDir $sqlName
        $zipPath = Join-Path $BackupDir ('{0}_{1}.zip' -f $db, $stamp)
        $dumpOk  = $false

        try {
            # 1. Dump
            Write-Log "[$db] Gerando dump..."
            $sw = [System.Diagnostics.Stopwatch]::StartNew()
            $dump = Invoke-Native -FilePath $mysqldump -Arguments @(
                "--defaults-extra-file=$DefaultsFile",
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--events',
                '--hex-blob',
                '--no-tablespaces',
                '--set-gtid-purged=OFF',
                '--default-character-set=utf8mb4',
                "--result-file=$sqlPath",
                '--databases', $db
            )
            if ($dump.ExitCode -ne 0) {
                throw "mysqldump retornou $($dump.ExitCode): $($dump.StdErr.Trim())"
            }
            if ($dump.StdErr.Trim()) { Write-Log "[$db] Aviso do mysqldump: $($dump.StdErr.Trim())" 'WARN' }

            # 2. Confere se o dump terminou
            if (-not (Test-Path $sqlPath)) { throw 'Arquivo de dump nao foi criado' }
            $sqlFile = Get-Item $sqlPath
            if ($sqlFile.Length -eq 0) { throw 'Arquivo de dump vazio' }
            $lastLine = Get-Content -Path $sqlPath -Tail 1
            if ($lastLine -notmatch '^-- Dump completed') {
                throw "Dump incompleto (ultima linha: '$lastLine')"
            }
            $dumpOk = $true
            Write-Log ("[$db] Dump concluido: {0:N1} MB em {1:N0}s" -f ($sqlFile.Length / 1MB), $sw.Elapsed.TotalSeconds)

            # 3. Compacta
            $sqlHash = (Get-FileHash -Path $sqlPath -Algorithm SHA256).Hash
            if (Test-Path $zipPath) { Remove-Item $zipPath -Force }
            $archive = [System.IO.Compression.ZipFile]::Open($zipPath, [System.IO.Compression.ZipArchiveMode]::Create)
            try {
                [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
                    $archive, $sqlPath, $sqlName, [System.IO.Compression.CompressionLevel]::Optimal)
            }
            finally {
                $archive.Dispose()
            }

            # 4. Valida o zip contra o original
            Test-ZipBackup -ZipPath $zipPath -EntryName $sqlName -ExpectedLength $sqlFile.Length -ExpectedHash $sqlHash
            $zipSize = (Get-Item $zipPath).Length
            Write-Log ("[$db] Zip validado: {0} ({1:N1} MB) SHA256 do .sql={2}" -f (Split-Path $zipPath -Leaf), ($zipSize / 1MB), $sqlHash)

            # 5. Remove o .sql original
            Remove-Item -Path $sqlPath -Force
            Write-Log "[$db] Dump original removido. OK."
        }
        catch {
            $exitCode = 1
            Write-Log "[$db] FALHA: $($_.Exception.Message)" 'ERRO'

            if (Test-Path $zipPath) { Remove-Item $zipPath -Force -ErrorAction SilentlyContinue }
            if (-not $dumpOk -and (Test-Path $sqlPath)) {
                Remove-Item $sqlPath -Force -ErrorAction SilentlyContinue
            }
            elseif (Test-Path $sqlPath) {
                Write-Log "[$db] O .sql foi mantido para nao perder o backup: $sqlPath" 'WARN'
            }
        }
    }

    # Retencao opcional (so roda se tudo deu certo)
    if ($RetentionDays -gt 0 -and $exitCode -eq 0) {
        $limit = (Get-Date).AddDays(-$RetentionDays)
        Get-ChildItem -Path $BackupDir -Filter ('*{0}_*.zip' -f $DbSuffix) -File |
            Where-Object { $_.LastWriteTime -lt $limit } |
            ForEach-Object {
                Remove-Item $_.FullName -Force
                Write-Log "Retencao: removido $($_.Name)"
            }
    }
}
catch {
    $exitCode = 1
    Write-Log "FALHA GERAL: $($_.Exception.Message)" 'ERRO'
}

Write-Log "Fim do backup. Codigo de saida: $exitCode"
exit $exitCode
