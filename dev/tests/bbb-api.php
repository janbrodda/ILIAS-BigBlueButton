<?php
// Synthetic BBB API, only bound to container loopback. No conferencing/media.
declare(strict_types=1);
$state_file = '/tmp/bbb-fixture.json';
$state = is_file($state_file) ? json_decode(file_get_contents($state_file), true, 512, JSON_THROW_ON_ERROR) : [];
$endpoint = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
header('Content-Type: application/xml');
$query = $_SERVER['QUERY_STRING'] ?? '';
$unsigned = preg_replace('/&?checksum=[^&]*/', '', $query);
if ($endpoint !== 'api' && ($_GET['checksum'] ?? '') !== hash('sha256', $endpoint . $unsigned . 'synthetic-salt')) {
    echo '<response><returncode>FAILED</returncode><messageKey>checksumError</messageKey></response>';
    exit;
}
$id = $_GET['meetingID'] ?? '';
$xml = '<returncode>SUCCESS</returncode>';
switch ($endpoint) {
    case 'api': $xml .= '<version>2.7</version>'; break;
    case 'create':
        $state[$id] = $_GET;
        $xml .= '<meetingID>' . htmlspecialchars($id, ENT_XML1) . '</meetingID><internalMeetingID>synthetic</internalMeetingID><attendeePW>attendee</attendeePW><moderatorPW>moderator</moderatorPW><createTime>1700000000000</createTime><hasUserJoined>false</hasUserJoined><duration>25</duration><hasBeenForciblyEnded>false</hasBeenForciblyEnded><messageKey></messageKey><message></message>';
        break;
    case 'isMeetingRunning': $xml .= '<running>' . (isset($state[$id]) ? 'true' : 'false') . '</running>'; break;
    case 'getMeetings': $xml .= '<meetings></meetings>'; break;
    case 'getMeetingInfo':
        $xml = isset($state[$id]) ? $xml . '<recording>true</recording>' : '<returncode>FAILED</returncode><messageKey>notFound</messageKey><message>No meeting</message>';
        break;
    case 'end': unset($state[$id]); break;
    case 'getRecordings':
        $xml .= '<recordings><recording><recordID>synthetic-recording</recordID><meetingID>' . htmlspecialchars($id, ENT_XML1) . '</meetingID><name>Synthetic recording</name><published>true</published><state>published</state><startTime>1700000000000</startTime><endTime>1700000120000</endTime><metadata></metadata><playback><format><type>presentation</type><url>https://example.invalid/playback/presentation/2.3/synthetic-recording</url><length>2</length></format></playback></recording></recordings>';
        break;
    case 'deleteRecordings': $xml .= '<deleted>true</deleted>'; break;
    case 'publishRecordings': $xml .= '<published>true</published>'; break;
    default: http_response_code(404); $xml = '<returncode>FAILED</returncode>'; break;
}
file_put_contents($state_file, json_encode($state, JSON_THROW_ON_ERROR));
echo '<response>' . $xml . '</response>';
