$ErrorActionPreference = 'Stop'

$qslRoot = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $qslRoot

& (Join-Path $PSScriptRoot 'start-mysql.ps1')

Get-Content -LiteralPath (Join-Path $qslRoot '.env') | ForEach-Object {
    if ($_ -match '^([A-Za-z_][A-Za-z0-9_]*)=(.*)$') {
        $qslName = $matches[1]
        $qslValue = $matches[2].Trim()
        if (($qslValue.StartsWith('"') -and $qslValue.EndsWith('"')) -or ($qslValue.StartsWith("'") -and $qslValue.EndsWith("'"))) {
            $qslValue = $qslValue.Substring(1, $qslValue.Length - 2)
        }
        [Environment]::SetEnvironmentVariable($qslName, $qslValue, 'Process')
    }
}
$env:APP_URL = 'http://127.0.0.1:3000'

$qslPhp = if ($env:PHP_BINARY) { $env:PHP_BINARY } else { (Get-Command php -ErrorAction Stop).Source }
if (-not (Test-Path -LiteralPath $qslPhp)) {
    throw 'PHP was not found. Set PHP_BINARY or add PHP to PATH.'
}
$qslModules = & $qslPhp -m
foreach ($qslModule in @('pdo_mysql', 'mbstring', 'openssl')) {
    if ($qslModules -notcontains $qslModule) {
        throw "Required PHP extension is not enabled: $qslModule"
    }
}

$qslPhpRunning = Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object { $_.CommandLine -match '-S 127\.0\.0\.1:8080' }
if (-not $qslPhpRunning) {
    $qslRouter = Join-Path $qslRoot 'tools\preview-router.php'
    $qslErrorLog = Join-Path $qslRoot 'storage\php-error.log'
    $qslArguments = @('-d', 'display_errors=0', '-d', 'log_errors=1', '-d', "`"error_log=$qslErrorLog`"", '-d', 'expose_php=0', '-S', '127.0.0.1:8080', "`"$qslRouter`"")
    Start-Process -FilePath $qslPhp -ArgumentList $qslArguments -WorkingDirectory $qslRoot -WindowStyle Hidden | Out-Null
}

$qslNodeRunning = Get-CimInstance Win32_Process -Filter "Name='node.exe'" | Where-Object { $_.CommandLine -match 'tools[/\\]live-preview\.mjs 3000 8080' }
if (-not $qslNodeRunning) {
    $qslNode = (Get-Command node -ErrorAction Stop).Source
    Start-Process -FilePath $qslNode -ArgumentList 'tools/live-preview.mjs 3000 8080' -WorkingDirectory $qslRoot -WindowStyle Hidden | Out-Null
}

for ($qslAttempt = 0; $qslAttempt -lt 30; $qslAttempt++) {
    try {
        $qslResponse = Invoke-WebRequest -Uri 'http://127.0.0.1:3000/' -UseBasicParsing -TimeoutSec 2
        if ($qslResponse.StatusCode -eq 200) {
            Write-Output 'Live preview: http://127.0.0.1:3000/'
            Write-Output 'Admin panel:  http://127.0.0.1:3000/admin/'
            exit 0
        }
    } catch {
        Start-Sleep -Milliseconds 500
    }
}

throw 'The live preview did not become ready.'

