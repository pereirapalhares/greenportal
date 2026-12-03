<#
.SYNOPSIS
  Investiga as linhas da Homologação de Fornecedores da Luxottica que estão no legado e não estão no portal. Só faz leituras.

.DESCRIPTION
  Compara green_luxottica (legado) com gluxottica_dbp (portal):
    fo_fornecedorxcriterios            9.300 no legado × 7.392 no portal
    fo_fornecedorxcriterios_historico  3,38 milhões × 244 mil
    fo_equipamentos, fo_fornecedoresxtipofornecedores, fo_tipofornecedoresxcriteriofornecedores,
    fo_tipofuncionariosxcriteriofuncionarios (diferenças pequenas)
  e lista os registros de migração e de órfãos que a migração gravou no portal.

  Grava em E:\backup\diag_luxottica_homolog_AAAAMMDD_HHMM um TSV por pergunta. Nada é alterado.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File E:\wamp\apps\greenportal\scripts\diagnostico-luxottica-homologacao.ps1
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
$pasta = Join-Path $Destino ('diag_luxottica_homolog_' + (Get-Date -Format 'yyyyMMdd_HHmm'))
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

    Rodar '01_registros_migracao' @"
SELECT codregistromigracao, codigo_migracao, origem, destino, tipo, versao, status, quantidade_registros, iniciada_em, concluida_em, criado_em, LEFT(CAST(detalhes AS CHAR),4000) detalhes FROM {P}.registros_migracao ORDER BY 1;
"@
    Rodar '02_orfaos' @"
SELECT codorfao, encontrado_em, REPLACE(REPLACE(dados,'\r',' '),'\n',' ') dados FROM {P}.migracao_registros_orfaos ORDER BY 1;
"@

    Rodar '03_fxc_resumo' @"
SELECT 'legado' lado, COUNT(*) linhas, MIN(codfornecedorxcriterios) menor_cod, MAX(codfornecedorxcriterios) maior_cod FROM {L}.fo_fornecedorxcriterios
UNION ALL SELECT 'portal', COUNT(*), MIN(codfornecedorxcriterios), MAX(codfornecedorxcriterios) FROM {P}.fo_fornecedorxcriterios;
SELECT 'mesmo codigo nos dois' item, COUNT(*) qtd FROM {L}.fo_fornecedorxcriterios l JOIN {P}.fo_fornecedorxcriterios p ON p.codfornecedorxcriterios=l.codfornecedorxcriterios
UNION ALL SELECT 'mesmo codigo, fornecedor/tipo/criterio diferentes', COUNT(*) FROM {L}.fo_fornecedorxcriterios l JOIN {P}.fo_fornecedorxcriterios p ON p.codfornecedorxcriterios=l.codfornecedorxcriterios
   WHERE NOT (p.codfornecedor<=>l.codfornecedor AND p.codtipo<=>l.codtipo AND p.codcriterio<=>l.codcriterio)
UNION ALL SELECT 'mesmo codigo, situacao/validade diferentes', COUNT(*) FROM {L}.fo_fornecedorxcriterios l JOIN {P}.fo_fornecedorxcriterios p ON p.codfornecedorxcriterios=l.codfornecedorxcriterios
   WHERE NOT (p.situacao<=>l.situacao AND p.datadevalidade<=>l.datadevalidade AND p.enviadoodocumento<=>l.enviadoodocumento)
UNION ALL SELECT 'so no portal (criado depois da migracao?)', COUNT(*) FROM {P}.fo_fornecedorxcriterios p WHERE NOT EXISTS (SELECT 1 FROM {L}.fo_fornecedorxcriterios l WHERE l.codfornecedorxcriterios=p.codfornecedorxcriterios)
UNION ALL SELECT 'so no legado', COUNT(*) FROM {L}.fo_fornecedorxcriterios l WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios p WHERE p.codfornecedorxcriterios=l.codfornecedorxcriterios);
"@

    Rodar '04_fxc_motivos' @"
