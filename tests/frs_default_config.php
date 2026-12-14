<?php
// Run with php tests/frs_default_config.php. No network, database or Redis required.
namespace backends\frs;

require_once __DIR__ . '/../server/utils/functions.php';
require_once __DIR__ . '/../server/utils/debug.php';
require_once __DIR__ . '/../server/utils/loader.php';
require_once __DIR__ . '/../server/backends/backend.php';
require_once __DIR__ . '/../server/backends/frs/frs.php';
require_once __DIR__ . '/../server/backends/frs/internal/internal.php';
require_once __DIR__ . '/../server/api/api.php';
require_once __DIR__ . '/../server/api/cameras/cameras.php';
require_once __DIR__ . '/../server/api/configs/configs.php';

function check($condition, $message) {
    if (!$condition) {
        throw new \RuntimeException($message);
    }
}

// Keep the real API clients so the test covers URL, headers and JSON encoding.
function curl_init() { return new \stdClass(); }
function curl_setopt_array($curl, $options) { $curl->options = $options; }
function curl_exec($curl) {
    global $requests, $failedUrl;
    $options = $curl->options;
    $url = $options[CURLOPT_URL];
    $requests[$url][] = $options;
    $curl->code = $url === $failedUrl ? 400 : 204;
    return '';
}
function curl_getinfo($curl, $key) { return $curl->code; }
function curl_close($curl) {}
function error_log($message) { $GLOBALS['errors'][] = $message; }

$services = new class {
    public $cleanups = 0;
    function get($sql) { return []; }
    function exec($sql) { $this->cleanups++; }
    function sMembers($key) { return []; }
    function sAdd($key, $value) {}
    function del($key) {}
    function getCameras() { return []; }
    function getCamerasModels() { return []; }
};

$frsConfig = ['face-confidence' => 0.8, 'flag-process-barcodes' => false, 'margin' => null];
$lprsConfig = ['min-plate-height' => 0, 'work-area' => [[[0, 0], [100, 0], [100, 100]]]];
$servers = [
    ['api' => 'frs', 'url' => 'https://faces.test', 'authToken' => 'faces', 'defaultConfig' => $frsConfig],
    ['api' => 'lprs', 'url' => 'https://plates.test', 'authToken' => 'plates', 'defaultConfig' => $lprsConfig],
    ['api' => 'frs', 'url' => 'https://empty.test/', 'authToken' => 'empty', 'defaultConfig' => []],
    ['api' => 'lprs', 'url' => 'https://absent.test/'],
    ['url' => 'https://legacy.test/', 'defaultConfig' => $frsConfig],
    ['api' => 'other', 'url' => 'https://other.test/', 'defaultConfig' => $frsConfig],
];
$config = ['backends' => ['frs' => ['cron_sync_data_scheduler' => '5min', 'servers' => $servers]]];
$frs = new internal($config, $services, $services);
$backends = ['frs' => $frs, 'cameras' => $services, 'configs' => $services];
foreach ([
    \api\cameras\cameras::GET([])[200]['cameras']['frsServers'],
    \api\configs\configs::GET([])[200]['sections']['FRSServers'],
] as $list) {
    check(array_column($list, 'url') === array_column($servers, 'url'), 'Client server list changed');
    check(!array_column($list, 'defaultConfig'), 'Client received defaultConfig');
}

$faces = 'https://faces.test/api/setStreamDefaultConfig';
$plates = 'https://plates.test/setStreamDefaultConfig';
foreach ([null, $faces, $plates] as $failedUrl) {
    $requests = $errors = [];
    check($frs->cron('5min') === ($failedUrl === null), 'Unexpected sync result after cleanup');
    check(count($errors) === ($failedUrl === null ? 0 : 1), 'Unexpected error log');
    $defaults = array_filter(array_keys($requests), fn($url) => str_ends_with($url, '/setStreamDefaultConfig'));
    check(array_values($defaults) === [$faces, $plates], 'Unexpected default config targets');
    foreach ([[$faces, 'faces', $frsConfig], [$plates, 'plates', $lprsConfig]] as [$url, $token, $expected]) {
        check(count($requests[$url]) === 1, "Duplicate request to $url");
        $request = $requests[$url][0];
        check(in_array("Authorization: Bearer $token", $request[CURLOPT_HTTPHEADER], true), "Wrong token for $url");
        check(json_decode($request[CURLOPT_POSTFIELDS], true) === $expected, "Wrong payload for $url");
    }
    check(isset($requests['https://faces.test/api/listAllFaces'], $requests['https://faces.test/api/listStreams'],
        $requests['https://plates.test/listStreams']), 'Normal sync was skipped');
    $headers = $requests['https://empty.test/api/listStreams'][0][CURLOPT_HTTPHEADER];
    check(in_array('Authorization: Bearer empty', $headers, true), 'Token lost for URL with trailing slash');
}
check($services->cleanups === 3, 'Cleanup was skipped');

$requests = $errors = [];
$config['backends']['frs']['servers'] = [['api' => 'frs', 'url' => 'https://faces.test', 'defaultConfig' => [1]]];
$frs = new internal($config, $services, $services);
check(!$frs->cron('5min') && count($errors) === 1 && !isset($requests[$faces]), 'Invalid defaultConfig accepted');
echo "PASS: FRS and LPRS default video stream config\n";
