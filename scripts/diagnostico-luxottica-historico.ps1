<#
.SYNOPSIS
  Segunda parte: por que 3,1 milhões de linhas do histórico de documentos da Luxottica não estão no portal. Só faz leituras.

.DESCRIPTION
  Compara green_luxottica (legado) com gluxottica_dbp (portal):
    fo_fornecedorxcriterios            9.300 no legado × 7.392 no portal
    fo_fornecedorxcriterios_historico  3,38 milhões × 244 mil
    fo_equipamentos, fo_fornecedoresxtipofornecedores, fo_tipofornecedoresxcriteriofornecedores,
    fo_tipofuncionariosxcriteriofuncionarios (diferenças pequenas)
  e lista os registros de migração e de órfãos que a migração gravou no portal.

  Grava em E:\backup\diag_luxottica_hist2_AAAAMMDD_HHMM um TSV por pergunta. Nada é alterado.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\diagnostico-luxottica-historico.ps1
#>
param(
    [string]$Legado   = 'green_luxottica',
    [string]$Portal   = 'gluxottica_dbp',
    [string]$Destino  = 'E:\backup',
    [string]$MysqlBin = 'E:\wamp\bin\mysql\mysql8.4.7\bin',
    [string]$Usuario  = 'root',
    [string]$Servidor = 'localhost',
    [int]$Porta       = 3306
)

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = New-Object Text.UTF8Encoding($false)
$mysql = Join-Path $MysqlBin 'mysql.exe'
if (-not (Test-Path $mysql)) { throw "Não encontrei $mysql. Ajuste -MysqlBin." }
$pasta = Join-Path $Destino ('diag_luxottica_hist2_' + (Get-Date -Format 'yyyyMMdd_HHmm'))
New-Item -ItemType Directory -Force -Path $pasta | Out-Null
$utf8 = New-Object Text.UTF8Encoding($false)
function Log([string]$m, [string]$cor = 'Gray') { Write-Host ((Get-Date -Format 'HH:mm:ss') + '  ' + $m) -ForegroundColor $cor }

$seg   = Read-Host "Senha do MySQL para $Usuario@$Servidor" -AsSecureString
$bstr  = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($seg)
$senha = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
$pastaCnf = Join-Path $env:LOCALAPPDATA 'GreenPortal\dump'
New-Item -ItemType Directory -Force -Path $pastaCnf | Out-Null
$cnf = Join-Path $pastaCnf ('gp_dh_' + [guid]::NewGuid().ToString('N') + '.cnf')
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
function Rodar([string]$nome, [string]$sqlTexto) {
    Log $nome
    Garantir-Cnf
    $arqSql = Join-Path $pastaCnf ('q_' + [guid]::NewGuid().ToString('N') + '.sql')
    $sqlTexto = $sqlTexto.Replace('{L}', "``$Legado``").Replace('{P}', "``$Portal``")
    [IO.File]::WriteAllText($arqSql, "SET SESSION TRANSACTION READ ONLY;`r`n" + $sqlTexto, $script:utf8)
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $ini = Get-Date
    $out = Get-Content -Raw -Encoding UTF8 $arqSql | & $mysql "--defaults-extra-file=$cnf" --batch --force 2>&1
    $ErrorActionPreference = $eap
    Remove-Item $arqSql -Force -ErrorAction SilentlyContinue
    if ($null -eq $out) { $out = @() }
    [IO.File]::WriteAllLines((Join-Path $pasta "$nome.tsv"), [string[]]@($out | ForEach-Object { "$_" }), $script:utf8)
    Log ("   {0:n0} s" -f ((Get-Date) - $ini).TotalSeconds) 'DarkGray'
}

