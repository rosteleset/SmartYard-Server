<?php

namespace internal\frs;

use backends\plog\plog;
use Throwable;

require_once __DIR__ . '/notification.php';

function remainingLifetime(int $issuedAt): int
{
    global $config;

    $ttl = $config['backends']['frs']['door_qr_ttl'] ?? 600;
    $skew = $config['backends']['frs']['door_qr_clock_skew'] ?? 60;
    if (!is_int($ttl) || $ttl <= 0 || !is_int($skew) || $skew < 0) {
        return 0;
    }

    $age = time() - $issuedAt;
    return $age < -$skew ? 0 : $ttl - $age;
}

function allowedOutputs($households, int $deviceId, int $cameraId): array
{
    $entrances = $households->getEntrances('cameraId', ['cameraId' => $cameraId]);
    if (!$entrances) {
        return [];
    }

    // getFlats('deviceId') follows subscriber membership, unlike the device's VoIP settings.
    $allowed = [];
    foreach ($households->getFlats('deviceId', $deviceId) ?: [] as $flat) {
        if ($flat['autoBlock'] === 0 && $flat['adminBlock'] === 0 && $flat['manualBlock'] === 0) {
            foreach ($flat['entrances'] as $entry) {
                $allowed[$entry['entranceId']] = true;
            }
        }
    }

    $outputs = [];
    foreach ($entrances as $entry) {
        if (isset($allowed[$entry['entranceId']], $entry['domophoneId'], $entry['domophoneOutput'])) {
            $outputs[$entry['domophoneId'] . ':' . $entry['domophoneOutput']] = $entry;
        }
    }
    return $outputs;
}

function tryOpenWithDoorQr(#[\SensitiveParameter] string $text, int $cameraId, ?int $eventId): bool
{
    global $redis;

    if (!preg_match('/\A(rbt-qr-v1\.([1-9][0-9]{0,9})\.([1-9][0-9]{0,9})\.([0-9a-f]{32}))\.([A-Za-z0-9_-]{43})\z/', $text, $fields)) {
        return false;
    }
    [, $message, $deviceId, $issuedAt, $nonce, $mac] = $fields;
    if ($deviceId > 2147483647 || remainingLifetime($issuedAt) <= 0) {
        return false;
    }

    $households = loadBackend('households');
    if (!$households) {
        return false;
    }
    $device = $households->getDevices('id', $deviceId)[0] ?? null;
    $token = $device['authToken'] ?? '';
    $phone = $device['subscriber']['mobile'] ?? '';
    if ($token === '' || $phone === '') {
        return false;
    }
    $key = hash_hkdf('sha256', $token, 32, 'rbt/door-qr/v1');
    $signature = hash_hmac('sha256', $message, $key, true);
    if (!hash_equals(rtrim(strtr(base64_encode($signature), '+/', '-_'), '='), $mac)) {
        return false;
    }

    $outputs = allowedOutputs($households, $deviceId, $cameraId);
    if (!$outputs) {
        return false;
    }
    try {
        $remaining = remainingLifetime($issuedAt);
        if ($remaining <= 0 || $redis->set("door-qr:$deviceId:$nonce", '1', ['nx', 'ex' => $remaining]) !== true) {
            return false;
        }
    } catch (Throwable) {
        return false;
    }

    $opened = false;
    foreach ($outputs as $entry) {
        $id = $entry['domophoneId'];
        $output = $entry['domophoneOutput'];
        try {
            $domophone = $households->getDomophone($id);
            if (!$domophone) {
                continue;
            }
            $panel = loadDevice(
                type: 'domophone',
                model: $domophone['model'],
                url: $domophone['url'],
                password: $domophone['credentials'],
                lazy: $domophone['model'] !== 'sputnik.json',
            );
            $panel->openLock($output);
        } catch (Throwable) {
            continue;
        }

        if (!$opened) {
            $opened = true;
            try {
                $plog = loadBackend('plog');
                if ($plog) {
                    $plog->addDoorOpenDataById(time(), $id, plog::EVENT_OPENED_BY_APP, $output, "$phone|qr|$cameraId|$eventId");
                    notifyAfterRecognition($entry['entranceId'], 'app', $phone, $cameraId, $eventId);
                }
            } catch (Throwable) {
                error_log("Failed to record QR opening for domophone $id output $output");
            }
        }
    }
    return $opened;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(405);
}

// Preserve the distinction between a JSON array and an object with numeric keys.
$event = json_decode($raw_postdata);
$cameraId = $event->streamId ?? null;
if ((!is_string($cameraId) && !is_int($cameraId)) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $cameraId)
    || $cameraId > 2147483647 || !is_array($event->barcodes ?? null)) {
    response(204);
}

// A missing snapshot reference must not affect the access decision.
$eventId = $event->eventId ?? null;
if (!is_int($eventId) || $eventId <= 0) {
    $eventId = null;
}

$seen = [];
foreach ($event->barcodes as $barcode) {
    if (($barcode->format ?? null) !== 'QR Code' || !is_string($barcode->text ?? null) || isset($seen[$barcode->text])) {
        continue;
    }

    $seen[$barcode->text] = true;
    if (tryOpenWithDoorQr($barcode->text, $cameraId, $eventId)) {
        break;
    }
}
response(204);
