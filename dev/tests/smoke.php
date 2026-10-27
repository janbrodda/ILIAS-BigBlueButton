<?php
declare(strict_types=1);

if (getenv('ILIAS_CLIENT_NAME') !== 'bbbdev') {
    throw new RuntimeException('Only run in the isolated bbbdev environment');
}
chdir('/var/www/html');
require 'vendor/composer/vendor/autoload.php';
$startup = class_exists(\ILIAS\Cron\CLI\StartUp::class)
    ? new \ILIAS\Cron\CLI\StartUp('bbbdev', 'root') : new ilCronStartUp('bbbdev', 'root');
$startup->authenticate();
// Cron context intentionally has no web base URL; supply the isolated test URL.
if (!defined('ILIAS_HTTP_PATH')) { define('ILIAS_HTTP_PATH', getenv('ILIAS_HTTP_PATH')); }
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, (string) $error . "\n");
    exit(1);
});
function check(bool $condition, string $label): void {
    if (!$condition) { throw new RuntimeException($label); }
    echo "PASS: $label\n";
}
global $DIC;
$plugin = $DIC['component.factory']->getPlugin('xbbb');
if (in_array('--activate', $argv, true)) {
    check($plugin->activate(), 'Activation');
}
check($plugin->isActive(), 'Plugin active');
foreach (glob($plugin->getDirectory() . '/classes/class.*.php') as $file) {
    $class = basename($file, '.php');
    $class = substr($class, 6);
    check(class_exists($class), 'Class loads: ' . $class);
}
$object = new ilObjBigBlueButton();
$object->setTitle('BBB synthetic compatibility äöü');
$object->create();
$object->createReference();
$object->putInTree(1);
$object->setPermissions(1);
$object->setOnline(true);
$object->setWelcomeText('Synthetic welcome äöü');
$object->setDialNumber('+49 555 123');
$object->setMeetingDuration(25);
$object->setMaxParticipants(8);
$object->setGuestLinkAllowed(true);
$object->setPresentationUrl('https://example.invalid/test.pdf');
$object->setDownloadAllowed(true);
$object->update();
$read = new ilObjBigBlueButton($object->getRefId());
check($read->getWelcomeText() === 'Synthetic welcome äöü', 'Persist welcome');
check($read->getMeetingDuration() === 25, 'Persist duration');
check($read->getMaxParticipants() === 8, 'Persist participants');
check($read->getSequence() === 1, 'Meeting sequence');
check($read->getBBBId() === 'ilias-bbb_bbbdev_' . $read->getId() . '_1', 'Stable meeting identifier');
check($read->isGuestLinkAllowed() && $read->isDownloadAllowed(), 'Persist flags');
$clone = $read->cloneObject(1);
check($clone instanceof ilObjBigBlueButton, 'Clone room');
$clone = new ilObjBigBlueButton($clone->getRefId());
check($clone->getMeetingDuration() === 25, 'Clone duration');
check($clone->getDialNumber() === '+49 555 123', 'Clone dial number');
check($clone->getPresentationUrl() === 'https://example.invalid/test.pdf', 'Clone presentation');
$read->setPublish(false);
check($read->getPublish() === false, 'Unpublished remains false');
$read->setSvrPublicURL('http://127.0.0.1:9009/bigbluebutton/');
$read->setSvrSalt('synthetic-salt');
$protocol = new ilBigBlueButtonProtocol($read);
check($protocol->getAPI(), 'Synthetic BBB API version');
check(!$protocol->isMeetingRunning($read), 'Meeting initially stopped');
$protocol->createMeeting($read, true);
check($protocol->isMeetingRunning($read), 'Create meeting');
parse_str(parse_url($protocol->joinURL($read), PHP_URL_QUERY), $viewer);
parse_str(parse_url($protocol->joinURLModerator($read), PHP_URL_QUERY), $moderator);
check($viewer['role'] === 'VIEWER', 'Participant role');
check($moderator['role'] === 'MODERATOR', 'Moderator role');
check($viewer['meetingID'] === $read->getBBBId(), 'Join stable room id');
check(str_contains($protocol->getInviteUrl(), '/Customizing/global/plugins/Services/Repository/RepositoryObject/BigBlueButton/guest.php?'), 'Guest invitation path');
// Guest requests through Apache, not a stubbed ILIAS bootstrap.
// Requires the synthetic configuration from seed.php (do not use real secrets).
if (in_array('--web', $argv, true)) {
    $path = '/Customizing/global/plugins/Services/Repository/RepositoryObject/BigBlueButton/guest.php';
    $request = static function (string $query, ?array $post = null) use ($path): array {
        $curl = curl_init('http://127.0.0.1' . $path . '?' . $query);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => ['Host: ' . parse_url(ILIAS_HTTP_PATH, PHP_URL_HOST) . ':' . parse_url(ILIAS_HTTP_PATH, PHP_URL_PORT), 'Accept-Language: en']]);
        if ($post !== null) { curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post)); }
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        return [$status, $body];
    };
    $query = 'client_id=bbbdev&ref_id=' . $read->getRefId();
    [$status, $body] = $request($query);
    check($status === 200 && str_contains($body, 'name="display_name"'), 'Guest page renders through Apache');
    check(str_contains($body, 'action="http://'), 'Guest preserves HTTP scheme');
    [$status, $body] = $request($query, ['display_name' => '"><script>alert(1)</script>', 'terms_of_use' => 0]);
    check($status === 200 && !str_contains($body, 'value=""><script>'), 'Guest input escaped and terms=0 rejected');
    [$status, $body] = $request($query, ['display_name' => 'Synthetic Guest', 'terms_of_use' => 1]);
    check($status === 303 && str_contains($body, 'Location:'), 'Guest join redirects only after acceptance');
    [$status] = $request('client_id=bbbdev&ref_id=1');
    check($status === 404, 'Non-BBB object rejected');
}
$protocol->endMeeting($read);
check(!$protocol->isMeetingRunning($read), 'End meeting');
check((string) $protocol->getRecordingsRaw()->returncode === 'SUCCESS', 'List recordings');
check(count($protocol->getRecordingsRaw()->recordings->recording) === 1, 'Synthetic recording retained');
check($protocol->publishRecordings($read, 'synthetic-recording', false)->success(), 'Synthetic recording unpublish');
check($protocol->deleteRecording($read, 'synthetic-recording')->success(), 'Synthetic recording delete endpoint');
echo 'TEST_OBJECT_REF=' . $read->getRefId() . "\n";
echo 'ILIAS=' . ILIAS_VERSION . ';PHP=' . PHP_VERSION . "\n";
