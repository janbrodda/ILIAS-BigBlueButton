param([Parameter(Mandatory)][string]$Project, [ValidateSet(9,10,11)][int]$Major = 11)
$ErrorActionPreference = 'Stop'
if (!$Project.StartsWith('ilias-bbb-')) { throw 'Isolated labs only' }
$app = "$Project-ilias-1"
function Run {
    $ErrorActionPreference = 'Continue' # Judge native commands by their exit status.
    & docker exec @args
    if ($LASTEXITCODE -ne 0) { throw "Update failed: $args" }
}
$setup = if ($Major -eq 9) { 'setup/setup.php' } else { 'cli/setup.php' }
Run $app composer --no-plugins --no-scripts dump-autoload --no-dev --quiet
Run $app php $setup build -y
$skip = if ($Major -eq 9) { '--no-plugins' } else { '--no-legacy-plugins' }
Run --user www-data $app php $setup update -y $skip
$flag = if ($Major -eq 9) { '--plugin' } else { '--legacy-plugin' }
Run --user www-data $app php $setup update -y $flag BigBlueButton
