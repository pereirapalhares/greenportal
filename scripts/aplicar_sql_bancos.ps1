# Roda um arquivo .sql DENTRO de cada banco de empresa, um de cada vez; para no primeiro erro.
# 08/12/2026: a lista de bancos vem do guniversal_dbp (classes\EmpresasBancos.php), não mais de uma lista fixa.
# Uso:  .\scripts\aplicar_sql_bancos.ps1 -Arquivo database\181_corrigir_fonte_medicao_monitoramento_requisitos.sql
#       .\scripts\aplicar_sql_bancos.ps1 -Arquivo x.sql -Bancos gcrown_dbp,gatlas_dbp      (só esses; precisam estar na lista)
#       .\scripts\aplicar_sql_bancos.ps1 -Arquivo x.sql -Listar                            (só mostra os bancos, não roda)
# O arquivo não pode ter USE <banco> nem nome de banco fixo: ele roda no banco aberto.
param(
    [string]$Arquivo,
    [string[]]$Bancos,
    [switch]$Listar,
    [string]$Php = 'E:\wamp\bin\php\php8.4.15\php.exe',
    [string]$Mysql = 'E:\wamp\bin\mysql\mysql8.4.7\bin\mysql.exe'
)
$raiz = Split-Path -Parent $PSScriptRoot
$lista = @(& $Php (Join-Path $raiz 'scripts\listar-bancos-empresas.php') | Where-Object { $_ -match '^[a-z0-9_]+$' })
if ($LASTEXITCODE -ne 0 -or $lista.Count -eq 0) { Write-Host 'Não consegui ler a lista de bancos.' -ForegroundColor Red; exit 1 }
if ($Bancos) {
    $pedidos = @($Bancos | ForEach-Object { $_ -split ',' } | ForEach-Object { $_.Trim().ToLower() } | Where-Object { $_ })
    $fora = @($pedidos | Where-Object { $lista -notcontains $_ })
    if ($fora.Count) { Write-Host "Fora da lista de empresas: $($fora -join ', ')" -ForegroundColor Red; exit 1 }
    $lista = $pedidos
}
Write-Host "Bancos: $($lista -join ', ')"
if ($Listar) { exit 0 }
if (-not $Arquivo) { Write-Host 'Informe -Arquivo.' -ForegroundColor Red; exit 1 }
$caminho = (Resolve-Path $Arquivo).Path
if (Select-String -Path $caminho -Pattern '^\s*USE\s+`?g[a-z0-9_]+_dbp' -Quiet) { Write-Host 'O arquivo tem USE <banco>: tire antes de rodar em todos.' -ForegroundColor Red; exit 1 }
$script = $caminho -replace '\\','/'
$senha = Read-Host 'Senha do root do MySQL' -AsSecureString
$env:MYSQL_PWD = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($senha))
try {
    foreach ($b in $lista) {
        Write-Host "== $b"
        & $Mysql -u root --default-character-set=utf8mb4 $b -e "source $script"
        if ($LASTEXITCODE -ne 0) { Write-Host "ERRO em $b - parei aqui." -ForegroundColor Red; break }
    }
} finally {
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
}
