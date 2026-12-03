<#
.SYNOPSIS
  Fase 0 da migração Luxottica / Luxottica Sumaré: levantamento só com leituras.

.DESCRIPTION
  Compara o legado das duas empresas com o da Crown e a estrutura/configuração dos bancos do portal
  (gcrown_dbp = referência, gluxottica_dbp, gmodelo_dbp). Nada é alterado. Grava em E:\backup\fase0_luxottica_AAAAMMDD_HHMM:

    legado_tabelas.tsv     tabelas dos bancos do legado (motor, linhas aproximadas, tamanho, collation)
    legado_colunas.tsv     colunas dos bancos do legado
    legado_contagens.tsv   contagem exata de linhas das tabelas do legado da Luxottica e da Sumaré
    legado_unidades.tsv    unidades do legado e do portal
    portal_tabelas.tsv / portal_colunas.tsv / portal_indices.tsv
    portal_views.tsv       views com o MD5 da definição (sem o nome do banco), collation e segurança
    portal_rotinas.tsv     procedures e funções com o MD5 da definição e dos parâmetros
    portal_gatilhos.tsv / portal_eventos.tsv
    portal_contagens.tsv   contagem exata de linhas de todas as tabelas dos bancos do portal
    portal_checksums.tsv   CHECKSUM TABLE das tabelas de até 20 mil linhas (para comparar catálogos e configurações)
    universal_<tabela>.tsv tabelas do guniversal_dbp ligadas a empresa, migração, sincronismo e módulos
                           (colunas de senha/token/segredo ficam de fora)
    schemata.tsv           bancos existentes com charset/collation

  A senha é pedida na hora; o arquivo de credenciais fica em %LOCALAPPDATA%\GreenPortal\dump e é apagado ao final.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\diagnostico-fase0-luxottica.ps1
#>
param(
    [string[]]$Legado     = @('green_luxottica','green_luxottica_seguranca','green_luxottica_sumare','green_luxottica_sumare_seguranca','green_crown','green_crown_seguranca'),
    [string[]]$LegadoContar = @('green_luxottica','green_luxottica_seguranca','green_luxottica_sumare','green_luxottica_sumare_seguranca'),
    [string[]]$Portal     = @('gcrown_dbp','gluxottica_dbp','gmodelo_dbp'),
    [string]$Destino      = 'E:\backup',
    [string]$MysqlBin     = 'E:\wamp\bin\mysql\mysql8.4.7\bin',
    [string]$Usuario      = 'root',
    [string]$Servidor     = 'localhost',
    [int]$Porta           = 3306
)

$ErrorActionPreference = 'Stop'
$mysql = Join-Path $MysqlBin 'mysql.exe'
if (-not (Test-Path $mysql)) { throw "Não encontrei $mysql. Ajuste -MysqlBin." }
$pasta = Join-Path $Destino ('fase0_luxottica_' + (Get-Date -Format 'yyyyMMdd_HHmm'))
New-Item -ItemType Directory -Force -Path $pasta | Out-Null
$utf8 = New-Object Text.UTF8Encoding($false)
function Log([string]$m, [string]$cor = 'Gray') { Write-Host ((Get-Date -Format 'HH:mm:ss') + '  ' + $m) -ForegroundColor $cor }

$seg   = Read-Host "Senha do MySQL para $Usuario@$Servidor" -AsSecureString
$bstr  = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($seg)
$senha = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
$pastaCnf = Join-Path $env:LOCALAPPDATA 'GreenPortal\dump'
New-Item -ItemType Directory -Force -Path $pastaCnf | Out-Null
$cnf = Join-Path $pastaCnf ('gp_f0_' + [guid]::NewGuid().ToString('N') + '.cnf')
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
# Executa um SQL (várias instruções) e grava a saída em TSV; --force segue depois de erro (o erro fica no arquivo).
function Rodar([string]$sqlTexto, [string]$saida, [switch]$SemCabecalho) {
    Garantir-Cnf
    $arqSql = Join-Path $pastaCnf ('q_' + [guid]::NewGuid().ToString('N') + '.sql')
    [IO.File]::WriteAllText($arqSql, $sqlTexto, $script:utf8)
    $argsMy = @("--defaults-extra-file=$cnf", '--batch', '--force')
    if ($SemCabecalho) { $argsMy += '--skip-column-names' }
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $out = Get-Content -Raw -Encoding UTF8 $arqSql | & $mysql @argsMy 2>&1
    $ErrorActionPreference = $eap
    Remove-Item $arqSql -Force -ErrorAction SilentlyContinue
    # (colunas separadas por TAB de verdade: o --batch escapa um TAB dentro do valor como \t)
    if ($null -eq $out) { $out = @() }
    [IO.File]::WriteAllLines($saida, [string[]]@($out | ForEach-Object { "$_" }), $script:utf8)
    return $out
}
function Lista([string[]]$nomes) { ($nomes | ForEach-Object { "'$_'" }) -join ',' }
# (nomes longos: o PowerShell não diferencia maiúsculas, e $p é usado nos laços abaixo)
$listaLegado = Lista $Legado; $listaPortal = Lista $Portal; $listaLegadoContar = Lista $LegadoContar

