<?php
// Run: php tests/mobile_parking.php. Serve the real handlers with local fixtures.

if (!in_array(PHP_SAPI, ["cli", "cli-server"], true)) exit;

function auth() {}
function i18n($key) { return $key; }
function response($status = 204, $data = false) {
    http_response_code($status);
    exit(json_encode($data));
}
function loadBackend($name) { return $name === 'plog' ? false : $GLOBALS['fixture']; }

if (PHP_SAPI === 'cli-server') {
    $device = ['deviceId' => 1];
    $subscriber = ['subscriberId' => 42, 'flats' => [
        ['flatId' => 1, 'addressHouseId' => 10, 'flat' => $_GET['number'] ?? '4', 'role' => 0, 'house' => ['houseFull' => 'House 10']],
    ]];
    if (isset($_GET['second'])) {
        $subscriber['flats'][] = ['flatId' => 2, 'addressHouseId' => $_GET['second'], 'flat' => $_GET['secondNumber'] ?? '4'];
        if (isset($_GET['reverse'])) $subscriber['flats'] = array_reverse($subscriber['flats']);
    }
    if (isset($_GET['other'])) {
        $subscriber = ['subscriberId' => 43, 'flats' => []];
    }
    if (isset($_GET['flatsError'])) $subscriber['flats'] = false;
    $config['api']['mobile'] = '/mobile';
    $_SERVER['REQUEST_URI'] = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $fixture = new class {
        function getFlat($id) {
            if (isset($_GET['flatError']) && $id == 1) return false;
            $entrance = isset($_GET['shared']) ? 11 : $id + 10;
            return ['adminBlock' => isset($_GET['blocked']) && $id == 1, 'manualBlock' => false, 'autoBlock' => false, 'plog' => 0, 'entrances' => [['entranceId' => $entrance]]];
        }
        function getEntrance($id) {
            if (isset($_GET['entranceError'])) return false;
            return ['cameraId' => ($_GET['door'] ?? 0) == $id ? 7 : null, 'domophoneId' => 1, 'domophoneOutput' => 0,
                'entranceType' => 'entrance', 'entrance' => 'Door'];
        }
        function getCamera($id) {
            return ['cameraId' => $id, 'common' => $id == 8 || isset($_GET['public']), 'enabled' => !isset($_GET['disabled']),
                'name' => 'Court', 'lat' => 55, 'lon' => 37, 'sound' => false];
        }
        function getCameras($by, $id = null) {
            if ($by === 'common' && isset($_GET['commonError'])) return false;
            if ($by === ($_GET['assignmentError'] ?? null)) {
                require_once __DIR__ . '/../server/utils/functions.php';
                require_once __DIR__ . '/../server/backends/backend.php';
                require_once __DIR__ . '/../server/backends/households/households.php';
                require_once __DIR__ . '/../server/backends/households/internal/internal.php';
                $db = new class {
                    function get($sql, ...$args) { return false; }
                };
                $households = new backends\households\internal(['backends' => ['households' => []]], $db, null);
                return $households->getCameras($by, $id);
            }
            if ($by === 'common' && isset($_GET['public'])) {
                return [$this->getCamera(7)];
            }
            if ($by === 'common' && isset($_GET['mixed'])) {
                return [$this->getCamera(8)];
            }
            if ($by === 'houseId' && $id == 10 && !isset($_GET['revoked'])) {
                return [$this->getCamera(7) + ['path' => 8]];
            }
            if ($by === 'flatId' && $id == ($_GET['restrictedFlat'] ?? 0)) {
                return [$this->getCamera(7) + ['path' => 8]];
            }
            if (($by === 'flatId' && $id == ($_GET['flat'] ?? 0)) || $by === 'subscriberId') {
                return [$this->getCamera(7)];
            }
            return [];
        }
        function getPathVisibleForFlats($path) { return isset($_GET['pathError']) ? false : '3-5'; }
        function mergePaths($paths) { return []; }
        function getDVRStreamURLForCam($cam) { return isset($_GET['invalid']) ? '' : 'https://dvr.test/live'; }
        function getDVRTokenForCam($cam, $id) { return "token-$id"; }
        function getDVRServerForCam($cam) { return ['type' => 'flussonic']; }
        function parkingCameras($ids) {
            if (isset($_GET['parkingError'])) return false;
            return in_array(7, $ids) && !isset($_GET['missing'])
                ? [7 => ['capacity' => 2, 'free' => (int)isset($_GET['available']), 'processedAt' => '2026-01-01 10:00:00']] : [];
        }
        function parkingCamera($id) {
            $summaries = $this->parkingCameras([$id]);
            if ($summaries === false) return false;
            $summary = $summaries[$id] ?? null;
            $points = [['x' => 0, 'y' => 0], ['x' => 10, 'y' => 0], ['x' => 10, 'y' => 8], ['x' => 0, 'y' => 8]];
            return $summary ? $summary + ['frameId' => 'current', 'frameWidth' => 640, 'frameHeight' => 480,
                'areas' => [['name' => 'A', 'points' => $points, 'freeSpaces' => $summary['free'] ? [$points] : []]]] : null;
        }
        function parkingFrameCamera($id) {
            $result = $this->parkingCamera(7);
            if ($result === false) return false;
            return $result && $result['frameId'] === $id ? 7 : null;
        }
        function getFileStream($id) {
            if (isset($_GET['lost'])) {
                $_GET['missing'] = true;
                throw new RuntimeException('frame removed');
            }
            if (isset($_GET['storageError'])) throw new RuntimeException('storage offline');
            if (isset($_GET['emptyFrame'])) return fopen('php://temp', 'r');
            return fopen('data://text/plain,frame-' . $id, 'r');
        }
        function frameType($bytes) { return ['mime' => 'image/jpeg']; }
    };
    require getcwd() . '/mobile.php';
    exit;
}

