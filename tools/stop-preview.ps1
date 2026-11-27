$ErrorActionPreference = 'Stop'

$qslNodeProcesses = Get-CimInstance Win32_Process -Filter "Name='node.exe'" | Where-Object { $_.CommandLine -match 'tools[/\\]live-preview\.mjs 3000 8080' }
foreach ($qslProcess in $qslNodeProcesses) {
    Stop-Process -Id $qslProcess.ProcessId -Force
}

$qslPhpProcesses = Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object { $_.CommandLine -match '-S 127\.0\.0\.1:8080' }
foreach ($qslProcess in $qslPhpProcesses) {
    Stop-Process -Id $qslProcess.ProcessId -Force
}

Write-Output 'Live preview processes stopped. MySQL remains running.'

