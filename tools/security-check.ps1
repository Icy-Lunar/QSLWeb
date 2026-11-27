$ErrorActionPreference = 'Stop'

$qslRoot = Split-Path -Parent $PSScriptRoot
$qslFailures = [System.Collections.Generic.List[string]]::new()

function Add-QslCheck {
    param([string]$Name, [bool]$Passed, [string]$Detail)
    $status = if ($Passed) { 'PASS' } else { 'FAIL' }
    Write-Output "[$status] $Name - $Detail"
    if (-not $Passed) {
        $qslFailures.Add($Name)
    }
}

$qslPhp = if ($env:PHP_BINARY) { $env:PHP_BINARY } else { (Get-Command php -ErrorAction SilentlyContinue).Source }
if ($qslPhp -and (Test-Path -LiteralPath $qslPhp)) {
    $qslPhpVersion = (& $qslPhp -r 'echo PHP_VERSION;').Trim()
    Add-QslCheck 'PHP security baseline' ([version]$qslPhpVersion -ge [version]'8.6.0') "PHP $qslPhpVersion"
} else {
    Add-QslCheck 'PHP security baseline' $false 'local PHP runtime was not found'
}

$qslMysql = if ($env:MYSQL_HOME) { Join-Path $env:MYSQL_HOME 'bin\mysql.exe' } else { (Get-Command mysql -ErrorAction SilentlyContinue).Source }
if ($qslMysql -and (Test-Path -LiteralPath $qslMysql)) {
    $qslMysqlVersionText = & $qslMysql --version
    $qslMysqlMatch = [regex]::Match($qslMysqlVersionText, 'Ver\s+([0-9.]+)')
    $qslMysqlVersion = if ($qslMysqlMatch.Success) { [version]$qslMysqlMatch.Groups[1].Value } else { [version]'0.0' }
    Add-QslCheck 'MySQL security baseline' ($qslMysqlVersion -ge [version]'8.4.13') "MySQL $qslMysqlVersion"
} else {
    Add-QslCheck 'MySQL security baseline' $false 'local MySQL runtime was not found'
}

$qslSensitivePaths = @('/.env', '/.env.bak', '/%2eenv', '/.git/config', '/config/config.php', '/database/schema.sql', '/storage/app.key')
foreach ($qslBaseUrl in @('http://127.0.0.1:3000', 'http://127.0.0.1:8080')) {
    foreach ($qslPath in $qslSensitivePaths) {
        try {
            $qslResponse = Invoke-WebRequest -Uri ($qslBaseUrl + $qslPath) -UseBasicParsing -SkipHttpErrorCheck -TimeoutSec 3
            $qslBlocked = $qslResponse.StatusCode -in @(403, 404)
            Add-QslCheck "$qslBaseUrl$qslPath" $qslBlocked "HTTP $($qslResponse.StatusCode)"
        } catch {
            Add-QslCheck "$qslBaseUrl$qslPath" $false 'preview endpoint was unavailable'
        }
    }
}

try {
    $qslHome = Invoke-WebRequest -Uri 'http://127.0.0.1:3000/' -UseBasicParsing -TimeoutSec 3
    $qslHeaderChecks = @(
        $qslHome.Headers['X-Content-Type-Options'] -eq 'nosniff',
        $qslHome.Headers['X-Frame-Options'] -eq 'DENY',
        $qslHome.Headers['Referrer-Policy'] -eq 'strict-origin-when-cross-origin'
    )
    Add-QslCheck 'HTTP security headers' ($qslHeaderChecks -notcontains $false) 'nosniff, frame denial and referrer policy'
} catch {
    Add-QslCheck 'HTTP security headers' $false 'homepage was unavailable'
}

try {
    $qslBadHost = Invoke-WebRequest -Uri 'http://127.0.0.1:3000/' -Headers @{ Host = 'invalid.example' } -UseBasicParsing -SkipHttpErrorCheck -TimeoutSec 3
    $qslTrace = Invoke-WebRequest -Uri 'http://127.0.0.1:3000/' -Method Trace -UseBasicParsing -SkipHttpErrorCheck -TimeoutSec 3
    Add-QslCheck 'Host header filtering' ($qslBadHost.StatusCode -eq 400) "HTTP $($qslBadHost.StatusCode)"
    Add-QslCheck 'HTTP method filtering' ($qslTrace.StatusCode -eq 405) "TRACE returned HTTP $($qslTrace.StatusCode)"
} catch {
    Add-QslCheck 'Host header filtering' $false 'preview endpoint was unavailable'
    Add-QslCheck 'HTTP method filtering' $false 'preview endpoint was unavailable'
}

