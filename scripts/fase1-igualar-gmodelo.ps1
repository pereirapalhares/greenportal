<#
.SYNOPSIS
  Fase 1 da migração Luxottica / Luxottica Sumaré: deixa o gmodelo_dbp igual à Crown nos objetos que diferiam.

.DESCRIPTION
  Lê a definição atual de cada objeto em gcrown_dbp (SHOW CREATE ... em XML), troca o nome do banco e recria no gmodelo_dbp:
    VIEW      vw_painel_calendario
    VIEW      vw_painel_prazos
    PROCEDURE getNCPendentes
    TRIGGER   trg_fo_tipotreinamentos_antes_excluir   (mesmo efeito hoje; recriado para zerar a diferença)

  Ficam de fora de propósito: vw_unidades_admin (é diferente em cada empresa) e os objetos do saneamento de órfãos (só da Crown).

  Grava em E:\backup\fase1_gmodelo_AAAAMMDD_HHMM:
    antes_gmodelo.sql   definições atuais do gmodelo (serve para desfazer: rode este arquivo com o mysql)
    crown.sql           definições da Crown, como estão
    aplicar.sql         o que será executado no gmodelo
    resultado.txt       comparação antes/depois

  -Simular só gera os arquivos e mostra o que muda; nada é gravado no banco.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\fase1-igualar-gmodelo.ps1 -Simular
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\fase1-igualar-gmodelo.ps1
#>
param(
    [switch]$Simular,
    [string]$Referencia = 'gcrown_dbp',
    [string]$Alvo       = 'gmodelo_dbp',
    [string]$Destino    = 'E:\backup',
    [string]$MysqlBin   = 'E:\wamp\bin\mysql\mysql8.4.7\bin',
    [string]$Usuario    = 'root',
    [string]$Servidor   = 'localhost',
    [int]$Porta         = 3306
)

$objetos = @(
    @{ Tipo = 'VIEW';      Nome = 'vw_painel_calendario' },
    @{ Tipo = 'VIEW';      Nome = 'vw_painel_prazos' },
    @{ Tipo = 'PROCEDURE'; Nome = 'getNCPendentes' },
    @{ Tipo = 'TRIGGER';   Nome = 'trg_fo_tipotreinamentos_antes_excluir' }
)

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = New-Object Text.UTF8Encoding($false)
$mysql = Join-Path $MysqlBin 'mysql.exe'
if (-not (Test-Path $mysql)) { throw "Não encontrei $mysql. Ajuste -MysqlBin." }
$pasta = Join-Path $Destino ('fase1_gmodelo_' + (Get-Date -Format 'yyyyMMdd_HHmm'))
New-Item -ItemType Directory -Force -Path $pasta | Out-Null
$utf8 = New-Object Text.UTF8Encoding($false)
function Log([string]$m, [string]$cor = 'Gray') { Write-Host ((Get-Date -Format 'HH:mm:ss') + '  ' + $m) -ForegroundColor $cor }

$seg   = Read-Host "Senha do MySQL para $Usuario@$Servidor" -AsSecureString
$bstr  = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($seg)
$senha = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
$pastaCnf = Join-Path $env:LOCALAPPDATA 'GreenPortal\dump'
New-Item -ItemType Directory -Force -Path $pastaCnf | Out-Null
$cnf = Join-Path $pastaCnf ('gp_f1_' + [guid]::NewGuid().ToString('N') + '.cnf')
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

