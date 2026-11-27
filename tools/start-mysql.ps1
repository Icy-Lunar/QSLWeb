$ErrorActionPreference = 'Stop'

$qslRoot = Split-Path -Parent $PSScriptRoot
$qslMysqlBase = if ($env:MYSQL_HOME) { $env:MYSQL_HOME } else { '' }
$qslMysqld = if ($qslMysqlBase) { Join-Path $qslMysqlBase 'bin\mysqld.exe' } else { (Get-Command mysqld -ErrorAction Stop).Source }
$qslMysqlAdmin = if ($qslMysqlBase) { Join-Path $qslMysqlBase 'bin\mysqladmin.exe' } else { (Get-Command mysqladmin -ErrorAction Stop).Source }
$qslConfig = if ($env:MYSQL_CONFIG_FILE) { $env:MYSQL_CONFIG_FILE } else { Join-Path $qslRoot 'database\mysql-local.ini' }

if (-not (Test-Path -LiteralPath $qslMysqld)) {
    throw 'mysqld was not found. Set MYSQL_HOME or add MySQL bin to PATH.'
}
if (-not (Test-Path -LiteralPath $qslConfig)) {
    throw "Local MySQL config is missing: $qslConfig. Copy database/mysql-local.ini.example and edit it first."
}

$qslRunning = Get-Process mysqld -ErrorAction SilentlyContinue | Where-Object { $_.Path -eq $qslMysqld }
if ($qslRunning) {
    Write-Output 'QSL MySQL is already running.'
    exit 0
}

Start-Process -FilePath $qslMysqld -ArgumentList "`"--defaults-file=$qslConfig`"" -WindowStyle Hidden | Out-Null
$qslSettings = @{}
Get-Content -LiteralPath (Join-Path $qslRoot '.env') | ForEach-Object {
    if ($_ -match '^([A-Za-z_][A-Za-z0-9_]*)=(.*)$') {
        $qslName = $matches[1]
        $qslValue = $matches[2].Trim().Trim('"').Trim("'")
        $qslSettings[$qslName] = $qslValue
    }
}
$env:MYSQL_PWD = $qslSettings['DB_PASSWORD']
$qslDbHost = if ($qslSettings['DB_HOST']) { $qslSettings['DB_HOST'] } else { '127.0.0.1' }
$qslDbPort = if ($qslSettings['DB_PORT']) { $qslSettings['DB_PORT'] } else { '3306' }
$qslDbUser = if ($qslSettings['DB_USER']) { $qslSettings['DB_USER'] } else { 'qsl_user' }
try {
    for ($qslAttempt = 0; $qslAttempt -lt 30; $qslAttempt++) {
        & $qslMysqlAdmin --protocol=TCP -h $qslDbHost -P $qslDbPort -u $qslDbUser ping 2>$null | Out-Null
        if ($LASTEXITCODE -eq 0) {
            Write-Output 'QSL MySQL started on 127.0.0.1:3306.'
            exit 0
        }
        Start-Sleep -Milliseconds 500
    }
} finally {
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
}

throw 'QSL MySQL did not become ready.'