try {
    Garantir-Cnf
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    $teste = & $mysql "--defaults-extra-file=$cnf" --batch --skip-column-names -e "SELECT CURRENT_USER()" 2>&1
    $codigo = $LASTEXITCODE; $ErrorActionPreference = $eap
    if ($codigo -ne 0) { throw ("Não consegui entrar no MySQL: " + ($teste | Out-String).Trim()) }
    Log ("Conexão: " + ($teste | Out-String).Trim() + "   Destino: $pasta") 'Cyan'

    Rodar '11_hist_faltantes_por_fornecedor' @"
SELECT CASE
   WHEN l.codfornecedor IS NULL THEN 'a fornecedor vazio'
   WHEN NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedores f WHERE f.codfornecedor=l.codfornecedor) THEN 'b fornecedor do historico nao existe no portal'
   WHEN EXISTS (SELECT 1 FROM {P}.fo_fornecedores f WHERE f.codfornecedor=l.codfornecedor AND COALESCE(f.razaosocial,'') LIKE '%- migra%o 217') THEN 'c fornecedor provisorio 217'
   ELSE 'd fornecedor existe no portal' END situacao, COUNT(*) qtd
FROM {L}.fo_fornecedorxcriterios_historico l
WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios_historico p WHERE p.CODHISTORICO=l.CODHISTORICO)
GROUP BY 1 ORDER BY 1;
SELECT t.codfornecedor, t.qtd_faltantes,
  EXISTS (SELECT 1 FROM {L}.fo_fornecedores f WHERE f.codfornecedor=t.codfornecedor) no_legado,
  EXISTS (SELECT 1 FROM {P}.fo_fornecedores f WHERE f.codfornecedor=t.codfornecedor) no_portal,
  (SELECT d.codfornecedor FROM {L}.fo_fornecedorxcriterios d WHERE d.codfornecedorxcriterios=t.um_documento) fornecedor_do_documento
FROM (SELECT l.codfornecedor, COUNT(*) qtd_faltantes, MIN(l.codfornecedorxcriterios) um_documento
      FROM {L}.fo_fornecedorxcriterios_historico l
      WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios_historico p WHERE p.CODHISTORICO=l.CODHISTORICO)
      GROUP BY l.codfornecedor ORDER BY 2 DESC LIMIT 25) t;
"@

    Rodar '12_hist_mudancas_reais_faltantes' @"
SELECT CASE WHEN repetida=1 THEN 'repeticao (igual a anterior)' ELSE 'mudanca real' END tipo_linha,
  CASE WHEN EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios_historico p WHERE p.CODHISTORICO=x.CODHISTORICO) THEN 'no portal' ELSE 'falta no portal' END onde,
  CASE WHEN EXISTS (SELECT 1 FROM {P}.fo_fornecedores f WHERE f.codfornecedor=x.codfornecedor) THEN 'fornecedor existe' ELSE 'fornecedor nao existe' END fornecedor,
  COUNT(*) qtd
FROM (
 SELECT CODHISTORICO, codfornecedor,
  COALESCE(LAG(CONCAT_WS('|',codfornecedor,codtipo,codcriterio,enviadoodocumento,datadevalidade,datadereacao,situacao,incluidocontrato,codusuario,codusuario_fornecedor,MD5(IFNULL(observacao,'')),MD5(IFNULL(observacao_do_fornecedor,'')),emprotocolo,datacobranca_emprotocolo))
     OVER (PARTITION BY codfornecedorxcriterios ORDER BY DATAALTERACAO, CODHISTORICO)
   <=> CONCAT_WS('|',codfornecedor,codtipo,codcriterio,enviadoodocumento,datadevalidade,datadereacao,situacao,incluidocontrato,codusuario,codusuario_fornecedor,MD5(IFNULL(observacao,'')),MD5(IFNULL(observacao_do_fornecedor,'')),emprotocolo,datacobranca_emprotocolo),0) repetida
 FROM {L}.fo_fornecedorxcriterios_historico
) x GROUP BY 1,2,3 ORDER BY 1,2,3;
"@
}
finally {
    if (Test-Path $cnf) { Remove-Item $cnf -Force }
    $conteudoCnf = $null
}
$n = (Get-ChildItem $pasta | Measure-Object).Count
Log "Concluído: $n arquivos em $pasta" 'Green'
