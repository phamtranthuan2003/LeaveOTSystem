param(
    [switch]$Install
)

$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
$envFile = Join-Path $projectRoot '.env'
$backupDirectory = Join-Path $PSScriptRoot 'Backup'
$taskName = 'LeaveOTSystem-Database-Backup'

function Get-DotEnvValue {
    param(
        [string[]]$Lines,
        [string]$Name,
        [string]$DefaultValue = ''
    )

    $pattern = '^\s*' + [regex]::Escape($Name) + '\s*=\s*(.*)$'
    foreach ($line in $Lines) {
        if ($line -match $pattern) {
            $value = $Matches[1].Trim()
            if ($value.Length -ge 2 -and
                (($value.StartsWith('"') -and $value.EndsWith('"')) -or
                ($value.StartsWith("'") -and $value.EndsWith("'")))) {
                return $value.Substring(1, $value.Length - 2)
            }

            return ($value -replace '\s+#.*$', '').Trim()
        }
    }

    return $DefaultValue
}

function Remove-ExpiredBackups {
    param([string]$Path)

    $pattern = '^database_(\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2})(?:\.sql)?$'
    $backups = @(
        foreach ($entry in Get-ChildItem -LiteralPath $Path -Force) {
            if ($entry.Name -match $pattern) {
                [pscustomobject]@{
                    Timestamp = $Matches[1]
                    Entry = $entry
                }
            }
        }
    )
    $expiredBackups = @($backups | Sort-Object Timestamp -Descending | Select-Object -Skip 3)

    foreach ($backup in $expiredBackups) {
        Remove-Item -LiteralPath $backup.Entry.FullName -Recurse -Force
    }

    return $expiredBackups.Count
}

if ($Install) {
    if (-not (Test-Path -LiteralPath $envFile -PathType Leaf)) {
        throw "Configuration file not found: $envFile"
    }

    $action = New-ScheduledTaskAction `
        -Execute 'powershell.exe' `
        -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$PSCommandPath`""
    $trigger = New-ScheduledTaskTrigger -Daily -At '00:00'
    $principal = New-ScheduledTaskPrincipal `
        -UserId "$env:USERDOMAIN\$env:USERNAME" `
        -LogonType Interactive `
        -RunLevel Limited
    $settings = New-ScheduledTaskSettingsSet `
        -StartWhenAvailable `
        -WakeToRun `
        -ExecutionTimeLimit (New-TimeSpan -Hours 1)

    Register-ScheduledTask `
        -TaskName $taskName `
        -Action $action `
        -Trigger $trigger `
        -Principal $principal `
        -Settings $settings `
        -Description 'Daily LeaveOTSystem database backup at 00:00.' `
        -Force | Out-Null

    Write-Output "Registered task '$taskName' to run daily at 00:00."
    Write-Output "Backups will be saved to: $backupDirectory"
    return
}

if (-not (Test-Path -LiteralPath $envFile -PathType Leaf)) {
    throw "Configuration file not found: $envFile"
}

$envLines = Get-Content -LiteralPath $envFile
$connection = Get-DotEnvValue -Lines $envLines -Name 'DB_CONNECTION' -DefaultValue 'sqlite'
if ($connection -notin @('mysql', 'mariadb')) {
    throw "This script supports MySQL/MariaDB; DB_CONNECTION is '$connection'."
}

$database = Get-DotEnvValue -Lines $envLines -Name 'DB_DATABASE'
$username = Get-DotEnvValue -Lines $envLines -Name 'DB_USERNAME'
$password = Get-DotEnvValue -Lines $envLines -Name 'DB_PASSWORD'
$hostName = Get-DotEnvValue -Lines $envLines -Name 'DB_HOST' -DefaultValue '127.0.0.1'
$port = Get-DotEnvValue -Lines $envLines -Name 'DB_PORT' -DefaultValue '3306'

if ([string]::IsNullOrWhiteSpace($database) -or [string]::IsNullOrWhiteSpace($username)) {
    throw 'DB_DATABASE and DB_USERNAME must be configured in .env.'
}

$xamppRoot = Split-Path -Parent (Split-Path -Parent $projectRoot)
$xamppDump = Join-Path $xamppRoot 'mysql\bin\mysqldump.exe'
if (Test-Path -LiteralPath $xamppDump -PathType Leaf) {
    $dumpExecutable = $xamppDump
}
else {
    $dumpCommand = Get-Command 'mysqldump.exe' -ErrorAction SilentlyContinue
    if ($null -eq $dumpCommand) {
        throw "mysqldump.exe not found. Checked '$xamppDump' and PATH."
    }
    $dumpExecutable = $dumpCommand.Source
}

New-Item -ItemType Directory -Path $backupDirectory -Force | Out-Null
$timestamp = Get-Date -Format 'yyyy-MM-dd_HH-mm-ss'
$backupFile = Join-Path $backupDirectory "database_$timestamp.sql"
$arguments = @(
    "--host=$hostName"
    "--port=$port"
    "--user=$username"
    '--single-transaction'
    '--routines'
    '--triggers'
    '--events'
    '--default-character-set=utf8mb4'
    "--result-file=$backupFile"
    '--databases'
    $database
)

$previousMysqlPassword = $env:MYSQL_PWD
try {
    $env:MYSQL_PWD = $password
    & $dumpExecutable @arguments
    if ($LASTEXITCODE -ne 0) {
        throw "mysqldump failed with exit code $LASTEXITCODE."
    }

    if (-not (Test-Path -LiteralPath $backupFile -PathType Leaf) -or
        (Get-Item -LiteralPath $backupFile).Length -eq 0) {
        throw 'mysqldump did not create a valid backup file.'
    }
}
catch {
    if (Test-Path -LiteralPath $backupFile) {
        Remove-Item -LiteralPath $backupFile -Force
    }
    throw
}
finally {
    $env:MYSQL_PWD = $previousMysqlPassword
}

$removedCount = Remove-ExpiredBackups -Path $backupDirectory
Write-Output "Backup completed: $backupFile"
Write-Output "Older backups removed: $removedCount (kept the 3 latest backups)"
