param(
    [Parameter(Mandatory)][string]$Backup,
    [Parameter(Mandatory)][string]$Project,
    [Parameter(Mandatory)][string]$Image,
    [Parameter(Mandatory)][int]$Port,
    [ValidateSet(9,10,11)][int]$Major = 10
)
$ErrorActionPreference = 'Stop'
if (!$Project.StartsWith('ilias-bbb-')) { throw 'Isolated projects only' }
function Run {
    $ErrorActionPreference = 'Continue'
    & docker @args
    if ($LASTEXITCODE -ne 0) { throw "Restore command failed: $args" }
}
# Restore only into entirely new resources, never overwrite an existing lab.
$existing = & docker volume ls --format '{{.Name}}'
if ($existing -contains "${Project}_database") { throw 'Target volumes already exist; select a new project name' }
foreach ($item in (Get-Content "$Backup/checksums.json" -Raw | ConvertFrom-Json)) {
    if ((Get-FileHash (Join-Path $Backup $item.File)).Hash -ne $item.Hash) { throw "Backup checksum mismatch: $($item.File)" }
}
$env:BBB_IMAGE = $Image
$env:BBB_PORT = "$Port"
$env:BBB_AUTO_SETUP = '0'
$env:BBB_DATA_PATH = if ($Major -eq 9) { '/var/www/html/data' } else { '/var/www/html/public/data' }
$env:BBB_PLUGIN_PATH = '/var/www/html/' + $(if ($Major -eq 9) { '' } else { 'public/' }) + 'Customizing/global/plugins/Services/Repository/RepositoryObject/BigBlueButton'
Run compose -p $Project -f (Join-Path $PSScriptRoot 'compose.yaml') up -d
$app = "$Project-ilias-1"
$db = "$Project-mysql-1"
Run stop $app
foreach ($volume in @('webdata','iliasdata','plugin')) {
    $helper = "$Project-restore-$volume"
    Run create --name $helper --mount "type=volume,src=${Project}_$volume,dst=/target" --entrypoint sh alpine:3.22@sha256:2e0b81d60597f449baa56dc25d355367869d2dca4cd57e866f1e2b52af3eb55f -c 'tar -xf /archive.tar -C /target'
    Run cp "$Backup/$volume.tar" "${helper}:/archive.tar"
    Run start -a $helper
    Run rm $helper
}
Run cp "$Backup/database.sql" "${db}:/tmp/bbb-restore.sql"
Run exec $db sh -c 'mariadb -uroot -plocal-bbb-root-only ilias < /tmp/bbb-restore.sql'
Run start $app
Run exec --user root $app mkdir -p /bbb-tests
Run cp (Join-Path $PSScriptRoot 'tests/.') "${app}:/bbb-tests/"
Write-Output 'Restored into new lab. For an upgrade replace plugin source, rebuild, then run core and plugin setup update. For rollback rebuild the original core without changing plugin source.'
