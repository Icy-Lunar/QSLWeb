$ErrorActionPreference = 'Stop'

$qslRoot = Split-Path -Parent $PSScriptRoot
$qslMysqlBase = if ($env:MYSQL_HOME) { $env:MYSQL_HOME } else { '' }
$qslMysqlAdmin = if ($qslMysqlBase) { Join-Path $qslMysqlBase 'bin\mysqladmin.exe' } else { (Get-Command mysqladmin -ErrorAction Stop).Source }
$qslSettings = @{}

Get-Content -LiteralPath (Join-Path $qslRoot '.env') | ForEach-Object {
    if ($_ -match '^([A-Za-z_][A-Za-z0-9_]*)=(.*)$') {
        $qslName = $matches[1]
        $qslValue = $matches[2].Trim()
        if (($qslValue.StartsWith('"') -and $qslValue.EndsWith('"')) -or ($qslValue.StartsWith("'") -and $qslValue.EndsWith("'"))) {
            $qslValue = $qslValue.Substring(1, $qslValue.Length - 2)
        }
        $qslSettings[$qslName] = $qslValue
    }
}

$env:MYSQL_PWD = $qslSettings['DB_ROOT_PASSWORD']
$qslDbHost = if ($qslSettings['DB_HOST']) { $qslSettings['DB_HOST'] } else { '127.0.0.1' }
$qslDbPort = if ($qslSettings['DB_PORT']) { $qslSettings['DB_PORT'] } else { '3306' }
try {
    & $qslMysqlAdmin --protocol=TCP -h $qslDbHost -P $qslDbPort -u root shutdown
} finally {
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
}

if ($LASTEXITCODE -ne 0) {
    throw 'QSL MySQL could not be stopped cleanly.'
}
Write-Output 'QSL MySQL stopped cleanly.'
