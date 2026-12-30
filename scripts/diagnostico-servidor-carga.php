<?php
declare(strict_types=1);

/*
 * Diagnóstico (30/12/2026, lg1114) — só leitura: o que está ocupando o servidor (CPU 84%, 962 MB livres de 8 GB às 18:55).
 * Mede o uso de CPU de cada programa durante 5 segundos e lista os que mais usam CPU e memória (só nome, PID e números;
 * a linha de comando só dos programas do portal: php, httpd, mysqld). Não encerra nada.
 * Uso: php scripts\diagnostico-servidor-carga.php
 */
$ps = <<<'PS'
$a = Get-Process | Select-Object Id,ProcessName,CPU
Start-Sleep -Seconds 5
$b = Get-Process | Select-Object Id,ProcessName,CPU,WorkingSet64,StartTime
$cpus = (Get-CimInstance Win32_ComputerSystem).NumberOfLogicalProcessors
$r = foreach ($p in $b) { $x = $a | Where-Object { $_.Id -eq $p.Id } | Select-Object -First 1; $d = if ($x -and $p.CPU -ne $null -and $x.CPU -ne $null) { ($p.CPU - $x.CPU) / 5 / $cpus * 100 } else { 0 };
  [pscustomobject]@{ pid=$p.Id; nome=$p.ProcessName; cpu_pct=[math]::Round($d,1); mem_mb=[int]($p.WorkingSet64/1MB); inicio= if ($p.StartTime) { $p.StartTime.ToString('yyyy-MM-dd HH:mm') } else { '' } } }
$porNome = $r | Group-Object nome | ForEach-Object { [pscustomobject]@{ nome=$_.Name; qtd=$_.Count; cpu_pct=[math]::Round(($_.Group | Measure-Object cpu_pct -Sum).Sum,1); mem_mb=[int](($_.Group | Measure-Object mem_mb -Sum).Sum) } }
[pscustomobject]@{ nucleos=$cpus; top_cpu=($r | Sort-Object cpu_pct -Descending | Select-Object -First 15); top_mem=($porNome | Sort-Object mem_mb -Descending | Select-Object -First 15); por_programa_cpu=($porNome | Sort-Object cpu_pct -Descending | Select-Object -First 12) } | ConvertTo-Json -Depth 4 -Compress
PS;
$arq = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gp-diag-carga-' . getmypid() . '.ps1';
file_put_contents($arq, $ps);
$saida = (string)shell_exec('powershell -NoProfile -ExecutionPolicy Bypass -File "' . $arq . '"');
@unlink($arq);
$rel = ['ok' => true, 'diagnostico' => 'servidor-carga', 'agora' => date('Y-m-d H:i:s')];
$d = json_decode(trim($saida), true);
if (is_array($d)) $rel += $d; else $rel['resultado'] = 'não foi possível medir: ' . mb_substr(trim($saida), 0, 300);
$mem = shell_exec('powershell -NoProfile -Command "$o=Get-CimInstance Win32_OperatingSystem; \'{0} MB livres de {1} MB\' -f [int]($o.FreePhysicalMemory/1024),[int]($o.TotalVisibleMemorySize/1024)"');
$rel['memoria'] = trim((string)$mem);
// conexões e consultas longas no MySQL (só tempos e estado, sem o texto das consultas)
try {
    require_once dirname(__DIR__) . '/classes/GreenPortalDatabase.php';
    require_once dirname(__DIR__) . '/classes/MenuCatalogoService.php';
    $u = (new MenuCatalogoService(GreenPortalDatabase::env()))->universal();
    $rel['mysql_conexoes'] = (int)$u->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST")->fetchColumn();
    $rel['mysql_longas'] = $u->query("SELECT ID, DB, COMMAND, TIME, STATE FROM information_schema.PROCESSLIST WHERE COMMAND <> 'Sleep' AND TIME >= 10 ORDER BY TIME DESC LIMIT 15")->fetchAll(PDO::FETCH_ASSOC);
    $rel['mysql_transacoes_abertas'] = $u->query("SELECT trx_mysql_thread_id AS thread, trx_state AS estado, TIMESTAMPDIFF(SECOND, trx_started, NOW()) AS segundos, trx_rows_locked AS linhas_travadas FROM information_schema.INNODB_TRX ORDER BY trx_started LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $x) { $rel['mysql'] = 'falha: ' . mb_substr($x->getMessage(), 0, 200); }
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
