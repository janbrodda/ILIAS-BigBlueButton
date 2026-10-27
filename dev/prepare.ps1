param(
    [string]$Project = 'ilias-bbb-11',
    [string]$Image = 'srsolutions/ilias:11-php8.4-apache@sha256:6217f7933210ce6b2c581974292e7c0c78de6ccb2c53ef3d4d655c46816def9d',
    [int]$Port = 8131,
    [ValidateSet(9,10,11)][int]$Major = 11,
    [string]$SourceRef = ''
)
$ErrorActionPreference = 'Stop'
if (!$Project.StartsWith('ilias-bbb-')) { throw 'Only isolated ilias-bbb-* projects allowed' }
$env:BBB_IMAGE = $Image
$env:BBB_PORT = "$Port"
$env:BBB_INSTALL_ARGUMENTS = if ($Major -eq 9) { '--no-plugins' } else { '--no-legacy-plugins' }
$env:BBB_DATA_PATH = if ($Major -eq 9) { '/var/www/html/data' } else { '/var/www/html/public/data' }
$env:BBB_PLUGIN_PATH = '/var/www/html/' + $(if ($Major -eq 9) { '' } else { 'public/' }) + 'Customizing/global/plugins/Services/Repository/RepositoryObject/BigBlueButton'
$compose = Join-Path $PSScriptRoot 'compose.yaml'
function Invoke-Compose {
    $ErrorActionPreference = 'Continue'
    & docker compose -p $Project -f $compose @args
    if ($LASTEXITCODE -ne 0) { throw "Compose failed: $args" }
}
Invoke-Compose up -d
$container = & docker compose -p $Project -f $compose ps -q ilias
if ($LASTEXITCODE -ne 0 -or !$container) { throw 'No test container' }
$archive = Join-Path $env:TEMP ('bbb-source-' + [guid]::NewGuid() + '.tar')
if ($SourceRef) {
    & git -C (Split-Path $PSScriptRoot) archive --format=tar --output=$archive $SourceRef
} else {
    & tar -cf $archive --exclude=.git --exclude=dev --exclude=docs -C (Split-Path $PSScriptRoot) .
}
if ($LASTEXITCODE -ne 0) { throw 'Source archive failed' }
& docker cp $archive "${container}:/tmp/bbb-source.tar"
if ($LASTEXITCODE -ne 0) { throw 'Source copy failed' }
Invoke-Compose exec -T --user root ilias tar -xf /tmp/bbb-source.tar -C $env:BBB_PLUGIN_PATH
Invoke-Compose exec -T --user root ilias chown -R www-data:www-data $env:BBB_PLUGIN_PATH
Invoke-Compose exec -T --user root ilias mkdir -p /bbb-tests
& docker cp (Join-Path $PSScriptRoot 'tests/.') "${container}:/bbb-tests/"
if ($LASTEXITCODE -ne 0) { throw 'Test copy failed' }
Write-Output 'Source copied. Wait for initial setup before running build/update and tests. No volumes removed.'
