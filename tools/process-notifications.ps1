$ErrorActionPreference = 'Stop'

$qslRoot = Split-Path -Parent $PSScriptRoot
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

$qslPhp = if ($env:PHP_BINARY) { $env:PHP_BINARY } else { (Get-Command php -ErrorAction Stop).Source }
if (-not (Test-Path -LiteralPath $qslPhp)) {
    throw 'PHP was not found. Set PHP_BINARY or add PHP to PATH.'
}

& $qslPhp (Join-Path $qslRoot 'app\console-notifications.php')
exit $LASTEXITCODE
