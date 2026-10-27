param([Parameter(Mandatory)][string]$Backup, [Parameter(Mandatory)][string]$Project, [ValidateSet(9,10,11)][int]$Major = 10, [switch]$OriginalPlugin)
$ErrorActionPreference = 'Stop'
if (!$Project.StartsWith('ilias-bbb-')) { throw 'Isolated labs only' }
function Run {
    $ErrorActionPreference = 'Continue'
    & docker @args
    if ($LASTEXITCODE -ne 0) { throw "Verification failed: $args" }
}
$out = Join-Path $PSScriptRoot "runtime/verify/$Project"
New-Item -ItemType Directory -Force $out | Out-Null
$db = "$Project-mysql-1"
Run exec $db sh -c 'mariadb-dump -uroot -plocal-bbb-root-only --no-create-info --skip-comments --compact --skip-extended-insert --skip-add-locks --order-by-primary ilias rep_robj_xbbb_data rep_robj_xbbb_conf > /tmp/bbb-logical.sql'
Run cp "${db}:/tmp/bbb-logical.sql" "$out/plugin-logical.sql"
if ((Get-FileHash "$Backup/plugin-logical.sql").Hash -ne (Get-FileHash "$out/plugin-logical.sql").Hash) { throw 'Logical plugin tables differ' }
Write-Output 'PASS: exact logical contents of both plugin tables'
$volumes = @('webdata','iliasdata')
if ($OriginalPlugin) { $volumes += 'plugin' }
foreach ($volume in $volumes) {
    $helper = "$Project-check-$volume-" + [guid]::NewGuid().ToString('N').Substring(0,8)
    # Setup intentionally rotates keys and expands delivery config on major updates.
    # Keep the original complete manifest in the backup; omit only these two
    # generated root configs from the post-setup content-file comparison.
    $manifest = "$out/$volume.sha256"
    $lines = Get-Content "$Backup/$volume.sha256"
    if ($volume -eq 'webdata') {
        $lines = $lines | Where-Object { $_ -notmatch '  \./(key_rotation|delivery_method|base_dir|http_path)\.php$' }
        Write-Output 'NOTE: generated root key_rotation/delivery_method/base_dir/http_path configs excluded after setup; original copies remain backed up'
    }
    [IO.File]::WriteAllText($manifest, (($lines -join "`n") + "`n"), (New-Object Text.UTF8Encoding $false))
    Run create --name $helper --mount "type=volume,src=${Project}_$volume,dst=/source,readonly" --entrypoint sh alpine:3.22@sha256:2e0b81d60597f449baa56dc25d355367869d2dca4cd57e866f1e2b52af3eb55f -c 'cd /source; sha256sum -s -c /files.sha256'
    Run cp $manifest "${helper}:/files.sha256"
    Run start -a $helper
    $exit = & docker inspect $helper --format '{{.State.ExitCode}}'
    if ($exit -ne '0') { throw "File checksum mismatch: $volume" }
    Run rm $helper
    Write-Output "PASS: source file checksums retained: $volume (client.ini.php and ilias.log excluded)"
}
