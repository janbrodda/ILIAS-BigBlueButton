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
$db->manipulate("INSERT INTO rep_robj_xbbb_conf (id,svrpublicurl,svrsalt,choose_recording,guestglobalchoose,sess_enable_max_concurrent,enable_userlimit,sess_max_concurrent,sess_msg_concurrent) VALUES (1,'http://127.0.0.1:9009/bigbluebutton/','synthetic-salt',1,1,1,1,20,'Synthetic session limit')");
foreach ([true, false] as $online) {
    $obj = new ilObjBigBlueButton();
    $obj->setTitle('BBB upgrade fixture ' . ($online ? 'online' : 'offline') . ' äöü');
    $obj->setDescription('Synthetic data, no real learners');
    $obj->create();
    $obj->createReference();
    $obj->putInTree(1);
    $obj->setPermissions(1);
    $obj->setOnline($online);
    $obj->setWelcomeText('Upgrade welcome äöü');
    $obj->setDialNumber('+49 555 987');
    $obj->setMeetingDuration(37);
    $obj->setMaxParticipants(13);
    $obj->setSequence(4);
    $obj->setGuestLinkAllowed(true);
    $obj->setDownloadAllowed(true);
    $obj->setPresentationUrl('https://example.invalid/upgrade.pdf');
    $obj->update();
    echo 'FIXTURE_REF=' . $obj->getRefId() . "\n";
}
file_put_contents(ILIAS_DATA_DIR . '/bbb-upgrade-sentinel.txt', "Synthetic private file äöü\n");
$public = is_dir('/var/www/html/public/data/bbbdev') ? '/var/www/html/public/data' : '/var/www/html/data';
file_put_contents($public . '/bbbdev/bbb-upgrade-sentinel.txt', "Synthetic public file äöü\n");
echo 'SOURCE=' . ILIAS_VERSION . ';PHP=' . PHP_VERSION . "\n";