# SHOW CREATE em XML (o XML preserva quebras de linha e TABs do texto, sem o escape do --batch)
function Ler-Definicao([string]$banco, [string]$tipo, [string]$nome) {
    Garantir-Cnf
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $out = & $mysql "--defaults-extra-file=$cnf" --xml -e "SHOW CREATE $tipo ``$banco``.``$nome``" 2>&1
    $codigo = $LASTEXITCODE; $ErrorActionPreference = $eap
    if ($codigo -ne 0) {
        $txt = ($out | Out-String).Trim()
        if ($txt -match 'does not exist|1305|1146|1360') { return $null }
        throw "Erro lendo $tipo $banco.$nome : $txt"
    }
    [xml]$x = ($out | ForEach-Object { "$_" }) -join "`n"
    $campos = @{}
    foreach ($f in $x.resultset.row.field) { $campos[$f.name] = $f.InnerText }
    $texto = switch ($tipo) { 'VIEW' { $campos['Create View'] } 'PROCEDURE' { $campos['Create Procedure'] } 'FUNCTION' { $campos['Create Function'] } 'TRIGGER' { $campos['SQL Original Statement'] } }
    return [pscustomobject]@{
        Texto    = $texto
        SqlMode  = $campos['sql_mode']
        Charset  = $campos['character_set_client']
        Collation = $campos['collation_connection']
    }
}

# Monta o SQL que recria o objeto no banco indicado
function Montar-Sql($def, [string]$tipo, [string]$nome, [string]$banco) {
    $sb = New-Object Text.StringBuilder
    [void]$sb.AppendLine("-- $tipo $nome")
    [void]$sb.AppendLine("USE ``$banco``;")
    if ($def.Charset -and $def.Collation) { [void]$sb.AppendLine("SET NAMES $($def.Charset) COLLATE $($def.Collation);") }
    if ($null -ne $def.SqlMode) { [void]$sb.AppendLine("SET SESSION sql_mode = '$($def.SqlMode)';") }
    $corpo = $def.Texto
    if ($tipo -eq 'VIEW') {
        $corpo = [regex]::Replace($corpo, '^\s*CREATE\s', 'CREATE OR REPLACE ')
        [void]$sb.AppendLine($corpo + ';')
    } else {
        [void]$sb.AppendLine("DROP $tipo IF EXISTS ``$banco``.``$nome``;")
        [void]$sb.AppendLine('DELIMITER $$GP$$')
        [void]$sb.AppendLine($corpo)
        [void]$sb.AppendLine('$$GP$$')
        [void]$sb.AppendLine('DELIMITER ;')
    }
    [void]$sb.AppendLine()
    return $sb.ToString()
}

function Trocar-Banco([string]$t, [string]$de, [string]$para) {
    if ($null -eq $t) { return $null }
    return $t.Replace("``$de``.", "``$para``.").Replace("$de.", "$para.")
}

function Executar-Arquivo([string]$arq) {
    Garantir-Cnf
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $out = Get-Content -Raw -Encoding UTF8 $arq | & $mysql "--defaults-extra-file=$cnf" --batch 2>&1
    $codigo = $LASTEXITCODE; $ErrorActionPreference = $eap
    return @{ Codigo = $codigo; Saida = ($out | Out-String).Trim() }
}

$relatorio = New-Object Text.StringBuilder
function Rel([string]$m, [string]$cor = 'Gray') { Log $m $cor; [void]$script:relatorio.AppendLine($m) }

