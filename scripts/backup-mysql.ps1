param([string]$Destination = (Join-Path $HOME 'EduVectorBackups'))
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..')
New-Item -ItemType Directory -Force -Path $Destination | Out-Null
$Destination = (Resolve-Path $Destination).Path
$tag = (Get-Date -Format 'yyyyMMdd-HHmmss') + '-' + [guid]::NewGuid().ToString('N').Substring(0,8)
$remote = "/tmp/eduvector-$tag.sql"
$script = "/tmp/eduvector-$tag.sh"
$local = Join-Path $Destination "eduvector-$tag.sql"
try {
    docker compose cp scripts/backup-mysql.sh "db:$script"
    if ($LASTEXITCODE -ne 0) { throw 'Copy backup script failed' }
    docker compose exec -T db sh $script $remote
    if ($LASTEXITCODE -ne 0) { throw 'mysqldump failed' }
    docker compose cp "db:$remote" $local
    if ($LASTEXITCODE -ne 0 -or !(Test-Path $local) -or (Get-Item $local).Length -eq 0) { throw 'Backup copy failed' }
    Get-FileHash -Algorithm SHA256 $local
} catch {
    if (Test-Path $local) { Remove-Item -LiteralPath $local -Force }
    throw
} finally {
    docker compose exec -T db rm -f $remote $script
}
