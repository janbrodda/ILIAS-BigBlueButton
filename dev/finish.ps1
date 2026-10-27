param([string]$Project = 'ilias-bbb-11', [ValidateSet(9,10,11)][int]$Major = 11)
$ErrorActionPreference = 'Stop'
if (!$Project.StartsWith('ilias-bbb-')) { throw 'Isolated projects only' }
$container = "$Project-ilias-1"
function Invoke-Lab {
    $ErrorActionPreference = 'Continue' # Native stderr may contain non-fatal core notices.
    & docker exec @args
    if ($LASTEXITCODE -ne 0) { throw "Lab command failed: $args" }
}
Invoke-Lab $container composer --no-plugins --no-scripts dump-autoload --no-dev --quiet
$setup = if ($Major -eq 9) { 'setup/setup.php' } else { 'cli/setup.php' }
Invoke-Lab $container php $setup build -y
$flag = if ($Major -eq 9) { '--plugin' } else { '--legacy-plugin' }
Invoke-Lab --user www-data $container php $setup install -y $flag BigBlueButton /tmp/install.json
Invoke-Lab -d --user www-data $container php -S 127.0.0.1:9009 /bbb-tests/bbb-api.php