$qslListener = Get-NetTCPConnection -State Listen -LocalPort 3306 -ErrorAction SilentlyContinue
$qslLoopbackOnly = $qslListener -and @($qslListener | Where-Object { $_.LocalAddress -notin @('127.0.0.1', '::1') }).Count -eq 0
Add-QslCheck 'MySQL network exposure' $qslLoopbackOnly 'port 3306 listens on loopback only'

foreach ($qslSecretPath in @((Join-Path $qslRoot '.env'), (Join-Path $qslRoot 'storage\app.key'))) {
    if (Test-Path -LiteralPath $qslSecretPath) {
        $qslAcl = Get-Acl -LiteralPath $qslSecretPath
        $qslBroadAccess = @($qslAcl.Access | Where-Object {
            $_.IdentityReference.Value -match '(?:^|\\)(?:Everyone|Users|Authenticated Users)$'
        }).Count -gt 0
        Add-QslCheck "Secret ACL: $([IO.Path]::GetFileName($qslSecretPath))" ($qslAcl.AreAccessRulesProtected -and -not $qslBroadAccess) 'inheritance disabled and no broad user group access'
    }
}

$qslSettings = @{}
Get-Content -LiteralPath (Join-Path $qslRoot '.env') | ForEach-Object {
    if ($_ -match '^([A-Za-z_][A-Za-z0-9_]*)=(.*)$') {
        $qslValue = $matches[2].Trim()
        if (($qslValue.StartsWith('"') -and $qslValue.EndsWith('"')) -or ($qslValue.StartsWith("'") -and $qslValue.EndsWith("'"))) {
            $qslValue = $qslValue.Substring(1, $qslValue.Length - 2)
        }
        $qslSettings[$matches[1]] = $qslValue
    }
}

if ($qslSettings['DB_PASSWORD'] -and $qslSettings['DB_USER'] -and (Test-Path -LiteralPath $qslMysql)) {
    $env:MYSQL_PWD = $qslSettings['DB_PASSWORD']
    try {
        $qslGrants = (& $qslMysql --protocol=TCP -h 127.0.0.1 --get-server-public-key -N -B -u $qslSettings['DB_USER'] -e 'SHOW GRANTS FOR CURRENT_USER;') -join "`n"
        $qslLeastPrivilege = $qslGrants -match 'SELECT, INSERT, UPDATE' -and $qslGrants -notmatch '\b(?:ALL PRIVILEGES|DELETE|ALTER|DROP|FILE|GRANT OPTION)\b'
        Add-QslCheck 'Database least privilege' $qslLeastPrivilege 'application account is limited to SELECT, INSERT and UPDATE'
    } finally {
        Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    }
} else {
    Add-QslCheck 'Database least privilege' $false 'database credentials or client were unavailable'
}

Push-Location $qslRoot
try {
    $qslComposeJson = docker compose config --format json 2>$null | Out-String
    $qslCompose = if ($LASTEXITCODE -eq 0) { $qslComposeJson | ConvertFrom-Json -AsHashtable } else { @{} }
    $qslWebService = $qslCompose['services']['web']
    $qslWebEnvironment = $qslWebService['environment']
    $qslComposeSafe = (
        $qslCompose.Count -gt 0 -and
        -not $qslWebEnvironment.ContainsKey('DB_ROOT_PASSWORD') -and
        -not $qslWebService.ContainsKey('volumes')
    )
    Add-QslCheck 'Docker Compose isolation' $qslComposeSafe 'root password excluded from web and project bind mount removed'
} finally {
    Pop-Location
}

if ($qslFailures.Count -gt 0) {
    Write-Error ("Security checks failed: " + ($qslFailures -join ', '))
    exit 1
}

Write-Output 'All local security checks passed.'
