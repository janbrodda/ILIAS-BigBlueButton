<?php
declare(strict_types=1);
if (getenv('ILIAS_CLIENT_NAME') !== 'bbbdev') { throw new RuntimeException('Isolated lab only'); }
chdir('/var/www/html');
require is_file('vendor/composer/vendor/autoload.php') ? 'vendor/composer/vendor/autoload.php' : 'libs/composer/vendor/autoload.php';
$startup = class_exists(\ILIAS\Cron\CLI\StartUp::class)
    ? new \ILIAS\Cron\CLI\StartUp('bbbdev', 'root') : new ilCronStartUp('bbbdev', 'root');
$startup->authenticate();
set_exception_handler(static function (Throwable $e): void { fwrite(STDERR, (string)$e); exit(1); });
global $DIC;
$db = $DIC->database();
$set = $db->query("SELECT r.ref_id FROM object_reference r JOIN object_data o ON o.obj_id=r.obj_id WHERE o.type='xbbb' AND o.title LIKE 'BBB upgrade fixture%'");
$count = 0;
while ($row = $db->fetchAssoc($set)) {
    $obj = new ilObjBigBlueButton((int)$row['ref_id']);
    if ($obj->getSequence() !== 4 || $obj->getMeetingDuration() !== 37 || $obj->getMaxParticipants() !== 13 || $obj->getWelcomeText() !== 'Upgrade welcome äöü' || $obj->getDialNumber() !== '+49 555 987' || $obj->getPresentationUrl() !== 'https://example.invalid/upgrade.pdf') {
        throw new RuntimeException('Upgraded fixture differs');
    }
    if ($obj->getOnline() !== str_contains($obj->getTitle(), 'online')) { throw new RuntimeException('Online state differs'); }
    if ($obj->getSvrSalt() !== 'synthetic-salt' || !$obj->isGuestLinkAllowed() || !$obj->isDownloadAllowed()) { throw new RuntimeException('Flags/config differ'); }
    if (in_array('--edit', $argv, true)) {
        $obj->setWelcomeText('Edited after upgrade äöü');
        $obj->update();
        $read = new ilObjBigBlueButton($obj->getRefId());
        if ($read->getWelcomeText() !== 'Edited after upgrade äöü') { throw new RuntimeException('Edit failed'); }
        // Restore fixture for the next independent upgrade step.
        $obj->setWelcomeText('Upgrade welcome äöü');
        $obj->update();
    }
    ++$count;
}
if ($count !== 2) { throw new RuntimeException('Expected both representative source fixtures'); }
echo 'PASS: both source fixtures readable' . (in_array('--edit', $argv, true) ? ' and editable' : '') . '; ILIAS=' . ILIAS_VERSION . '; PHP=' . PHP_VERSION . "\n";
