<?php

    require_once __DIR__ . "/../../helpers/filterAvailableCameras.php";

    function mobile_camera_flat_blocked($subscriber, $flat, $flatDetail, $households) {
        if (!$flatDetail) {
            response(500, false, i18n("mobile.500"));
        }
        $blocked = $flatDetail["adminBlock"] || $flatDetail["manualBlock"] || $flatDetail["autoBlock"];
        mobileCustomize("cctv.flatBlocked", $blocked, compact("subscriber", "flat", "flatDetail", "households"));
        return $blocked;
    }

    function mobile_add_flat_cameras(&$house, $flat, $flatDetail, $households, $cameras) {
        $houseId = $flat["addressHouseId"];
        if (!isset($house)) {
            $house['houseId'] = strval($houseId);
            $house['cameras'] = $households->getCameras("houseId", $houseId);
            $house['doors'] = [];
            $house['flats'] = [];
        }

        $house['flats'][] = $flat['flat'];
        $house['cameras'] = array_merge($house['cameras'], $households->getCameras("flatId", $flat['flatId']));

        foreach ($flatDetail['entrances'] as $entrance) {
            if (array_key_exists($entrance['entranceId'], $house['doors'])) {
                continue;
            }

            $e = $households->getEntrance($entrance['entranceId']);
            if (!empty($e['cameraId'])) {
                $cam = $cameras->getCamera($e["cameraId"]);
                mobile_append_camera_if_missing($house['cameras'], $cam);
            }

            $house['doors'][$entrance['entranceId']] = [];
        }
    }
