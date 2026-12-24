<?php

    require_once __DIR__ . "/../../helpers/filterAvailableCameras.php";

    function mobile_private_camera_candidates($subscriber) {
        $households = loadBackend("households");
        $cameras = loadBackend("cameras");
        $houses = [];
        foreach ($subscriber["flats"] ?? [] as $flat) {
            $flatDetail = $households->getFlat($flat["flatId"]);
            if (!$flatDetail) {
                continue;
            }

            $blocked = $flatDetail["adminBlock"] || $flatDetail["manualBlock"] || $flatDetail["autoBlock"];
            mobileCustomize("cctv.flatBlocked", $blocked, compact("subscriber", "flat", "flatDetail", "households"));
            if ($blocked) {
                continue;
            }

            $houseId = $flat["addressHouseId"];
            $houses[$houseId]["numbers"][] = $flat["flat"];
            $houses[$houseId]["flats"][] = $flat["flatId"];
            foreach ($flatDetail["entrances"] as $entrance) {
                $houses[$houseId]["entrances"][$entrance["entranceId"]] = true;
            }
        }

        $candidates = [];
        foreach ($houses as $houseId => $house) {
            $assigned = $households->getCameras("houseId", $houseId);
            foreach ($house["flats"] as $flatId) {
                $assigned = array_merge($assigned, $households->getCameras("flatId", $flatId));
            }
            foreach (array_keys($house["entrances"] ?? []) as $entranceId) {
                $entrance = $households->getEntrance($entranceId);
                if (!empty($entrance["cameraId"])) {
                    mobile_append_camera_if_missing($assigned, $cameras->getCamera($entrance["cameraId"]));
                }
            }

            foreach (mobile_filter_available_cameras($assigned, $house["numbers"], $households) as $camera) {
                if (!$camera["common"]) {
                    $candidates[$camera["cameraId"]] = $camera;
                }
            }
        }
        return $candidates;
    }

    function mobile_can_view_parking_camera($camera, $dvr, $subscriber) {
        return mobile_overview_camera_url($camera, $dvr)
            && ($camera["common"] || isset(mobile_private_camera_candidates($subscriber)[$camera["cameraId"]]));
    }

    if (!function_exists("mobile_overview_camera_url")) {
        /**
         * DVR stream URL of an authorized overview candidate
         *
         * @param array|false $camera camera from the cameras backend
         * @param object $dvr dvr backend
         * @return string|false URL or false for disabled cameras or invalid streams
         */
        function mobile_overview_camera_url($camera, $dvr) {
            if (!$camera || !$camera["enabled"]) {
                return false;
            }

            $url = $dvr->getDVRStreamURLForCam($camera);

            // skip not valid url
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                return false;
            }

            return $url;
        }
    }

    if (!function_exists("mobile_overview_camera")) {
        /**
         * Authorized camera as it is listed by cctv/overview
         *
         * @param array $camera camera from the cameras backend
         * @param object $dvr dvr backend
         * @param int $subscriberId
         * @return array|false overview item, false when the camera is not listed (see mobile_overview_camera_url())
         */
        function mobile_overview_camera($camera, $dvr, $subscriberId) {
            $url = mobile_overview_camera_url($camera, $dvr);

            if (!$url) {
                return false;
            }

            $dvrServer = $dvr->getDVRServerForCam($camera);

            $item = [
                "id" => $camera["cameraId"],
                "name" => $camera["name"],
                "lat" => (string)$camera['lat'],
                "lon" => (string)$camera['lon'],
                "url" => $url,
                "token" => $dvr->getDVRTokenForCam($camera, $subscriberId),
                "serverType" => $dvrServer["type"],
                "hasSound" => (bool)$camera['sound'],
            ];

            if (array_key_exists("hlsMode", $dvrServer)) {
                $item["hlsMode"] = $dvrServer['hlsMode'];
            }

            return $item;
        }
    }
