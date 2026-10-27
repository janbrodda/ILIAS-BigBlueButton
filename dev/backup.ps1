param([Parameter(Mandatory)][string]$Project, [ValidateSet(9,10,11)][int]$Major = 10)
$ErrorActionPreference = 'Stop'
if (!$Project.StartsWith('ilias-bbb-')) { throw 'Isolated projects only' }
$destination = Join-Path $PSScriptRoot ('runtime/backups/' + $Project + '-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory $destination | Out-Null
function Run {
    $ErrorActionPreference = 'Continue'
    & docker @args
    if ($LASTEXITCODE -ne 0) { throw "Backup command failed: $args" }
}
$app = "$Project-ilias-1"
$db = "$Project-mysql-1"
Run stop $app
try {
    # With the app stopped there are no application writers in this dedicated DB.
    Run exec $db sh -c 'mariadb-dump -uroot -plocal-bbb-root-only --single-transaction --routines --events --triggers --hex-blob ilias > /tmp/bbb-backup.sql'
    Run cp "${db}:/tmp/bbb-backup.sql" "$destination/database.sql"
    Run exec $db sh -c 'mariadb-dump -uroot -plocal-bbb-root-only --no-create-info --skip-comments --compact --skip-extended-insert --skip-add-locks --order-by-primary ilias rep_robj_xbbb_data rep_robj_xbbb_conf > /tmp/bbb-logical.sql'
    Run cp "${db}:/tmp/bbb-logical.sql" "$destination/plugin-logical.sql"
    foreach ($volume in @('webdata','iliasdata','plugin')) {
        $helper = "$Project-backup-$volume"
        Run create --name $helper --mount "type=volume,src=${Project}_$volume,dst=/source,readonly" --entrypoint sh alpine:3.22@sha256:2e0b81d60597f449baa56dc25d355367869d2dca4cd57e866f1e2b52af3eb55f -c 'tar -cf /archive.tar -C /source .; cd /source; find . -type f ! -name client.ini.php ! -name ilias.log -exec sha256sum {} + | sort > /files.sha256'
        Run start -a $helper
        Run cp "${helper}:/archive.tar" "$destination/$volume.tar"
        Run cp "${helper}:/files.sha256" "$destination/$volume.sha256"
        Run rm $helper
    }
    $metadata = @{project=$Project; major=$Major; date=(Get-Date -Format o); hostRepositoryCommit=(& git rev-parse HEAD); image=(& docker inspect $app --format '{{.Config.Image}}')}
    $metadata | ConvertTo-Json | Set-Content "$destination/metadata.json" -Encoding UTF8
    Get-ChildItem $destination -File | Get-FileHash -Algorithm SHA256 | Select-Object Hash,@{n='File';e={Split-Path $_.Path -Leaf}} | ConvertTo-Json | Set-Content "$destination/checksums.json" -Encoding UTF8
} finally {
    Run start $app
}
Write-Output "BACKUP=$destination"
