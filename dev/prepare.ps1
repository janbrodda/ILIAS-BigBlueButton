param(
    [string]$Project = 'ilias-bbb-10',
    [string]$Image = 'srsolutions/ilias:10-php8.3-apache@sha256:7614967f38970db4bc3fb89847b924c2b12951199c584c821e0000e2c171bf96',
    [int]$Port = 8130,
    [ValidateSet(9,10,11)][int]$Major = 10,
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