SELECT motivo, COUNT(*) qtd, MIN(codfornecedorxcriterios) exemplo_menor, MAX(codfornecedorxcriterios) exemplo_maior FROM (
 SELECT l.codfornecedorxcriterios,
  CASE
   WHEN l.codfornecedor IS NULL OR l.codcriterio IS NULL OR l.codtipo IS NULL THEN '1 fornecedor/tipo/criterio vazio'
   WHEN NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedores f WHERE f.codfornecedor=l.codfornecedor) THEN '2 fornecedor nao existe no portal'
   WHEN NOT EXISTS (SELECT 1 FROM {L}.fo_fornecedores f WHERE f.codfornecedor=l.codfornecedor) THEN '3 fornecedor nao existe nem no legado'
   WHEN NOT EXISTS (SELECT 1 FROM {P}.fo_criteriofornecedores c WHERE c.codcriteriofornecedor=l.codcriterio) THEN '4 criterio nao existe no portal'
   WHEN NOT EXISTS (SELECT 1 FROM {P}.fo_tipofornecedores t WHERE t.codtipofornecedor=l.codtipo) THEN '5 tipo nao existe no portal'
   WHEN EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios p WHERE p.codfornecedor=l.codfornecedor AND p.codtipo=l.codtipo AND p.codcriterio=l.codcriterio) THEN '6 mesma combinacao existe no portal com outro codigo (duplicado no legado?)'
   WHEN NOT EXISTS (SELECT 1 FROM {L}.fo_tipofornecedoresxcriteriofornecedores x WHERE x.codtipofornecedor=l.codtipo AND x.codcriteriofornecedor=l.codcriterio) THEN '7 criterio nao pertence mais ao tipo (legado)'
   WHEN NOT EXISTS (SELECT 1 FROM {L}.fo_fornecedoresxtipofornecedores x WHERE x.codfornecedor=l.codfornecedor AND x.codtipofornecedor=l.codtipo) THEN '8 fornecedor nao tem mais esse tipo (legado)'
   ELSE '9 outro'
  END motivo
 FROM {L}.fo_fornecedorxcriterios l
 WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios p WHERE p.codfornecedorxcriterios=l.codfornecedorxcriterios)
) x GROUP BY motivo ORDER BY motivo;
SELECT 'duplicados no legado (fornecedor,tipo,criterio)' item, COUNT(*) grupos, COALESCE(SUM(n),0) linhas FROM (SELECT COUNT(*) n FROM {L}.fo_fornecedorxcriterios GROUP BY codfornecedor, codtipo, codcriterio HAVING COUNT(*)>1) d;
"@

    Rodar '05_fxc_amostra_faltantes' @"
SELECT l.codfornecedorxcriterios, l.codfornecedor, f.razaosocial, l.codtipo, l.codcriterio, l.situacao, l.enviadoodocumento, l.datadevalidade, l.incluidocontrato, l.emprotocolo
FROM {L}.fo_fornecedorxcriterios l LEFT JOIN {L}.fo_fornecedores f ON f.codfornecedor=l.codfornecedor
WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios p WHERE p.codfornecedorxcriterios=l.codfornecedorxcriterios)
ORDER BY RAND(7) LIMIT 60;
SELECT l.situacao, l.enviadoodocumento, COUNT(*) qtd FROM {L}.fo_fornecedorxcriterios l
WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios p WHERE p.codfornecedorxcriterios=l.codfornecedorxcriterios) GROUP BY 1,2 ORDER BY 3 DESC;
"@

    Rodar '06_hist_resumo' @"
SELECT 'legado' lado, COUNT(*) linhas, MIN(CODHISTORICO) menor_cod, MAX(CODHISTORICO) maior_cod, MIN(DATAALTERACAO) primeira, MAX(DATAALTERACAO) ultima, COUNT(DISTINCT codfornecedorxcriterios) documentos FROM {L}.fo_fornecedorxcriterios_historico
UNION ALL SELECT 'portal', COUNT(*), MIN(CODHISTORICO), MAX(CODHISTORICO), MIN(DATAALTERACAO), MAX(DATAALTERACAO), COUNT(DISTINCT codfornecedorxcriterios) FROM {P}.fo_fornecedorxcriterios_historico;
SELECT 'mesmo CODHISTORICO nos dois' item, COUNT(*) qtd FROM {L}.fo_fornecedorxcriterios_historico l JOIN {P}.fo_fornecedorxcriterios_historico p ON p.CODHISTORICO=l.CODHISTORICO
UNION ALL SELECT 'so no portal', COUNT(*) FROM {P}.fo_fornecedorxcriterios_historico p WHERE NOT EXISTS (SELECT 1 FROM {L}.fo_fornecedorxcriterios_historico l WHERE l.CODHISTORICO=p.CODHISTORICO);
"@

    Rodar '07_hist_faltantes_por_ano' @"
