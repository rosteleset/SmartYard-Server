<?php

    require_once __DIR__ . "/../../helpers/filterAvailableCameras.php";

    function mobile_camera_flat_blocked($subscriber, $flat, $flatDetail, $households) {
        $blocked = $flatDetail["adminBlock"] || $flatDetail["manualBlock"] || $flatDetail["autoBlock"];
        mobileCustomize("cctv.flatBlocked", $blocked, compact("subscriber", "flat", "flatDetail", "households"));
        return $blocked;
    }

    function mobile_add_flat_cameras(&$house, $flat, $households) {
        $houseId = $flat["addressHouseId"];
        if (!isset($house)) {
            $house['houseId'] = strval($houseId);
            $house['cameras'] = $households->getCameras("houseId", $houseId);
            $house['doors'] = [];
            $house['flats'] = [];
        }

        $flatCameras = $households->getCameras("flatId", $flat['flatId']);
        if ($house['cameras'] === false || $flatCameras === false) {
            $house['cameras'] = false;
            return false;
        }

        $house['flats'][] = $flat['flat'];
        $house['cameras'] = array_merge($house['cameras'], $flatCameras);
        return true;
    }

    function mobile_add_entrance_cameras(&$house, $entrances, $households, $cameras) {
        $complete = true;
        foreach ($entrances as $entrance) {
            if (array_key_exists($entrance['entranceId'], $house['doors'])) {
                continue;
            }

            $e = $households->getEntrance($entrance['entranceId']);
            if (!$e) {
                $complete = false;
                continue;
            }
            if (!empty($e['cameraId'])) {
                $cam = $cameras->getCamera($e["cameraId"]);
                mobile_append_camera_if_missing($house['cameras'], $cam);
            }

            $house['doors'][$entrance['entranceId']] = [];
        }
        return $complete;
    }
