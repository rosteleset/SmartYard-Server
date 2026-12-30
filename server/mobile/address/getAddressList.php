<?php

    /**
     * @api {post} /mobile/address/getAddressList получить список адресов на главный экран
     * @apiVersion 1.0.0
     * @apiDescription При HTTP 200 и 204 заголовок ответа `RBT-Device-Id` содержит числовой идентификатор устройства текущей сессии.
     *
     * @apiGroup Address
     *
     * @apiHeader {string} authorization токен авторизации
     *
     * @apiSuccess {object[]} - массив объектов
     * @apiSuccess {integer} -.houseId идентификатор дома
     * @apiSuccess {string} -.address адрес
     * @apiSuccess {Object[]} [-.doors] замки домофонов
     * @apiSuccess {integer} -.doors.domophoneId идентификатор домофона
     * @apiSuccess {integer=0,1,2} -.doors.doorId идентификатор замка
     * @apiSuccess {integer} [-.doors.entrance] подъезд
     * @apiSuccess {string="entrance","wicket","gate","barrier"} -.doors.icon иконка замка
     * @apiSuccess {string} -.doors.name наименование замка
     * @apiSuccess {string} [-.doors.blocked] причина ограничения доступа к домофону
     * @apiSuccess {string} [-.doors.dst] номер открытия по звонку (пока не используется)
     * @apiSuccess {string} [-.doors.doorCode] код открытия двери (если нет значит выключено)
     * @apiSuccess {string="t","f"} [-.hasPlog] доступность журнала событий
     * @apiSuccess {integer} -.cctv количество видеокамер
     * @apiSuccess {object[]} [-.ext] массив объектов
     * @apiSuccess {string} -.ext.caption имя расширения (для отображения)
     * @apiSuccess {string} -.ext.icon иконка расширения (svg)
     * @apiSuccess {string} -.ext.extId идентификатор расширения
     * @apiSuccess {string="t","f"} [-.ext.highlight="f"] "подсветка" (красная точка)
     *
     * @apiErrorExample Ошибки
     * 403 требуется авторизация
     * 422 неверный формат данных
     * 404 пользователь не найден
     * 410 авторизация отозвана
     * 424 неверный токен
     */

    use backends\plog\plog;

    auth();

    $households = loadBackend("households");
    $plog = loadBackend("plog");
    $cameras = loadBackend("cameras");

    require_once __DIR__ . "/../cctv/helpers/cameraAssignments.php";

    $houses = [];

    foreach ($subscriber['flats'] as $flat) {
        $houseId = $flat['addressHouseId'];

        $house = &$houses[$houseId];
        $newHouse = !isset($house);
        $assignmentsLoaded = mobile_add_flat_cameras($house, $flat, $households);
        $flatDetail = $households->getFlat($flat['flatId']);
        if ($newHouse) {
            $house['address'] = $flat['house']['houseFull'];
        }

        $flat_plog = $flatDetail['plog'] ?? null;
        if ($plog && $flatDetail && $flat_plog != plog::ACCESS_RESTRICTED_BY_ADMIN) {
            $is_owner = ((int)$flat['role'] == 0);
            if ($flat_plog == plog::ACCESS_ALL || ($flat_plog == plog::ACCESS_OWNER_ONLY && $is_owner)) {
                $house['hasPlog'] = 't';
            } elseif ($newHouse) {
                $house['hasPlog'] = 'f';
            }
        }

        foreach ($flatDetail['entrances'] ?? [] as $entrance) {
            if (array_key_exists($entrance['entranceId'], $house['doors'])) {
                if (isset($flatDetail['openCode']) && $flatDetail['openCode'] != '00000' && !isset($house['doors'][$entrance['entranceId']]['doorCode'])) {
                    $house['doors'][$entrance['entranceId']]['doorCode'] = $flatDetail['openCode'];
                }

                continue;
            }

            $e = $households->getEntrance($entrance['entranceId']);
            if (!$e) {
                continue;
            }
            $door = [];
            $door['domophoneId'] = strval($e['domophoneId']);
            $door['doorId'] = intval($e['domophoneOutput']);
            $door['entrance'] = intval($entrance['entranceId']);
            $door['icon'] = $e['entranceType'];
            $door['name'] = $e['entrance'];
            if (!empty($flatDetail['openCode']) && $flatDetail['openCode'] != '00000') {
                $door['doorCode'] = $flatDetail['openCode'];
            }

            if ($assignmentsLoaded && $e['cameraId']) {
                $cam = $cameras->getCamera($e["cameraId"]);
                mobile_append_camera_if_missing($house['cameras'], $cam);
            }

            // TODO: проверить обработку блокировки
            //
            if ($flatDetail['autoBlock'] || $flatDetail['adminBlock']) {
                $door['blocked'] = i18n("mobile.blocked");
            }

            $house['doors'][$entrance['entranceId']] = $door;
        }
    }

    // конвертируем ассоциативные массивы в простые и удаляем лишние ключи
    foreach ($houses as $house_key => $h) {
        // count unique cameras
        $h['cameras'] = mobile_filter_available_cameras($h['cameras'] ?: [], $h['flats'], $households);
        $tempArr = array_unique(array_column($h['cameras'], 'cameraId'));
        $houses[$house_key]['cctv'] = count($tempArr);

        $doors = array_values($h['doors']);
        usort($doors, function ($a, $b) {
            $entrance_type_order = [
                "entrance" => 0,
                "wicket" => 1,
                "gate" => 2,
                "barrier" => 3,
            ];
            if ($entrance_type_order[$a['icon']] > $entrance_type_order[$b['icon']]) {
                return 1;
            }
            if ($entrance_type_order[$a['icon']] < $entrance_type_order[$b['icon']]) {
                return -1;
            }
            return $a['name'] > $b['name'];
        });
        $houses[$house_key]['doors'] = $doors;
        unset($houses[$house_key]['cameras']);
        unset($houses[$house_key]['flats']);
    }
    $result = array_values($houses);

    header("RBT-Device-Id: " . (int)$device["deviceId"]);
    if (count($result)) {
        response(200, $result);
    } else {
        response();
    }
