<?php
declare(strict_types=1);
if (getenv('ILIAS_CLIENT_NAME') !== 'bbbdev') { throw new RuntimeException('Isolated lab only'); }
chdir('/var/www/html');
require 'vendor/composer/vendor/autoload.php';
$startup = class_exists(\ILIAS\Cron\CLI\StartUp::class)
    ? new \ILIAS\Cron\CLI\StartUp('bbbdev', 'root') : new ilCronStartUp('bbbdev', 'root');
$startup->authenticate();
$config = json_decode(file_get_contents('/tmp/real-bbb.json'), true, 512, JSON_THROW_ON_ERROR);
$api = new ilBBB($config['secret'], $config['url']);
$id = 'ilias-bbb-fork-compat-' . bin2hex(random_bytes(12));
$created = false;
$exit = 0;
try {
    if (!$api->getApiVersion()->success()) { throw new RuntimeException('API version request failed'); }
    echo "PASS: Real BBB API reachable\n";
    $params = new \BigBlueButton\Parameters\CreateMeetingParameters($id, 'ILIAS fork compatibility test (synthetic, no recording)');
    $params->setRecord(false)->setDuration(5)->setMaxParticipants(2);
    // Mark for cleanup even if transport fails after the server creates it.
    $created = true;
    $response = $api->createMeeting($params);
    if (!$response->success()) { throw new RuntimeException('Create failed: ' . $response->getMessageKey()); }
    echo "PASS: Real BBB synthetic meeting created, recording disabled\n";
    if (!$api->getMeetingInfo(new \BigBlueButton\Parameters\GetMeetingInfoParameters($id, ''))->success()) {
        throw new RuntimeException('Created meeting not found');
    }
    echo "PASS: Real BBB meeting info retrieved\n";
    foreach ([\BigBlueButton\Enum\Role::VIEWER, \BigBlueButton\Enum\Role::MODERATOR] as $role) {
        $join = new \BigBlueButton\Parameters\JoinMeetingParameters($id, 'Synthetic test user', $role);
        $join->setRedirect(false);
        $url = $api->getJoinMeetingURL($join);
        if (!str_starts_with($url, $config['url'])) { throw new RuntimeException('Unexpected join URL'); }
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        $xml = is_string($body) ? simplexml_load_string($body) : false;
        if ($status !== 200 || $xml === false || (string) $xml->returncode !== 'SUCCESS') {
            throw new RuntimeException('Join rejected');
        }
    }
    echo "PASS: Real BBB viewer/moderator join accepted (tokens not logged)\n";
} catch (Throwable $error) {
    // Never print transport exception messages: they may contain signed URLs.
    fwrite(STDERR, 'FAIL: Real BBB probe: ' . get_class($error) . "\n");
    $exit = 1;
} finally {
    if ($created) {
        try {
            $ended = $api->endMeeting(new \BigBlueButton\Parameters\EndMeetingParameters($id, ''));
            if (!$ended->success()) { throw new RuntimeException('End failed'); }
            echo "PASS: Real BBB synthetic meeting ended\n";
        } catch (Throwable $error) {
            fwrite(STDERR, "CLEANUP REQUIRED: $id\n");
            $exit = 1;
        }
    }
}
exit($exit);
