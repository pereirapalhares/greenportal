# Inventario somente leitura das tarefas agendadas GreenPortal.
param([string]$Destino = 'C:\temp')
$ErrorActionPreference = 'Stop'
$stamp = Get-Date -Format 'yyyyMMdd_HHmmss_fff'
$pasta = Join-Path $Destino "GreenPortal_Scheduler_$stamp"
New-Item -ItemType Directory -Path $pasta -Force | Out-Null
$tasks = @(Get-ScheduledTask | Where-Object { $_.TaskName -like 'GreenPortal-*' -or $_.TaskPath -match '^\\(GreenPortal|Greensolutions)\\' } | Sort-Object TaskPath,TaskName)
$falhas = @()
$i = 0
$inventario = @(foreach ($task in $tasks) {
    $i++
    $info = $null
    $xmlNome = '{0:D4}_{1}.xml' -f $i, ($task.TaskName -replace '[\\/:*?"<>|]', '_')
    try { $info = Get-ScheduledTaskInfo -TaskName $task.TaskName -TaskPath $task.TaskPath } catch { $falhas += "Info: $($task.TaskPath)$($task.TaskName): $_" }
    try { Export-ScheduledTask -TaskName $task.TaskName -TaskPath $task.TaskPath | Out-File (Join-Path $pasta $xmlNome) -Encoding Unicode } catch { $falhas += "XML: $($task.TaskPath)$($task.TaskName): $_"; $xmlNome = '' }
    [PSCustomObject]@{
        Nome = $task.TaskName
        Pasta = $task.TaskPath
        Estado = [string]$task.State
        Habilitada = $task.Settings.Enabled
        Descricao = $task.Description
        Usuario = $task.Principal.UserId
        Grupo = $task.Principal.GroupId
        TipoLogon = [string]$task.Principal.LogonType
        Privilegio = [string]$task.Principal.RunLevel
        Executavel = ($task.Actions.Execute -join ' | ')
        Argumentos = ($task.Actions.Arguments -join ' | ')
        DiretorioTrabalho = ($task.Actions.WorkingDirectory -join ' | ')
        Gatilhos = (($task.Triggers | ForEach-Object { $_ | Select-Object StartBoundary,EndBoundary,Enabled,DaysInterval,WeeksInterval,DaysOfWeek,Repetition | ConvertTo-Json -Depth 5 -Compress }) -join ' | ')
        UltimaExecucao = $info.LastRunTime
        ProximaExecucao = $info.NextRunTime
        UltimoResultado = $info.LastTaskResult
        ExecucoesPerdidas = $info.NumberOfMissedRuns
        Concorrencia = [string]$task.Settings.MultipleInstances
        Timeout = $task.Settings.ExecutionTimeLimit
        XML = $xmlNome
    }
})
$inventario | Export-Csv (Join-Path $pasta 'Inventario_Tarefas.csv') -NoTypeInformation -Encoding UTF8 -Delimiter ';'
$inventario | Format-List * | Out-File (Join-Path $pasta 'Inventario_Tarefas.txt') -Encoding UTF8 -Width 4096
@("Computador: $env:COMPUTERNAME", "Data: $(Get-Date -Format o)", "Total: $($tasks.Count)", "Falhas: $($falhas.Count)", $falhas) | Out-File (Join-Path $pasta 'Resumo.txt') -Encoding UTF8
$zip = "$pasta.zip"
Compress-Archive -Path (Join-Path $pasta '*') -DestinationPath $zip
Write-Host "Total de tarefas: $($tasks.Count) | Falhas: $($falhas.Count)"
Write-Host "Arquivo: $zip"
Write-Warning 'Revise argumentos, XMLs e logs para remover credenciais ou tokens antes de compartilhar.'
if ($falhas.Count -gt 0) { Write-Warning 'Consulte Resumo.txt para detalhes das falhas.' }
