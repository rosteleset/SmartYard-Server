<?php

    require_once __DIR__ . "/cameraAssignments.php";

    function mobile_private_camera_candidates($subscriber) {
        $households = loadBackend("households");
        $cameras = loadBackend("cameras");
        $houses = [];
        $flats = $subscriber["flats"] ?? [];
        if ($flats === false) {
            response(500, false, i18n("mobile.500"));
        }
        foreach ($flats as $flat) {
            $flatDetail = $households->getFlat($flat["flatId"]);
            if (!$flatDetail) {
                response(500, false, i18n("mobile.500"));
            }
            if (mobile_camera_flat_blocked($subscriber, $flat, $flatDetail, $households)) {
                continue;
            }
            $id = $flat["addressHouseId"];
            if (!mobile_add_flat_cameras($houses[$id], $flat, $households)) {
                response(500, false, i18n("mobile.500"));
            }
            $houses[$id]["entrances"] = array_merge($houses[$id]["entrances"] ?? [], $flatDetail["entrances"]);
        }

        $candidates = [];
        foreach ($houses as $house) {
            // An entrance must not override a restricted assignment on a later flat.
            if (!mobile_add_entrance_cameras($house, $house["entrances"], $households, $cameras)) {
                response(500, false, i18n("mobile.500"));
            }
            $private = array_filter($house["cameras"], fn ($camera) => !$camera["common"]);
            $visible = mobile_filter_available_cameras($private, $house["flats"], $households, strict: true);
            if ($visible === false) {
                response(500, false, i18n("mobile.500"));
            }
            foreach ($visible as $camera) {
                $candidates[$camera["cameraId"]] = $camera;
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
