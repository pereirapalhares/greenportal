<?php
declare(strict_types=1);

/*
 * Lista dos bancos de empresa (08/12/2026) — substitui listas fixas de bancos nos scripts.
 * Fonte: guniversal_dbp.empresa (banco_dados), só bancos que existem no MySQL. Por padrão entram as empresas ATIVAS
 * (guniversal_dbp.vw_empresas_ativas) e as em implantação (status PENDENTE_VALIDACAO, ex.: Luxottica Sumaré); com
 * $soAtivas = true, só as ATIVAS. Se o universal não responder, cai no critério antigo (information_schema: bancos *_dbp
 * com menus, perfis, permissoes e usuarios).
 *
 * Os bancos de modelo (gmodelo_dbp, gmodelo2_dbp…) entram sempre: não são empresas no universal, mas recebem as migrações.
 * Uso: EmpresasBancos::lista($env)  /  EmpresasBancos::lista($env, ['gcrown_dbp'])  (filtra, sempre dentro da lista)
 * Não substitui classes/HomologacaoBancos.php: aquela é, de propósito, o subconjunto de bancos da homologação.
 */
final class EmpresasBancos
{
    public const STATUS_INCLUIDOS = ['ATIVA', 'PENDENTE_VALIDACAO'];

    /** @return string[] bancos em ordem alfabética */
    public static function lista(array $env, array $filtro = [], bool $soAtivas = false): array
    {
        require_once __DIR__ . '/GreenPortalDatabase.php';
        $universal = (string)($env['GUNIVERSAL_DB_DATABASE'] ?? 'guniversal_dbp');
        $g = GreenPortalDatabase::connect($env, 'information_schema', 'GPT');
        $existentes = array_flip(array_map('strtolower', $g->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA')->fetchAll(PDO::FETCH_COLUMN)));
        $bancos = [];
        try {
            $u = GreenPortalDatabase::connect($env, $universal, 'GUNIVERSAL');
            $status = $soAtivas ? ['ATIVA'] : self::STATUS_INCLUIDOS;
            $st = $u->prepare("SELECT LOWER(TRIM(`banco_dados`)) FROM `empresa` WHERE `banco_dados` IS NOT NULL AND TRIM(`banco_dados`) <> ''
                AND UPPER(`status`) IN (" . implode(', ', array_fill(0, count($status), '?')) . ')');
            $st->execute($status);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $b) if (isset($existentes[$b]) && $b !== strtolower($universal)) $bancos[$b] = true;
        } catch (Throwable) {
            $bancos = [];
        }
        // Bancos de modelo/teste (gmodelo_dbp, gmodelo2_dbp…): não são empresas no universal, mas recebem as migrações
        if ($bancos) foreach (array_keys($existentes) as $s) if (preg_match('/^gmodelo\d*_dbp$/', (string)$s)) $bancos[(string)$s] = true;
        if (!$bancos) {
            foreach ($g->query("SELECT TABLE_SCHEMA FROM information_schema.TABLES WHERE TABLE_NAME IN ('menus', 'perfis', 'permissoes', 'usuarios')
                AND TABLE_SCHEMA LIKE '%\\_dbp' GROUP BY TABLE_SCHEMA HAVING COUNT(DISTINCT TABLE_NAME) = 4")->fetchAll(PDO::FETCH_COLUMN) as $b)
                if ($b !== $universal && !str_ends_with((string)$b, '_seguranca_dbp')) $bancos[strtolower((string)$b)] = true;
        }
        $bancos = array_keys($bancos);
        sort($bancos);
        if ($filtro) {
            $filtro = array_map(static fn($x) => strtolower(trim((string)$x)), $filtro);
            foreach ($filtro as $f) if (!in_array($f, $bancos, true)) throw new InvalidArgumentException("Banco $f não é banco de empresa (guniversal_dbp.empresa).");
            $bancos = array_values(array_intersect($bancos, $filtro));
        }
        return $bancos;
    }
}