try {
    Garantir-Cnf
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $teste = & $mysql "--defaults-extra-file=$cnf" --batch --skip-column-names -e "SELECT CURRENT_USER()" 2>&1
    $codigo = $LASTEXITCODE; $ErrorActionPreference = $eap
    if ($codigo -ne 0) { throw ("Não consegui entrar no MySQL: " + ($teste | Out-String).Trim()) }
    Log ("Conexão: " + ($teste | Out-String).Trim()) 'Cyan'
    Rel ("Modo: " + $(if ($Simular) { 'SIMULAÇÃO (nada é gravado)' } else { 'APLICAR' })) 'Cyan'
    Rel "Referência: $Referencia   Alvo: $Alvo   Pasta: $pasta" 'Cyan'

    $sqlAntes = New-Object Text.StringBuilder; $sqlCrown = New-Object Text.StringBuilder; $sqlAplicar = New-Object Text.StringBuilder
    [void]$sqlAntes.AppendLine("-- Definições do $Alvo antes da Fase 1 (para desfazer). Gerado em $(Get-Date -Format 'dd/MM/yyyy HH:mm')")
    $mudar = 0
    foreach ($o in $objetos) {
        $ref = Ler-Definicao $Referencia $o.Tipo $o.Nome
        if ($null -eq $ref) { Rel ("  {0,-10} {1,-42} não existe na referência — ignorado" -f $o.Tipo, $o.Nome) 'Yellow'; continue }
        $atual = Ler-Definicao $Alvo $o.Tipo $o.Nome
        [void]$sqlCrown.Append((Montar-Sql $ref $o.Tipo $o.Nome $Referencia))
        if ($null -ne $atual) { [void]$sqlAntes.Append((Montar-Sql $atual $o.Tipo $o.Nome $Alvo)) }
        $novo = [pscustomobject]@{ Texto = (Trocar-Banco $ref.Texto $Referencia $Alvo); SqlMode = $ref.SqlMode; Charset = $ref.Charset; Collation = $ref.Collation }
        if ($novo.Texto -match [regex]::Escape($Referencia)) { Rel ("  ATENÇÃO: {0} ainda cita {1} depois da troca — conferir aplicar.sql" -f $o.Nome, $Referencia) 'Yellow' }
        $situacao = if ($null -eq $atual) { 'não existe — será criado' }
                    elseif ($atual.Texto -ceq $novo.Texto) { 'igual — nada a fazer' }
                    else { 'diferente — será recriado' }
        Rel ("  {0,-10} {1,-42} {2}" -f $o.Tipo, $o.Nome, $situacao) $(if ($situacao -like 'igual*') { 'Green' } else { 'White' })
        if ($situacao -notlike 'igual*') { [void]$sqlAplicar.Append((Montar-Sql $novo $o.Tipo $o.Nome $Alvo)); $mudar++ }
    }
    $arqAntes = Join-Path $pasta 'antes_gmodelo.sql'; $arqAplicar = Join-Path $pasta 'aplicar.sql'
    [IO.File]::WriteAllText($arqAntes, $sqlAntes.ToString(), $utf8)
    [IO.File]::WriteAllText((Join-Path $pasta 'crown.sql'), $sqlCrown.ToString(), $utf8)
    [IO.File]::WriteAllText($arqAplicar, $sqlAplicar.ToString(), $utf8)

    if ($mudar -eq 0) { Rel 'Nada a fazer: o alvo já está igual à referência nesses objetos.' 'Green' }
    elseif ($Simular) { Rel "$mudar objeto(s) seriam recriados. Para aplicar, rode de novo sem -Simular." 'Cyan' }
    else {
        Rel "Aplicando $mudar objeto(s)..." 'Cyan'
        $r = Executar-Arquivo $arqAplicar
        if ($r.Codigo -ne 0) {
            Rel ("ERRO ao aplicar: " + $r.Saida) 'Red'
            Rel "Para desfazer o que tiver sido aplicado, rode: mysql -e `"source $($arqAntes.Replace('\','/'))`"" 'Yellow'
        } else {
            Rel 'Conferindo depois de aplicar...' 'Cyan'
            foreach ($o in $objetos) {
                $ref = Ler-Definicao $Referencia $o.Tipo $o.Nome; if ($null -eq $ref) { continue }
                $depois = Ler-Definicao $Alvo $o.Tipo $o.Nome
                $ok = ($null -ne $depois) -and ($depois.Texto -ceq (Trocar-Banco $ref.Texto $Referencia $Alvo))
                Rel ("  {0,-10} {1,-42} {2}" -f $o.Tipo, $o.Nome, $(if ($ok) { 'igual à referência' } else { 'AINDA DIFERENTE' })) $(if ($ok) { 'Green' } else { 'Red' })
            }
        }
    }
}
finally {
    if (Test-Path $cnf) { Remove-Item $cnf -Force }
    $conteudoCnf = $null
    [IO.File]::WriteAllText((Join-Path $pasta 'resultado.txt'), $relatorio.ToString(), $utf8)
}
Log "Arquivos em $pasta" 'Green'
