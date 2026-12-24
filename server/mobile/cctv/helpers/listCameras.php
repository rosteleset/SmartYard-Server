<?php

    $cameras = loadBackend("cameras");
    $houses = [];

    require_once __DIR__ . "/cameraAssignments.php";

    /**
     * Get stub url's from config
     * payment_require_url - stub if flat is blocked
     * service_url - stub if camera  disabled
     * fallback_url - stub if set not valid DVR url
     */
    $stub = @$config['backends']['dvr']['stub'];

    /**
     * Replace DVR url handler.
     * - Flat is blocked - replace DVR stream url to paymentRequireUrl stub
     * - IP camera disabled in admin panel - replace DVR stream url to serviceUrl stub
     * - DVR stream invalid - replace DVR stream url to fallbackUrl stub
     * @param array $cams
     * @param bool $flatIsBlocked
     * @param string $paymentRequireUrl
     * @param string $serviceUrl
     * @param string $fallbackUrl
     * @return array
     */
    function replace_url(array $cams, bool $flatIsBlocked, string $paymentRequireUrl, string $serviceUrl, string $fallbackUrl ): array
    {
        $result = [];
        foreach ($cams as $cam) {
            if ($cam['enabled'] === 0) {
                $cam['dvrStream'] = $serviceUrl;
            }
            if (filter_var($cam['dvrStream'], FILTER_VALIDATE_URL) === false) {
                $cam['dvrStream'] = $fallbackUrl;
            }
            if ($flatIsBlocked ) {
                $cam['dvrStream'] = $paymentRequireUrl;
            }
            $result[] = $cam;
        }
        return $result;
    };

    foreach ($subscriber['flats'] as $flat) {
        $houseId = $flat['addressHouseId'];
        if ($house_id != $houseId && $house_id != 0)
            continue;

        $flatDetail = $households->getFlat($flat['flatId']);
        if (!$flatDetail) {
            continue;
        }
        $flatIsBlock = mobile_camera_flat_blocked($subscriber, $flat, $flatDetail, $households) && !isset($ignoreFlatBlock);
        $house = &$houses[$houseId];
        if (!mobile_add_flat_cameras($house, $flat, $households)) {
            continue;
        }
        mobile_add_entrance_cameras($house, $flatDetail['entrances'], $households, $cameras);

        if (isset($stub) && $stub['payment_require_url'] && $stub['service_url'] && $stub['fallback_url']) {
            $house['cameras'] = replace_url(
                $house['cameras'],
                $flatIsBlock,
                $stub['payment_require_url'],
                $stub['service_url'],
                $stub['fallback_url']
            );
        }
    }

    $ret = [];

    foreach ($houses as $house_key => $h) {
        $houses[$house_key]['doors'] = array_values($h['doors']);
        unset($houses[$house_key]['cameras']);
        unset($houses[$house_key]['flats']);
        $h['cameras'] = mobile_filter_available_cameras($h['cameras'] ?: [], $h['flats'], $households);
        foreach($h['cameras'] as $camera) {
            $dvr = loadBackend("dvr")->getDVRServerForCam($camera);
            $item = [
                "id" => $camera['cameraId'],
                "path" => $camera['path'] ?? null,
                "pathOrder" => $camera['pathOrder'] ?? null,
                "name" => $camera['name'],
                "lat" => strval($camera['lat']),
                "url" => loadBackend("dvr")->getDVRStreamURLForCam($camera),
                "token" => loadBackend("dvr")->getDVRTokenForCam($camera, $subscriber['subscriberId']),
                "lon" => strval($camera['lon']),
                "serverType" => $dvr['type'],
                "hasSound" => boolval($camera['sound']),
            ];
            if (array_key_exists("hlsMode", $dvr)) {
                $item["hlsMode"] = $dvr["hlsMode"];
            }
            $ret[] = $item;
        }
    }