SELECT YEAR(l.DATAALTERACAO) ano, COUNT(*) linhas_legado,
  SUM(EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios_historico p WHERE p.CODHISTORICO=l.CODHISTORICO)) no_portal
FROM {L}.fo_fornecedorxcriterios_historico l GROUP BY 1 ORDER BY 1;
"@

    Rodar '08_hist_faltantes_motivos' @"
SELECT CASE
   WHEN NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios d WHERE d.codfornecedorxcriterios=l.codfornecedorxcriterios) THEN 'documento nao existe no portal'
   ELSE 'documento existe no portal' END situacao_documento,
  COUNT(*) qtd
FROM {L}.fo_fornecedorxcriterios_historico l
WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios_historico p WHERE p.CODHISTORICO=l.CODHISTORICO)
GROUP BY 1;
SELECT l.CODUSUARIOALTERACAO, COUNT(*) qtd_faltantes, MIN(l.DATAALTERACAO) primeira, MAX(l.DATAALTERACAO) ultima
FROM {L}.fo_fornecedorxcriterios_historico l
WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios_historico p WHERE p.CODHISTORICO=l.CODHISTORICO)
GROUP BY 1 ORDER BY 2 DESC LIMIT 20;
SELECT HOUR(l.DATAALTERACAO) hora, COUNT(*) qtd_faltantes
FROM {L}.fo_fornecedorxcriterios_historico l
WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedorxcriterios_historico p WHERE p.CODHISTORICO=l.CODHISTORICO)
GROUP BY 1 ORDER BY 1;
"@

    # Repetições: linha do histórico igual à anterior do mesmo documento (todas as colunas de dados iguais)
    Rodar '09_hist_repeticoes' @"
SELECT lado, COUNT(*) linhas, SUM(repetida) repetidas_iguais_a_anterior FROM (
 SELECT 'legado' lado,
  (LAG(CONCAT_WS('|',codfornecedor,codtipo,codcriterio,enviadoodocumento,datadevalidade,datadereacao,situacao,incluidocontrato,codusuario,codusuario_fornecedor,MD5(IFNULL(observacao,'')),MD5(IFNULL(observacao_do_fornecedor,'')),emprotocolo,datacobranca_emprotocolo))
     OVER (PARTITION BY codfornecedorxcriterios ORDER BY DATAALTERACAO, CODHISTORICO)
   <=> CONCAT_WS('|',codfornecedor,codtipo,codcriterio,enviadoodocumento,datadevalidade,datadereacao,situacao,incluidocontrato,codusuario,codusuario_fornecedor,MD5(IFNULL(observacao,'')),MD5(IFNULL(observacao_do_fornecedor,'')),emprotocolo,datacobranca_emprotocolo)) repetida
 FROM {L}.fo_fornecedorxcriterios_historico
 UNION ALL
 SELECT 'portal',
  (LAG(CONCAT_WS('|',codfornecedor,codtipo,codcriterio,enviadoodocumento,datadevalidade,datadereacao,situacao,incluidocontrato,codusuario,codusuario_fornecedor,MD5(IFNULL(observacao,'')),MD5(IFNULL(observacao_do_fornecedor,'')),emprotocolo,datacobranca_emprotocolo))
     OVER (PARTITION BY codfornecedorxcriterios ORDER BY DATAALTERACAO, CODHISTORICO)
   <=> CONCAT_WS('|',codfornecedor,codtipo,codcriterio,enviadoodocumento,datadevalidade,datadereacao,situacao,incluidocontrato,codusuario,codusuario_fornecedor,MD5(IFNULL(observacao,'')),MD5(IFNULL(observacao_do_fornecedor,'')),emprotocolo,datacobranca_emprotocolo))
 FROM {P}.fo_fornecedorxcriterios_historico
) x GROUP BY lado;
SELECT codfornecedorxcriterios, COUNT(*) linhas_legado, MIN(DATAALTERACAO) primeira, MAX(DATAALTERACAO) ultima
FROM {L}.fo_fornecedorxcriterios_historico GROUP BY 1 ORDER BY 2 DESC LIMIT 20;
"@

    Rodar '10_tabelas_menores' @"
