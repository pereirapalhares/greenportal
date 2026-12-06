<?php
declare(strict_types=1);

/*
 * Tipos de anexo do GED: tabela e chave do registro de origem e pasta dos arquivos. Antes ficava dentro de
 * principal/api/gestao_arquivos.php; separado na migração 440 para o visualizador saber a unidade do registro
 * (carimbos e marcas d'água por unidade) com a mesma regra da API do GED.
 */
require_once __DIR__ . '/GreenPortalDatabase.php';

final class GedTipos
{
    /* Migração 443 (visualizador, entrega 7): 'legislacao' = PDF da norma (texto íntegro), comum a todas as empresas, em
       E:\projetoGreen\GED\legislacao\<código>.pdf; o registro é a legislação da empresa (CODLEGISLACAO) e só tem esse arquivo
       (GedStorageService::folders e api/gestao_arquivos.php tratam o caso). Só leitura. */
    public const MAPA = ['legislacao'=>['table'=>'legislacao','field'=>'CODLEGISLACAO','folder'=>'legislacao'],'controles'=>['table'=>'documentos','field'=>'CODDOCUMENTO','folder'=>'documentos'],'documentos'=>['table'=>'documentos','field'=>'CODDOCUMENTO','folder'=>'documentos'],'licencas'=>['table'=>'li_licencas','field'=>'CODLICENCA','folder'=>'licencas'],'treinamentos'=>['table'=>'ml_treinamentos','field'=>'CODTREINAMENTO','folder'=>'treinamentos'],'infraestrutura'=>['table'=>'ml_infraestrutura','field'=>'CODINFRAESTRUTURA','folder'=>'infraestrutura'],'planodeacao'=>['table'=>'li_planodeacao','field'=>'CODPLANOACAO','folder'=>'li_planodeacao'],'infraestruturamanutencoes'=>['table'=>'ml_infraestrutura_manutencoes','field'=>'CODMANUTENCAO','folder'=>'ml_infraestrutura_manutencoes'],'treinamentoparticipantes'=>['table'=>'ml_treinamentos_participantes','field'=>'CODPARTICIPANTE','folder'=>'ml_treinamentos_participantes'],'licencataxas'=>['table'=>'li_taxas','field'=>'CODTAXA','folder'=>'li_taxas'],'medicao'=>['table'=>'mm_monitoramento','field'=>'CODMONITORAMENTO','folder'=>'mm_monitoramento'],'homativo'=>['table'=>'hom_ativo_doc','field'=>'CODATIVODOC','folder'=>'hom_ativo_doc'],'auditoria'=>['table'=>'auditoria_planejamento','field'=>'CODAUDITORIA','folder'=>'auditoria'],'funcionarios'=>['table'=>'fo_funcionarios','field'=>'CODFUNCIONARIO','folder'=>'fo_funcionarios'],'fornecedorcriterios'=>['table'=>'fo_fornecedorxcriterios','field'=>'CODFORNECEDORXCRITERIOS','folder'=>'fo_fornecedorxcriterios'],'funcionariocriterios'=>['table'=>'fo_funcionarioxtiposxcriterios','field'=>'CODIGO','folder'=>'fo_funcionarioxtiposxcriterios'],'funcionariotreinamentos'=>['table'=>'fo_funcionarioxtiposxtreinamentos','field'=>'CODIGO','folder'=>'fo_funcionarioxtiposxtreinamentos'],'fornecedorcertificados'=>['table'=>'fo_certificados','field'=>'CODCERTIFICADO','folder'=>'fo_certificados'],'fornecedorquimicos'=>['table'=>'fo_produtoquimico','field'=>'CODPRODUTO','folder'=>'fo_produtoquimico'],'fornecedorequipamentos'=>['table'=>'fo_equipamentos','field'=>'CODEQUIPAMENTO','folder'=>'fo_equipamentos'],'fornecedorplanos'=>['table'=>'fo_planodeacao','field'=>'CODPLANOACAO','folder'=>'fo_planodeacao'],'fornecedorauditoria'=>['table'=>'fo_fornecedoresxtipofornecedores','field'=>'CODFORNECEDORXTIPOFORNECEDORES','folder'=>'fo_fornecedorxauditoria'],'ncocorrencia'=>['table'=>'vw_nc_ocorrencia','field'=>'CODOCORRENCIA','folder'=>'nc_indicacao_ocorrencia'],'ncanalise'=>['table'=>'vw_nc_ocorrencia','field'=>'CODOCORRENCIA','folder'=>'nc_analise_ocorrencia'],'ncplano'=>['table'=>'vw_nc_planodeacao','field'=>'CODPLANOACAO','folder'=>'nc_planodeacao']];

    /** Migração 443: banco comum da legislação (glegislacao_dbp), onde fica a tabela legislacao do tipo 'legislacao'. */
    public static function bancoLegislacao(array $env): PDO
    {
        static $pdo = null;
        return $pdo ??= GreenPortalDatabase::connect($env, (string)($env['GLEGISLACAO_DB_DATABASE'] ?? 'glegislacao_dbp'), 'GLEGISLACAO');
    }

    public static function config(string $tipo): ?array
    {
        return self::MAPA[strtolower(trim($tipo))] ?? null;
    }

    /** Unidade do registro de origem (CODUNIDADE da tabela do tipo), ou 0 se o registro não tiver unidade. */
    public static function unidade(PDO $pdo, string $tipo, int $valor): int
    {
        $cfg = self::config($tipo);
        if ($cfg === null || $valor < 1 || strtolower(trim($tipo)) === 'legislacao') return 0; // a norma não tem unidade
        try {
            $rows = GreenPortalDatabase::call($pdo, 'CALL sp_crud_select(:tabela,:filtros,NULL,1,0)', ['tabela' => $cfg['table'], 'filtros' => json_encode([$cfg['field'] => $valor])]);
            return max(0, (int)($rows[0]['CODUNIDADE'] ?? $rows[0]['codunidade'] ?? 0));
        } catch (Throwable) {
            return 0;
        }
    }
}
