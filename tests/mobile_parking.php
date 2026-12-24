<?php
// Run: php tests/mobile_parking.php. Serve the real handlers with local fixtures.

if (!in_array(PHP_SAPI, ["cli", "cli-server"], true)) exit;

function auth() {}
function response($status, $data = null) {
    http_response_code($status);
    exit(json_encode($data));
}
function loadBackend($name) { return $GLOBALS['fixture']; }
function mobileCustomize($point, &$blocked, $context) {
    if ($point === 'cctv.flatBlocked' && isset($_GET['override'])) {
        $blocked = false;
    }
}

if (PHP_SAPI === 'cli-server') {
    $subscriber = ['subscriberId' => 42, 'flats' => [
        ['flatId' => 1, 'addressHouseId' => 10, 'flat' => $_GET['number'] ?? '4'],
    ]];
    if (isset($_GET['second'])) {
        $subscriber['flats'][] = ['flatId' => 2, 'addressHouseId' => $_GET['second'], 'flat' => '4'];
    }
    if (isset($_GET['other'])) {
        $subscriber = ['subscriberId' => 43, 'flats' => []];
    }
    $postdata = json_decode(file_get_contents('php://input'), true);
    $param = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    $fixture = new class {
        function getFlat($id) {
            return ['adminBlock' => isset($_GET['blocked']) && $id == 1, 'manualBlock' => false, 'autoBlock' => false, 'entrances' => [['entranceId' => $id + 10]]];
        }
        function getEntrance($id) {
            return ['cameraId' => ($_GET['door'] ?? 0) == $id ? 7 : null];
        }
        function getCamera($id) {
            return ['cameraId' => 7, 'common' => isset($_GET['public']), 'enabled' => !isset($_GET['disabled']),
                'name' => 'Court', 'lat' => 55, 'lon' => 37, 'sound' => false];
        }
        function getCameras($by, $id = null) {
            if ($by === 'common' && isset($_GET['public'])) {
                return [$this->getCamera(7)];
            }
            if ($by === 'houseId' && $id == 10 && !isset($_GET['revoked'])) {
                return [$this->getCamera(7) + ['path' => 8]];
            }
            if (($by === 'flatId' && $id == ($_GET['flat'] ?? 0)) || $by === 'subscriberId') {
                return [$this->getCamera(7)];
            }
            return [];
        }
        function getPathVisibleForFlats($path) { return '3-5'; }
        function getDVRStreamURLForCam($cam) { return isset($_GET['invalid']) ? '' : 'https://dvr.test/live'; }
        function getDVRTokenForCam($cam, $id) { return "token-$id"; }
        function getDVRServerForCam($cam) { return ['type' => 'flussonic']; }
        function parkingCameras($ids) {
            return in_array(7, $ids) && !isset($_GET['missing'])
                ? [7 => ['capacity' => 2, 'free' => 0, 'processedAt' => '2026-01-01 10:00:00']] : [];
        }
        function parkingCamera($id) {
            $summary = $this->parkingCameras([$id])[$id] ?? null;
            return $summary ? $summary + ['frameId' => 'current', 'frameWidth' => 640, 'frameHeight' => 480,
                'areas' => [['name' => 'A', 'freeSpaces' => []]]] : null;
        }
        function parkingFrameCamera($id) { return $id === 'current' && !isset($_GET['missing']) ? 7 : null; }
        function getFileStream($id) { return fopen('data://text/plain,frame-' . $id, 'r'); }
        function frameType($bytes) { return ['mime' => 'image/jpeg']; }
    };
    $method = explode('/', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))[2] ?? '';
    if (!in_array($method, ['overview', 'parking', 'parkingFrame'], true)) response(404);
    require __DIR__ . "/../server/mobile/cctv/$method.php";
    exit;
}

function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}

function request($path, $query = '', $status = 200) {
    global $base;
    $context = stream_context_create(['http' => [
        'method' => str_contains($path, 'parkingFrame') ? 'GET' : 'POST',
        'header' => 'Content-Type: application/json',
        'content' => $path === '/cctv/parking' ? '{"cameraId":7}' : '',
        'ignore_errors' => true,
    ]]);
    global $pipes;
    stream_get_contents($pipes[2]);
    $body = file_get_contents("$base$path?$query", false, $context);
    check(str_contains($http_response_header[0], " $status "), "$path?$query expected $status, received $body");
    if (str_contains($path, 'parkingFrame')) return [$body, $http_response_header];
    return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
}

$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:0', __FILE__], [2 => ['pipe', 'w']], $pipes);
try {
    check(preg_match('~http://127\.0\.0\.1:\d+~', fgets($pipes[2]), $address), 'PHP server startup');
    stream_set_blocking($pipes[2], false);
    $base = $address[0];
    $items = request('/cctv/overview');
    check(array_column($items, 'id') === [7], 'house camera on map');
    check($items[0]['token'] === 'token-42' && $items[0]['url'] === 'https://dvr.test/live', 'live stream');
    check($items[0]['parking'] === ['capacity' => 2, 'free' => 0, 'processedAt' => '2026-01-01 10:00:00'], 'full parking');
    $detail = request('/cctv/parking');
    check($detail['areas'][0]['name'] === 'A' && $detail['free'] === 0, 'detail');
    [$bytes, $headers] = request($detail['frameUrl']);
    check($bytes === 'frame-current' && in_array('Cache-Control: no-store', $headers), 'private frame');
    request('/cctv/parkingFrame/old', '', 404);
    foreach (['revoked', 'other', 'blocked', 'blocked&second=20&flat=1&door=11', 'number=6&second=20', 'number=6', 'disabled', 'invalid', 'missing'] as $query) {
        check(request('/cctv/overview', $query) === [], "hidden: $query");
        request('/cctv/parking', $query, 404);
        request($detail['frameUrl'], $query, 404);
    }
    check(count(request('/cctv/overview', 'blocked&override')) === 1, 'custom blocking override');
    check(count(request('/cctv/overview', 'public&blocked')) === 1, 'public remains visible');
    check(!isset(request('/cctv/overview', 'public&missing')[0]['parking']), 'ordinary city camera');
    $public = request('/cctv/parking', 'public&blocked');
    [, $headers] = request($public['frameUrl'], 'public&blocked');
    check(in_array('Cache-Control: private, max-age=86400', $headers), 'public cache');
    foreach (['revoked&flat=1', 'revoked&door=11', 'flat=1&door=11', 'public&flat=1',
              'blocked&second=10', 'blocked&second=20&flat=2', 'blocked&second=20&door=12'] as $query) {
        check(array_column(request('/cctv/overview', $query), 'id') === [7], "single camera: $query");
        $result = request('/cctv/parking', $query);
        check(request($result['frameUrl'], $query)[0] === 'frame-current', "frame: $query");
    }
    echo "Mobile parking OK\n";
} finally {
    proc_terminate($server);
    proc_close($server);
}
