<?php

use backends\{
    frs\frs,
    plog\plog,
};
use function internal\frs\notifyAfterRecognition;

require_once __DIR__ . '/notification.php';

$frs = loadBackend("frs");
$households = loadBackend("households");

$camera_id = $_GET['stream_id'];
$face_id = (int)$postdata[frs::P_FACE_ID];
$event_id = (int)$postdata[frs::P_EVENT_ID];

if (!isset($camera_id) || $face_id == 0 || $event_id == 0)
    response(204);

$frs_key = "frs_key_" . $camera_id;
if ($redis->get($frs_key) != null)
    response(204);

$entrances = $households->getEntrances('cameraId', ['cameraId' => $camera_id]);
if (!$entrances)
    response(204);

// open all linked to the camera domophones but generate only one event
$has_event = false;
foreach ($entrances as $entrance) {
    $flats = $frs->getFlatsByFaceIdFrs($face_id, $entrance["entranceId"]);
    if (!$flats)
        continue;

    $is_blocked = true;
    foreach ($flats as $flat_id) {
        $flatDetail = $households->getFlat($flat_id);
        if (isset($flatDetail) && $flatDetail['autoBlock'] === 0 && $flatDetail['manualBlock'] === 0 && $flatDetail['adminBlock'] === 0) {
            $is_blocked = false;
            break;
        }
    }
    if ($is_blocked)
        continue;

    $domophone_id = $entrance["domophoneId"];
    $domophone_output = $entrance["domophoneOutput"];
    $domophone = $households->getDomophone($domophone_id);
    try {
        $device = loadDevice(
            type: 'domophone',
            model: $domophone['model'],
            url: $domophone['url'],
            password: $domophone['credentials'],
            lazy: $domophone['model'] !== 'sputnik.json', // Sputnik needs getSysinfo() to get its UUID for API calls
        );

        $device->openLock($domophone_output);

        if (!$has_event) {
            $has_event = true;
            $redis->set($frs_key, 1, $config["backends"]["frs"]["open_door_timeout"]);
            $plog = loadBackend("plog");
            if ($plog) {
                $plog->addDoorOpenDataById(time(), $domophone_id, plog::EVENT_OPENED_BY_FACE, $domophone_output, $face_id . "|" . $event_id);

                notifyAfterRecognition($entrance["entranceId"], "face", $face_id, (int)$camera_id, $event_id);
            }
        }
    } catch (Throwable $e) {
        response(404, false, i18n("mobile.unavailable"));
    }
}

response(204);