try {
    Log "Destino: $pasta" 'Cyan'
    # confere a senha antes de começar (sem ela, todos os arquivos sairiam só com "Access denied")
    Garantir-Cnf
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $teste = & $mysql "--defaults-extra-file=$cnf" --batch --skip-column-names -e "SELECT CURRENT_USER()" 2>&1
    $codigo = $LASTEXITCODE; $ErrorActionPreference = $eap
    if ($codigo -ne 0) { throw ("Não consegui entrar no MySQL: " + ($teste | Out-String).Trim()) }
    Log ("Conexão: " + ($teste | Out-String).Trim()) 'Cyan'

    Log 'Bancos existentes...'
    Rodar "SELECT SCHEMA_NAME banco, DEFAULT_CHARACTER_SET_NAME charset, DEFAULT_COLLATION_NAME collation FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'green%' OR SCHEMA_NAME LIKE 'g%_dbp' ORDER BY 1;" (Join-Path $pasta 'schemata.tsv') | Out-Null

    Log 'Legado: tabelas e colunas...'
    Rodar "SELECT TABLE_SCHEMA banco, TABLE_NAME tabela, TABLE_TYPE tipo, ENGINE motor, TABLE_ROWS linhas_aprox, ROUND((DATA_LENGTH+INDEX_LENGTH)/1048576,1) mb, TABLE_COLLATION collation, CREATE_TIME criada, UPDATE_TIME atualizada FROM information_schema.TABLES WHERE TABLE_SCHEMA IN ($listaLegado) ORDER BY 1,2;" (Join-Path $pasta 'legado_tabelas.tsv') | Out-Null
    Rodar "SELECT TABLE_SCHEMA banco, TABLE_NAME tabela, ORDINAL_POSITION pos, COLUMN_NAME coluna, COLUMN_TYPE tipo, IS_NULLABLE nulo, COLUMN_KEY chave, EXTRA extra, COLLATION_NAME collation FROM information_schema.COLUMNS WHERE TABLE_SCHEMA IN ($listaLegado) ORDER BY 1,2,3;" (Join-Path $pasta 'legado_colunas.tsv') | Out-Null

    Log 'Legado: contagem exata das tabelas da Luxottica e da Sumaré...'
    $tabs = Rodar "SELECT TABLE_SCHEMA, TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA IN ($listaLegadoContar) AND TABLE_TYPE='BASE TABLE' ORDER BY 1;" (Join-Path $pasta '_lista_legado.tmp') -SemCabecalho
    $sb = New-Object Text.StringBuilder
    foreach ($t in $tabs) { $p = "$t".Split("`t"); if ($p.Count -eq 2) { [void]$sb.AppendLine("SELECT '$($p[0])', '$($p[1])', COUNT(*) FROM ``$($p[0])``.``$($p[1])``;") } }
    Rodar $sb.ToString() (Join-Path $pasta 'legado_contagens.tsv') -SemCabecalho | Out-Null
    Remove-Item (Join-Path $pasta '_lista_legado.tmp') -ErrorAction SilentlyContinue

    Log 'Unidades (legado e portal)...'
    $sbU = New-Object Text.StringBuilder
    foreach ($b in @('green_luxottica','green_luxottica_sumare','green_crown') + $Portal) {
        [void]$sbU.AppendLine("SELECT '$b' AS banco, u.* FROM ``$b``.``unidades`` u;")
    }
    Rodar $sbU.ToString() (Join-Path $pasta 'legado_unidades.tsv') | Out-Null

    Log 'Portal: estrutura (tabelas, colunas, índices)...'
    Rodar "SELECT TABLE_SCHEMA banco, TABLE_NAME tabela, ENGINE motor, TABLE_ROWS linhas_aprox, ROUND((DATA_LENGTH+INDEX_LENGTH)/1048576,1) mb, TABLE_COLLATION collation, CREATE_TIME criada FROM information_schema.TABLES WHERE TABLE_SCHEMA IN ($listaPortal) AND TABLE_TYPE='BASE TABLE' ORDER BY 1,2;" (Join-Path $pasta 'portal_tabelas.tsv') | Out-Null
    Rodar "SELECT TABLE_SCHEMA banco, TABLE_NAME tabela, ORDINAL_POSITION pos, COLUMN_NAME coluna, COLUMN_TYPE tipo, IS_NULLABLE nulo, COLUMN_DEFAULT padrao, COLUMN_KEY chave, EXTRA extra, COLLATION_NAME collation FROM information_schema.COLUMNS c WHERE TABLE_SCHEMA IN ($listaPortal) AND EXISTS (SELECT 1 FROM information_schema.TABLES t WHERE t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME AND t.TABLE_TYPE='BASE TABLE') ORDER BY 1,2,3;" (Join-Path $pasta 'portal_colunas.tsv') | Out-Null
    Rodar "SELECT TABLE_SCHEMA banco, TABLE_NAME tabela, INDEX_NAME indice, NON_UNIQUE nao_unico, INDEX_TYPE tipo, GROUP_CONCAT(CONCAT(COLUMN_NAME, IFNULL(CONCAT('(',SUB_PART,')'),'')) ORDER BY SEQ_IN_INDEX) colunas FROM information_schema.STATISTICS WHERE TABLE_SCHEMA IN ($listaPortal) GROUP BY 1,2,3,4,5 ORDER BY 1,2,3;" (Join-Path $pasta 'portal_indices.tsv') | Out-Null

    Log 'Portal: views, rotinas, gatilhos e eventos (MD5 sem o nome do banco)...'
    Rodar "SELECT TABLE_SCHEMA banco, TABLE_NAME view_name, MD5(REPLACE(VIEW_DEFINITION, CONCAT('``', TABLE_SCHEMA, '``.'), '')) md5_def, LENGTH(VIEW_DEFINITION) tamanho, SECURITY_TYPE seguranca, CHARACTER_SET_CLIENT cliente, COLLATION_CONNECTION collation_conexao FROM information_schema.VIEWS WHERE TABLE_SCHEMA IN ($listaPortal) ORDER BY 1,2;" (Join-Path $pasta 'portal_views.tsv') | Out-Null
    Rodar "SELECT r.ROUTINE_SCHEMA banco, r.ROUTINE_NAME rotina, r.ROUTINE_TYPE tipo, MD5(REPLACE(IFNULL(r.ROUTINE_DEFINITION,''), CONCAT('``', r.ROUTINE_SCHEMA, '``.'), '')) md5_def, LENGTH(r.ROUTINE_DEFINITION) tamanho, MD5(IFNULL((SELECT GROUP_CONCAT(CONCAT(IFNULL(p.PARAMETER_MODE,'RET'),' ',IFNULL(p.PARAMETER_NAME,''),' ',p.DTD_IDENTIFIER) ORDER BY p.ORDINAL_POSITION SEPARATOR ',') FROM information_schema.PARAMETERS p WHERE p.SPECIFIC_SCHEMA=r.ROUTINE_SCHEMA AND p.SPECIFIC_NAME=r.SPECIFIC_NAME),'')) md5_parametros, r.SECURITY_TYPE seguranca, r.LAST_ALTERED alterada FROM information_schema.ROUTINES r WHERE r.ROUTINE_SCHEMA IN ($listaPortal) ORDER BY 1,2;" (Join-Path $pasta 'portal_rotinas.tsv') | Out-Null
    Rodar "SELECT TRIGGER_SCHEMA banco, TRIGGER_NAME gatilho, EVENT_OBJECT_TABLE tabela, ACTION_TIMING momento, EVENT_MANIPULATION evento, MD5(REPLACE(ACTION_STATEMENT, CONCAT('``', TRIGGER_SCHEMA, '``.'), '')) md5_def FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA IN ($listaPortal) ORDER BY 1,2;" (Join-Path $pasta 'portal_gatilhos.tsv') | Out-Null
    Rodar "SELECT EVENT_SCHEMA banco, EVENT_NAME evento, STATUS situacao, INTERVAL_VALUE, INTERVAL_FIELD, MD5(EVENT_DEFINITION) md5_def FROM information_schema.EVENTS WHERE EVENT_SCHEMA IN ($listaPortal) ORDER BY 1,2;" (Join-Path $pasta 'portal_eventos.tsv') | Out-Null

    Log 'Portal: contagem exata e checksums das tabelas...'
    $tabs = Rodar "SELECT TABLE_SCHEMA, TABLE_NAME, IFNULL(TABLE_ROWS,0) FROM information_schema.TABLES WHERE TABLE_SCHEMA IN ($listaPortal) AND TABLE_TYPE='BASE TABLE' ORDER BY 1;" (Join-Path $pasta '_lista_portal.tmp') -SemCabecalho
    $sbC = New-Object Text.StringBuilder; $sbK = New-Object Text.StringBuilder
    foreach ($t in $tabs) {
        $p = "$t".Split("`t"); if ($p.Count -ne 3) { continue }
        [void]$sbC.AppendLine("SELECT '$($p[0])', '$($p[1])', COUNT(*) FROM ``$($p[0])``.``$($p[1])``;")
        if ([long]$p[2] -le 20000) { [void]$sbK.AppendLine("CHECKSUM TABLE ``$($p[0])``.``$($p[1])``;") }
    }
    Rodar $sbC.ToString() (Join-Path $pasta 'portal_contagens.tsv') -SemCabecalho | Out-Null
    Rodar $sbK.ToString() (Join-Path $pasta 'portal_checksums.tsv') -SemCabecalho | Out-Null
    Remove-Item (Join-Path $pasta '_lista_portal.tmp') -ErrorAction SilentlyContinue

    Log 'Universal: empresa, migração, sincronismo e módulos (sem colunas de senha)...'
    $tabsU = Rodar "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='guniversal_dbp' AND TABLE_TYPE IN ('BASE TABLE','VIEW') AND (TABLE_NAME LIKE '%empresa%' OR TABLE_NAME LIKE '%migracao%' OR TABLE_NAME LIKE '%sincron%' OR TABLE_NAME LIKE '%modulo%' OR TABLE_NAME LIKE '%backup%' OR TABLE_NAME LIKE '%access%' OR TABLE_NAME LIKE 'servicos%' OR TABLE_NAME LIKE 'orq%') ORDER BY 1;" (Join-Path $pasta '_lista_universal.tmp') -SemCabecalho
    Remove-Item (Join-Path $pasta '_lista_universal.tmp') -ErrorAction SilentlyContinue
    foreach ($tu in $tabsU) {
        $tu = "$tu".Trim(); if ($tu -notmatch '^[A-Za-z0-9_]+$') { continue }
        $cols = Rodar "SELECT CONCAT('``', COLUMN_NAME, '``') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='guniversal_dbp' AND TABLE_NAME='$tu' AND COLUMN_NAME NOT REGEXP 'senha|pass|token|secret|segredo|chave_api|api_key|credencial' ORDER BY ORDINAL_POSITION;" (Join-Path $pasta '_cols.tmp') -SemCabecalho
        Remove-Item (Join-Path $pasta '_cols.tmp') -ErrorAction SilentlyContinue
        $lista = ($cols | ForEach-Object { "$_".Trim() } | Where-Object { $_ -match '^`[^`]+`$' }) -join ','
        if (-not $lista) { continue }
        Rodar "SELECT $lista FROM guniversal_dbp.``$tu`` LIMIT 5000;" (Join-Path $pasta "universal_$tu.tsv") | Out-Null
    }
}
finally {
    if (Test-Path $cnf) { Remove-Item $cnf -Force }
    $conteudoCnf = $null
}
$n = (Get-ChildItem $pasta | Measure-Object).Count
Log "Concluído: $n arquivos em $pasta" 'Green'