function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}

function request($path, $query = '', $status = 200) {
    global $base, $pipes;
    $context = stream_context_create(['http' => [
        'method' => str_contains($path, 'parkingFrame') ? 'GET' : 'POST',
        'header' => 'Content-Type: application/json',
        'content' => $path === '/cctv/parking' ? '{"cameraId":7}' : '',
        'ignore_errors' => true,
    ]]);
    stream_get_contents($pipes[2]);
    $url = str_starts_with($path, '/mobile/') ? $path : "/mobile$path";
    $body = file_get_contents("$base$url?$query", false, $context);
    check(str_contains($http_response_header[0], " $status "), "$path?$query expected $status, received $body");
    if ($status >= 400) check($body === 'false', "expected an API error: $path?$query");
    if (str_contains($path, 'parkingFrame')) return [$body, $http_response_header];
    return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
}

// Exercise the gateway's dispatch and site wrappers without bootstrapping Redis or a live database.
$gateway = file_get_contents(__DIR__ . '/../server/mobile.php');
$start = strpos($gateway, 'function mobileCustomize(');
$end = strpos($gateway, 'function response(');
$dispatch = strpos($gateway, 'if ($_SERVER[\'REQUEST_METHOD\'] == \'POST\')');
check($start !== false && $end > $start && $dispatch > $end, 'Mobile gateway entry points not found');
$root = sys_get_temp_dir() . '/mobile-parking-' . bin2hex(random_bytes(6));
$cctv = "$root/mobile/cctv";
check(mkdir("$cctv/custom", 0700, true), 'Temporary mobile gateway directory');
mkdir("$root/mobile/address");
symlink(__DIR__ . '/../server/mobile/address/getAddressList.php', "$root/mobile/address/getAddressList.php");
file_put_contents("$root/mobile.php", "<?php\n" . substr($gateway, $start, $end - $start) . substr($gateway, $dispatch));
foreach (['overview', 'parking', 'parkingFrame', 'all', 'allTree'] as $method) {
    symlink(__DIR__ . "/../server/mobile/cctv/$method.php", "$cctv/$method.php");
}
foreach (['overview', 'parking', 'parkingFrame'] as $method) {
    file_put_contents("$cctv/custom/$method.php", <<<'PHP'
<?php
$GLOBALS['mobileCustomizer'] = function ($point, &$blocked) {
    if ($point !== 'cctv.flatBlocked') return;
    if (isset($_GET['override'])) $blocked = false;
    if (isset($_GET['siteBlock'])) $blocked = true;
};
require dirname(__DIR__) . '/' . basename(__FILE__);
PHP);
}
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:0', __FILE__], [2 => ['pipe', 'w']], $pipes, $root);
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
    request($detail['frameUrl'], 'lost', 404);
    request($detail['frameUrl'], 'storageError', 500);
    request($detail['frameUrl'], 'emptyFrame', 500);
    $restricted = 'revoked&number=6&second=10&secondNumber=7&restrictedFlat=2&shared&door=11';
    foreach (['revoked', 'other', 'blocked', 'siteBlock', 'blocked&second=20&flat=1&door=11', 'number=6&second=20', 'number=6',
              $restricted, "$restricted&reverse", 'disabled', 'invalid', 'missing'] as $query) {
        check(request('/cctv/overview', $query) === [], "hidden: $query");
        request('/cctv/parking', $query, 404);
        request($detail['frameUrl'], $query, 404);
    }
    check(count(request('/cctv/overview', 'public&blocked')) === 1, 'public remains visible');
    $ordinary = request('/cctv/overview', 'public&missing&blocked');
    check(array_column($ordinary, 'id') === [7] && !isset($ordinary[0]['parking']), 'ordinary city camera');
    check(request('/cctv/overview', 'public&parkingError') === $ordinary, 'keep public stream on parking failure');
    check(request('/cctv/overview', 'parkingError') === [], 'hide private camera on parking failure');
    $mixed = request('/cctv/overview', 'mixed&parkingError');
    check(array_column($mixed, 'id') === [8] && !array_key_exists('parking', $mixed[0]), 'only public camera on parking failure');
    request('/cctv/parking', 'parkingError', 500);
    request($detail['frameUrl'], 'parkingError', 500);
    $public = request('/cctv/parking', 'public&blocked');
    [, $headers] = request($public['frameUrl'], 'public&blocked');
    check(in_array('Cache-Control: private, max-age=86400', $headers), 'public cache');
    foreach (['blocked&override', 'revoked&flat=1', 'revoked&door=11', 'flat=1&door=11', 'public&flat=1', 'public&pathError',
              'blocked&second=10', 'blocked&second=20&flat=2', 'blocked&second=20&door=12'] as $query) {
        check(array_column(request('/cctv/overview', $query), 'id') === [7], "single camera: $query");
        $result = request('/cctv/parking', $query);
        check(request($result['frameUrl'], $query)[0] === 'frame-current', "frame: $query");
    }
    $available = request('/cctv/parking', 'available');
    $summary = request('/cctv/overview', 'available')[0]['parking'];
    check($available['processedAt'] === $summary['processedAt'] && $summary['free'] === 1, 'matching result');
    check($available['areas'][0]['points'][2] === ['x' => 10, 'y' => 8] &&
        $available['areas'][0]['freeSpaces'][0][3] === ['x' => 0, 'y' => 8], 'frame geometry');
    foreach (['all', 'allTree'] as $method) {
        foreach (['revoked&flat=1', 'pathError&second=20&flat=2', 'flatError&second=20&flat=2'] as $query) {
            $personal = request("/cctv/$method", $query);
            $list = $method === 'all' ? $personal : $personal['cameras'];
            check(array_column($list, 'id') === [7] && !isset($list[0]['parking']), "$method $query");
        }
    }
    foreach (['pathError', 'number=6&door=11&assignmentError=houseId', 'revoked&flatError'] as $query) {
        $address = request('/address/getAddressList', $query)[0];
        check($address['address'] === 'House 10' && $address['cctv'] === 0, "keep address and exclude unverified cameras: $query");
    }
    request('/cctv/overview', 'commonError', 500);
    foreach (['pathError', 'flatError', 'flatsError', 'number=6&door=11&assignmentError=houseId',
              'revoked&door=11&assignmentError=flatId', 'revoked&entranceError'] as $error) {
        request('/cctv/overview', $error, 500);
        request('/cctv/parking', $error, 500);
        request($detail['frameUrl'], $error, 500);
    }
    echo "Mobile parking OK\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    foreach (glob("$cctv/custom/*.php") as $file) unlink($file);
    foreach (glob("$cctv/*.php") as $file) unlink($file);
    unlink("$root/mobile.php");
    unlink("$root/mobile/address/getAddressList.php");
    rmdir("$root/mobile/address");
    rmdir("$cctv/custom");
    rmdir($cctv);
    rmdir("$root/mobile");
    rmdir($root);
}