SELECT 'fo_equipamentos' tabela, l.codequipamento cod, l.codfornecedor, NULL cod2, NULL cod3,
  IF(EXISTS (SELECT 1 FROM {P}.fo_fornecedores f WHERE f.codfornecedor=l.codfornecedor),'fornecedor existe','FORNECEDOR NAO EXISTE NO PORTAL') obs
FROM {L}.fo_equipamentos l WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_equipamentos p WHERE p.codequipamento=l.codequipamento)
UNION ALL
SELECT 'fo_fornecedoresxtipofornecedores', l.codfornecedorxtipofornecedores, l.codfornecedor, l.codtipofornecedor, NULL,
  CONCAT_WS(' / ',
    IF(EXISTS (SELECT 1 FROM {P}.fo_fornecedores f WHERE f.codfornecedor=l.codfornecedor),NULL,'fornecedor nao existe'),
    IF(EXISTS (SELECT 1 FROM {P}.fo_tipofornecedores t WHERE t.codtipofornecedor=l.codtipofornecedor),NULL,'tipo nao existe'),
    IF(EXISTS (SELECT 1 FROM {P}.fo_fornecedoresxtipofornecedores p WHERE p.codfornecedor=l.codfornecedor AND p.codtipofornecedor=l.codtipofornecedor),'combinacao existe com outro codigo',NULL))
FROM {L}.fo_fornecedoresxtipofornecedores l WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_fornecedoresxtipofornecedores p WHERE p.codfornecedorxtipofornecedores=l.codfornecedorxtipofornecedores)
UNION ALL
SELECT 'fo_tipofornecedoresxcriteriofornecedores', l.codchave, l.codtipofornecedor, l.codcriteriofornecedor, l.nivel_de_exigencia,
  CONCAT_WS(' / ',
    IF(EXISTS (SELECT 1 FROM {P}.fo_tipofornecedores t WHERE t.codtipofornecedor=l.codtipofornecedor),NULL,'tipo nao existe'),
    IF(EXISTS (SELECT 1 FROM {P}.fo_criteriofornecedores c WHERE c.codcriteriofornecedor=l.codcriteriofornecedor),NULL,'criterio nao existe'),
    IF(EXISTS (SELECT 1 FROM {P}.fo_tipofornecedoresxcriteriofornecedores p WHERE p.codtipofornecedor=l.codtipofornecedor AND p.codcriteriofornecedor=l.codcriteriofornecedor AND p.nivel_de_exigencia<=>l.nivel_de_exigencia),'combinacao existe com outro codigo',NULL))
FROM {L}.fo_tipofornecedoresxcriteriofornecedores l WHERE NOT EXISTS (SELECT 1 FROM {P}.fo_tipofornecedoresxcriteriofornecedores p WHERE p.codchave=l.codchave);
SELECT motivo, COUNT(*) qtd FROM (
 SELECT CASE
   WHEN NOT EXISTS (SELECT 1 FROM {P}.fo_tipofuncionarios t WHERE t.codtipofuncionario=l.codtipofuncionario) THEN 'tipo de funcionario nao existe no portal'
   WHEN NOT EXISTS (SELECT 1 FROM {P}.fo_criteriofuncionarios c WHERE c.codcriteriofuncionario=l.codcriteriofuncionario) THEN 'criterio de funcionario nao existe no portal'
   WHEN EXISTS (SELECT 1 FROM {P}.fo_tipofuncionariosxcriteriofuncionarios p WHERE p.codtipofuncionario=l.codtipofuncionario AND p.codcriteriofuncionario=l.codcriteriofuncionario) THEN 'presente no portal'
   ELSE 'faltando sem motivo aparente' END motivo
 FROM {L}.fo_tipofuncionariosxcriteriofuncionarios l) x GROUP BY motivo;
SELECT 'fo_tipofuncionariosxcriteriofuncionarios duplicados no legado' item, COUNT(*) grupos, COALESCE(SUM(n-1),0) linhas_a_mais FROM (SELECT COUNT(*) n FROM {L}.fo_tipofuncionariosxcriteriofuncionarios GROUP BY codtipofuncionario, codcriteriofuncionario HAVING COUNT(*)>1) d;
"@
}
finally {
    if (Test-Path $cnf) { Remove-Item $cnf -Force }
    $conteudoCnf = $null
}
$n = (Get-ChildItem $pasta | Measure-Object).Count
Log "Concluído: $n arquivos em $pasta" 'Green'
