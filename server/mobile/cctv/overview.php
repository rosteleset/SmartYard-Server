<?php

    /**
     * @api {post} /mobile/cctv/overview получить список видовых камер
     * @apiVersion 1.0.0
     * @apiDescription Закрытые камеры дома, квартиры или подъезда видны только через незаблокированную квартиру с доступом к камере
     * и только при наличии доступного результата обработки парковки.
     * При ошибке загрузки данных парковки возвращаются только общедоступные камеры без поля parking.
     *
     * @apiGroup CCTV
     *
     * @apiHeader {String} authorization токен авторизации
     *
     * @apiSuccess {Object[]} - массив камер
     * @apiSuccess {Number} -.id id камеры
     * @apiSuccess {String} -.name наименование камеры. Формат: название камеры/адрес установки. В приложении показывается на двух строчках.
     * @apiSuccess {Number} -.lat широта
     * @apiSuccess {Number} -.lon долгота
     * @apiSuccess {String} -.url базовый url потока
     * @apiSuccess {String} -.token token авторизации
     * @apiSuccess {String} [-.serverType] тип DVR сервера: "flussonic" (default), "nimble", "trassir", "macroscop", "forpost"
     * @apiSuccess {String} [-.hlsMode] режим HLS (used for flussonic only): "fmp4" (default for hevc support), "mpegts" (for flussonic below 21.02 version)
     * @apiSuccess {Object} [-.parking] парковка камеры, только для парковочных камер (есть обработанный кадр со свободными местами)
     * @apiSuccess {Number} -.parking.capacity общее количество мест
     * @apiSuccess {Number} -.parking.free количество свободных мест
     * @apiSuccess {String="Y-m-d H:i:s"} -.parking.processedAt время последнего расчёта
     */

    auth();

    require_once __DIR__ . "/helpers/overviewCamera.php";

    $cameras = loadBackend("cameras");
    $dvr = loadBackend("dvr");
    $parking = loadBackend("parking");

    $common = $cameras->getCameras("common");
    if ($common === false) {
        response(500, false, i18n("mobile.500"));
    }
    $candidates = array_column($common, null, "cameraId");
    $resp = [];
    $parkingCameras = [];

    if ($parking) {
        $candidates += mobile_private_camera_candidates($subscriber);
        $parkingCameras = $parking->parkingCameras(array_keys($candidates)) ?: [];
    }

    foreach ($candidates as $id => $camera) {
        if (!$camera["common"] && !isset($parkingCameras[$id])) {
            continue;
        }

        $item = mobile_overview_camera($camera, $dvr, $subscriber['subscriberId']);

        if (!$item) {
            continue;
        }

        if (isset($parkingCameras[$id])) {
            $item["parking"] = $parkingCameras[$id];
        }

        $resp[] = $item;
    }

    response(200, $resp);
