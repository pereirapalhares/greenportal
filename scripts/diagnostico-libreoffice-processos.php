<?php
declare(strict_types=1);

/*
 * Diagnóstico (30/12/2026, lg1113) — só leitura: processos do LibreOffice e do PHP que estão rodando no servidor.
 * Motivo: desde ~17:55 a conversão de arquivos (visualizador) e o preparo de PDFs ficaram lentos (preparo de 2 páginas em
 * 676 s; "o LibreOffice não respondeu" ao converter VIP Latas Ago 18.xlsx). Lista soffice/python/php com início e memória.
 * Não encerra nada. Uso: php scripts\diagnostico-libreoffice-processos.php
 */
$rel = ['ok' => true, 'diagnostico' => 'libreoffice-processos', 'agora' => date('Y-m-d H:i:s'), 'processos' => []];
$cmd = 'powershell -NoProfile -Command "Get-CimInstance Win32_Process | Where-Object { $_.Name -match \'^(soffice|python|php|ODAFileConverter|tesseract|pdftoppm|gs)\' } | '
     . 'Select-Object ProcessId,ParentProcessId,Name,@{n=\'Inicio\';e={$_.CreationDate.ToString(\'yyyy-MM-dd HH:mm:ss\')}},@{n=\'MemMB\';e={[int]($_.WorkingSetSize/1MB)}},@{n=\'CpuS\';e={[int](($_.KernelModeTime+$_.UserModeTime)/10000000)}},@{n=\'Cmd\';e={ if ($_.CommandLine) { $_.CommandLine.Substring(0,[Math]::Min(220,$_.CommandLine.Length)) } else { \'\' } }} | ConvertTo-Json -Compress"';
$saida = shell_exec($cmd);
$lista = json_decode((string)$saida, true);
if (is_array($lista)) {
    if (isset($lista['ProcessId'])) $lista = [$lista];
    foreach ($lista as $p) {
        $c = (string)($p['Cmd'] ?? '');
        $c = preg_replace('/(pass|senha|token|key)\S*/i', '$1=***', $c);   // nada de segredo no relatório
        $rel['processos'][] = ['pid' => $p['ProcessId'], 'pai' => $p['ParentProcessId'], 'nome' => $p['Name'], 'inicio' => $p['Inicio'], 'mem_mb' => $p['MemMB'], 'cpu_s' => $p['CpuS'], 'cmd' => $c];
    }
    usort($rel['processos'], static fn($a, $b) => strcmp((string)$a['inicio'], (string)$b['inicio']));
} else { $rel['processos'] = 'não foi possível listar: ' . mb_substr(trim((string)$saida), 0, 300); }
$mem = shell_exec('powershell -NoProfile -Command "$o=Get-CimInstance Win32_OperatingSystem; \'{0} MB livres de {1} MB\' -f [int]($o.FreePhysicalMemory/1024),[int]($o.TotalVisibleMemorySize/1024)"');
$rel['memoria'] = trim((string)$mem);
$cpu = shell_exec('powershell -NoProfile -Command "(Get-CimInstance Win32_Processor | Measure-Object -Property LoadPercentage -Average).Average"');
$rel['cpu_percentual'] = trim((string)$cpu);
echo json_encode($rel, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
