<?php

    /**
     * backends households namespace
     */

    namespace backends\households {

        use Exception;

        /**
         * internal.db houses class
         */

        class internal extends households {

            /**
             * @inheritDoc
             */

            function getFlat($flatId) {
                if (!checkInt($flatId)) {
                    return false;
                }

                $flat = $this->db->get("
                    select
                        house_flat_id,
                        address_house_id,
                        floor,
                        flat,
                        code,
                        plog,
                        coalesce(manual_block, 0) manual_block,
                        coalesce(admin_block, 0) admin_block,
                        coalesce(auto_block, 0) auto_block,
                        open_code,
                        auto_open,
                        white_rabbit,
                        sip_enabled,
                        sip_password,
                        last_opened,
                        cms_enabled,
                        contract,
                        login,
                        password,
                        subscribers_limit,
                        sip_alt
                    from
                        houses_flats
                    where
                        house_flat_id = $flatId
                ", false, [
                    "house_flat_id" => "flatId",
                    "address_house_id" => "houseId",
                    "floor" => "floor",
                    "flat" => "flat",
                    "code" => "code",
                    "plog" => "plog",
                    "manual_block" => "manualBlock",
                    "admin_block" => "adminBlock",
                    "auto_block" => "autoBlock",
                    "open_code" => "openCode",
                    "auto_open" => "autoOpen",
                    "white_rabbit" => "whiteRabbit",
                    "sip_enabled" => "sipEnabled",
                    "sip_password" => "sipPassword",
                    "last_opened" => "lastOpened",
                    "cms_enabled" => "cmsEnabled",
                    "contract" => "contract",
                    "login" => "login",
                    "password" => "password",
                    "subscribers_limit" => "subscribersLimit",
                    "sip_alt" => "sipAlt",
                ],
                [
                    "singlify"
                ]);

                if ($flat) {
                    $numbers = $this->getFlatPlateNumbers($flat["flatId"]);
                    $flat["cars"] = (is_array($numbers) && count($numbers) > 0) ? implode("\n", $numbers) : null;
                    $flat["licensePlates"] = $this->getFlatLicensePlates($flat["flatId"]);
                    $entrances = $this->db->get("
                        select
                            house_entrance_id,
                            house_domophone_id,
                            model,
                            apartment,
                            houses_entrances.cms as cms_name,
                            houses_entrances_cmses.cms as cms,
                            unit,
                            dozen,
                            coalesce(houses_entrances_flats.cms_levels, houses_entrances.cms_levels, '') cms_levels,
                            (select count(*) from houses_entrances_cmses where houses_entrances_cmses.house_entrance_id = houses_entrances_flats.house_entrance_id and houses_entrances_cmses.apartment = houses_entrances_flats.apartment) matrix
                        from
                            houses_entrances_flats
                                left join houses_entrances using (house_entrance_id)
                                left join houses_entrances_cmses using (house_entrance_id, apartment)
                                left join houses_domophones using (house_domophone_id)
                        where
                            house_flat_id = {$flat["flatId"]}
                    ", false, [
                        "house_entrance_id" => "entranceId",
                        "apartment" => "apartment",
                        "cms_levels" => "apartmentLevels",
                        "house_domophone_id" => "domophoneId",
                        "model" => "domophoneModel",
                        "matrix" => "matrix",
                        "model" => "domophoneModel",
                        "cms_name" => "cmsName",
                        "cms" => "cms",
                        "unit" => "unit",
                        "dozen" => "dozen",
                    ]);

                    // Compute door code availability without changing the stored code
                    $hasOpenCode = (int)$flat["openCode"] > 0;
                    $isBlocked = $flat["manualBlock"] > 0 || $flat["adminBlock"] > 0 || $flat["autoBlock"] > 0;
                    $allowOpenCodeWhenBlocked = $this->bconfig["allow_open_code_when_blocked"] ?? true;
                    $flat["openCodeActive"] = $hasOpenCode && (!$isBlocked || $allowOpenCodeWhenBlocked);

                    $flat["entrances"] = [];

                    foreach ($entrances as $e) {
                        $flat["entrances"][] = $e;
                    }
                    return $flat;
                }

                return false;
            }

            /**
             * @inheritDoc
             */

            function getFlats($by, $params) {
                $q = "";
                $p = [];

                // Attach house UUID to the result ONLY if the search is performed by house UUID and flat number,
                // because in this case the house UUID is already known and can be useful for further processing without additional queries
                // By default, house UUID is not attached to the result of getFlat() method
                $attachHouseUuid = false;

                switch ($by) {
                    case "flatIdByPrefix":
                        // houses_entrances_flats
                        $q = "
                            select
                                house_flat_id
                            from
                                houses_entrances_flats
                            where
                                house_flat_id in (
                                    select
                                        house_flat_id
                                    from
                                        houses_flats
                                    where
                                            address_house_id in (
                                            select
                                                address_house_id
                                            from
                                                houses_houses_entrances
                                            where
                                                    house_entrance_id in (
                                                    select
                                                        house_entrance_id
                                                    from
                                                        houses_entrances
                                                    where
                                                        house_domophone_id = :house_domophone_id
                                                )
                                            and
                                            prefix = :prefix
                                        )
                                )
                                and
                                apartment = :apartment
                            group by
                                    house_flat_id
                        ";
                        $p = [
                            "house_domophone_id" => $params["domophoneId"],
                            "prefix" => $params["prefix"],
                            "apartment" => $params["flatNumber"],
                        ];
                        break;

                    case "apartment":
                        // houses_entrances_flats
                        $q = "
                            select
                                house_flat_id
                            from
                                houses_entrances_flats
                            where
                                apartment = :apartment
                                and
                                house_entrance_id in (
                                    select
                                        house_entrance_id
                                    from
                                        houses_entrances
                                    where
                                        house_domophone_id = :house_domophone_id
                                )
                            group by
                                house_flat_id
                        ";
                        $p = [
                            "house_domophone_id" => $params["domophoneId"],
                            "apartment" => $params["flatNumber"],
                        ];
                        break;

                    case "code":
                        $q = "
                            select
                                house_flat_id
                            from
                                houses_flats
                            where
                                code = :code
                            group by
                                house_flat_id
                        ";
                        $p = [
                            // TODO: $params["code"] -> $params
                            "code" => $params["code"]
                        ];
                        break;

                    case "openCode":
                        $q = "
                            select
                                house_flat_id
                            from
                                houses_flats
                            where
                                open_code = :open_code
                            group by
                                house_flat_id
                        ";
                        $p = [
                            // TODO: $params["openCode"] -> $params
                            "open_code" => $params["openCode"]
                        ];
                        break;

                    case "rfId":
                        $q = "
                            select
                                house_flat_id
                            from
                                houses_flats
                            where
                                house_flat_id in (select access_to from houses_rfids where access_type = 2 and rfid = :rfid)
                            group by
                                house_flat_id
                        ";
                        $p = [
                            // TODO: $params["rfId"] -> $params
                            "rfid" => $params["rfId"]
                        ];
                        break;

                    case "subscriberRfId":
                        $q = "
                            select
                                house_flat_id
                            from
                                houses_flats
                            where
                                house_flat_id in (select house_flat_id from houses_flats_subscribers where house_subscriber_id in (select access_to from houses_rfids where access_type = 1 and rfid = :rfid))
                            group by
                                house_flat_id
                        ";
                        $p = [
                            // TODO: $params["rfId"] -> $params
                            "rfid" => $params["rfId"]
                        ];
                        break;

                    case "subscriberId":
                        $q = "
                            select
                                house_flat_id
                            from
                                houses_flats
                            where
                                house_flat_id in (select house_flat_id from houses_flats_subscribers where house_subscriber_id in (select house_subscriber_id from houses_subscribers_mobile where id = :id))
                            group by
                                house_flat_id
                        ";
                        $p = [
                            // TODO: $params["id"] -> $params
                            "id" => $params["id"]
                        ];
                        break;

                    case "deviceId":
                        $q = "
                            select
                                house_flat_id
                            from
                                houses_flats
                            where
                                house_flat_id in (select house_flat_id from houses_flats_subscribers where house_subscriber_id in (select house_subscriber_id from houses_subscribers_devices where subscriber_device_id = :subscriber_device_id))
                            group by
                                house_flat_id
                        ";
                        $p = [
                            "subscriber_device_id" => $params,
                        ];
                        break;

                    case "houseId":
                        $q = "select house_flat_id from houses_flats where address_house_id = :address_house_id  group by house_flat_id";
                        $p = [
                            "address_house_id" => $params,
                        ];
                        break;

                    case "domophoneId":
                        $q = "select house_flat_id from houses_flats left join houses_entrances_flats using (house_flat_id) left join houses_entrances using (house_entrance_id) where house_domophone_id = :house_domophone_id group by house_flat_id";
                        $p = [
                            "house_domophone_id" => $params,
                        ];
                        break;

                    case "credentials":
                        $q = "select house_flat_id from houses_flats where login = :login and password = :password group by house_flat_id";
                        $p = [
                            "login" => $params["login"],
                            "password" => $params["password"],
                        ];
                        break;

                    case "login":
                        $q = "select house_flat_id from houses_flats where login = :login group by house_flat_id";
                        $p = [
                            // TODO: $params["login"] -> $params
                            "login" => $params["login"],
                        ];
                        break;

                    case "contract":
                        $q = "select house_flat_id from houses_flats where contract = :contract group by house_flat_id";
                        $p = [
                            // TODO: $params["contract"] -> $params
                            "contract" => $params["contract"],
                        ];
                        break;

                    case "contracts":
                        if (!is_array($params)) {
                            return false;
                        }

                        $_contracts = [];

                        foreach ($params as $contract) {
                            if (is_array($contract) || is_object($contract)) {
                                return false;
                            }

                            $contract = trim((string)$contract);

                            if ($contract === "") {
                                return false;
                            }

                            $_contracts[$contract] = $contract;
                        }

                        if (!count($_contracts)) {
                            return [];
                        }

                        $contractsQueryString = implode(",", array_map([ $this->db, "quote" ], array_values($_contracts)));
                        $q = "select house_flat_id from houses_flats where contract in ($contractsQueryString) group by house_flat_id";
                        break;

                    case "notContracts":
                        if (!is_array($params)) {
                            return false;
                        }

                        $_contracts = [];

                        foreach ($params as $contract) {
                            if (is_array($contract) || is_object($contract)) {
                                return false;
                            }

                            $contract = trim((string)$contract);

                            if ($contract === "") {
                                return false;
                            }

                            $_contracts[$contract] = $contract;
                        }

                        if (!count($_contracts)) {
                            $q = "select house_flat_id from houses_flats where contract is not null and contract <> '' group by house_flat_id";
                            break;
                        }

                        $contractsQueryString = implode(",", array_map([ $this->db, "quote" ], array_values($_contracts)));
                        $q = "select house_flat_id from houses_flats where contract is not null and contract <> '' and contract not in ($contractsQueryString) group by house_flat_id";
                        break;

                    case "houseUuidFlat":
                        if (!is_array($params)) {
                            return false;
                        }

                        $pairs = [];
                        $i = 0;

                        foreach ($params as $pair) {
                            if (!is_array($pair)) {
                                return false;
                            }

                            $houseUuid = @$pair["buildingUUID"];
                            $flatNumber = @$pair["flatNumber"];

                            if (!checkStr($houseUuid) || $houseUuid === "" || !checkStr($flatNumber) || $flatNumber === "") {
                                return false;
                            }

                            $houseKey = "house_uuid_$i";
                            $flatKey = "flat_$i";

                            $pairHash = $houseUuid . "\n" . $flatNumber;
                            if (array_key_exists($pairHash, $pairs)) {
                                continue;
                            }

                            $pairs[$pairHash] = "(:$houseKey, :$flatKey)";
                            $p[$houseKey] = $houseUuid;
                            $p[$flatKey] = $flatNumber;
                            $i++;
                        }

                        if (!count($pairs)) {
                            return [];
                        }

                        $attachHouseUuid = true;
                        $q = "select houses_flats.house_flat_id, addresses_houses.house_uuid from houses_flats left join addresses_houses on houses_flats.address_house_id = addresses_houses.address_house_id where (addresses_houses.house_uuid, houses_flats.flat) in (" . implode(", ", array_values($pairs)) . ") group by houses_flats.house_flat_id, addresses_houses.house_uuid";
                        break;

                    case "car":
                        $number = is_array($params) ? ($params["number"] ?? "") : $params;
                        $country_code = is_array($params) ? ($params["countryCode"] ?? "ru") : $params;
                        $q = "
                            select
                              llf.flat_id house_flat_id
                            from
                              license_plate_numbers lpn
                              join link_lp_flat llf
                                on lpn.lp_id = llf.lp_id
                            where
                              lpn.lp_number = :number
                              and lpn.country_code = :country_code
                              and (llf.valid_from is null or llf.valid_from < now())
                              and (llf.valid_to is null or llf.valid_to > now())";
                        $p = [
                            "number" => $number,
                            "country_code" => $country_code,
                        ];
                        break;

                    case "customField":
                        $customFields = loadBackend("customFields");

                        if (!$customFields) {
                            return false;
                        }

                        $cf = $customFields->searchByValue("flat", $params["field"], $params["value"]);

                        $t = [];

                        foreach ($cf as $i) {
                            if ((int)$i) {
                                $t[] = (int)$i;
                            }
                        }

                        $t = implode(", ", array_unique($t, SORT_NUMERIC));

                        if (!$t) {
                            return false;
                        }

                        $q = "select house_flat_id from houses_flats where house_flat_id in ($t)";

                        break;
                }

                $flats = $this->db->get($q, $p);

                if ($flats) {
                    $_flats = [];
                    foreach ($flats as $flat) {
                        $_flat = $this->getFlat($flat["house_flat_id"]);
                        if (!is_array($_flat)) {
                            continue;
                        }

                        $houseUuid = @$flat["house_uuid"];
                        if ($attachHouseUuid && checkStr($houseUuid) && $houseUuid !== "") {
                            $_flat["houseUuid"] = $houseUuid;
                        }

                        $_flats[] = $_flat;
                    }
                    return $_flats;
                } else {
                    return [];
                }
            }

            /**
             * @inheritDoc
             */

            function createEntrance($houseId, $entranceType, $entrance, $lat, $lon, $shared, $plog, $prefix, $callerId, $domophoneId, $domophoneOutput, $cms, $cmsType, $cameraId, $altCamerasIds, $cmsLevels, $path) {
                if (!checkInt($houseId) || !trim($entranceType) || !trim($entrance) || !checkInt($cmsType) || !checkInt($plog)) {
                    return false;
                }

                if ((int)$shared && !(int)$prefix) {
                    return false;
                }

                if (!checkStr($callerId)) {
                    return false;
                }

                $altCamerasIds[0] = $cameraId;

                for ($i = 0; $i <= 7; $i++) {
                    if (@(int)$altCamerasIds[$i]) {
                        $entrances = $this->getEntrances("cameraId", [ "cameraId" => (int)(int)$altCamerasIds[$i]]);
                        if (count($entrances)) {
                            setLastError("doublicatedCamera");
                            return false;
                        }
                        for ($j = 0; $j <= 7; $j++) {
                            if ($i != $j && @(int)$altCamerasIds[$i] == @(int)$altCamerasIds[$j]) {
                                setLastError("doublicatedCamera");
                                return false;
                            }
                        }
                    }
                }

                $entranceId = $this->db->insert("insert into houses_entrances (entrance_type, entrance, lat, lon, shared, plog, caller_id, house_domophone_id, domophone_output, cms, cms_type, camera_id, alt_camera_id_1, alt_camera_id_2, alt_camera_id_3, alt_camera_id_4, alt_camera_id_5, alt_camera_id_6, alt_camera_id_7, cms_levels, path) values (:entrance_type, :entrance, :lat, :lon, :shared, :plog, :caller_id, :house_domophone_id, :domophone_output, :cms, :cms_type, :camera_id, :alt_camera_id_1, :alt_camera_id_2, :alt_camera_id_3, :alt_camera_id_4, :alt_camera_id_5, :alt_camera_id_6, :alt_camera_id_7, :cms_levels, :path)", [
                    ":entrance_type" => $entranceType,
                    ":entrance" => $entrance,
                    ":lat" => (float)$lat,
                    ":lon" => (float)$lon,
                    ":shared" => (int)$shared,
                    ":plog" => (int)$plog,
                    ":caller_id" => $callerId,
                    ":house_domophone_id" => (int)$domophoneId,
                    ":domophone_output" => (int)$domophoneOutput,
                    ":cms" => $cms,
                    ":cms_type" => $cmsType,
                    ":camera_id" => (int)$cameraId ?: null,
                    ":alt_camera_id_1" => @(int)$altCamerasIds[1] ?: null,
                    ":alt_camera_id_2" => @(int)$altCamerasIds[2] ?: null,
                    ":alt_camera_id_3" => @(int)$altCamerasIds[3] ?: null,
                    ":alt_camera_id_4" => @(int)$altCamerasIds[4] ?: null,
                    ":alt_camera_id_5" => @(int)$altCamerasIds[5] ?: null,
                    ":alt_camera_id_6" => @(int)$altCamerasIds[6] ?: null,
                    ":alt_camera_id_7" => @(int)$altCamerasIds[7] ?: null,
                    ":cms_levels" => $cmsLevels,
                    ":path" => (int)$path ?: null,
                ]);

                if (!$entranceId) {
                    return false;
                }

                $result = $this->db->modify("insert into houses_houses_entrances (address_house_id, house_entrance_id, prefix) values (:address_house_id, :house_entrance_id, :prefix)", [
                    ":address_house_id" => $houseId,
                    ":house_entrance_id" => $entranceId,
                    ":prefix" => $prefix,
                ]);

                return $result !== false ? $entranceId : false;
            }

            /**
             * @inheritDoc
             */

            function addEntrance($houseId, $entranceId, $prefix) {
                if (!checkInt($houseId) || !checkInt($entranceId) || !checkInt($prefix)) {
                    return false;
                }

                $r = $this->db->modify("insert into houses_houses_entrances (address_house_id, house_entrance_id, prefix) values (:address_house_id, :house_entrance_id, :prefix)", [
                    ":address_house_id" => $houseId,
                    ":house_entrance_id" => $entranceId,
                    ":prefix" => $prefix,
                ]);

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("entrance", $entranceId);
                    $queue->changed("house", $houseId);
                }

                if (!$r) {
                    setLastError("cantAddEntrance");
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            function modifyEntrance($entranceId, $houseId, $entranceType, $entrance, $lat, $lon, $shared, $plog, $prefix, $callerId, $domophoneId, $domophoneOutput, $cms, $cmsType, $cameraId, $altCamerasIds, $cmsLevels, $path) {
                if (!checkInt($entranceId) || !trim($entranceType) || !trim($entrance) || !checkInt($cmsType) || !checkInt($plog)) {
                    return false;
                }

                $shared = (int)$shared;
                $prefix = (int)$prefix;

                if ($shared && !$prefix) {
                    return false;
                }

                if (!checkStr($callerId)) {
                    return false;
                }

                $altCamerasIds[0] = $cameraId;
                for ($i = 0; $i <= 7; $i++) {
                    if (@(int)$altCamerasIds[$i]) {
                        $entrances = $this->getEntrances("cameraId", [ "cameraId" => (int)(int)$altCamerasIds[$i]]);
                        if (count($entrances) && $entrances[0]["entranceId"] != $entranceId) {
                            setLastError("doublicatedCamera");
                            return false;
                        }
                        for ($j = 0; $j <= 7; $j++) {
                            if ($i != $j && @(int)$altCamerasIds[$i] == @(int)$altCamerasIds[$j]) {
                                setLastError("doublicatedCamera");
                                return false;
                            }
                        }
                    }
                }

                if (!$shared) {
                    if ($this->db->modify("delete from houses_houses_entrances where house_entrance_id = $entranceId and address_house_id != $houseId") === false) {
                        return false;
                    }
                    $prefix = 0;
                }

                $r1 = $this->db->modify("update houses_houses_entrances set prefix = :prefix where house_entrance_id = $entranceId and address_house_id = $houseId", [
                    ":prefix" => $prefix,
                ]) !== false;

                $r2 = $this->db->modify("update houses_entrances set entrance_type = :entrance_type, entrance = :entrance, lat = :lat, lon = :lon, shared = :shared, plog = :plog, caller_id = :caller_id, house_domophone_id = :house_domophone_id, domophone_output = :domophone_output, cms = :cms, cms_type = :cms_type, camera_id = :camera_id, alt_camera_id_1 = :alt_camera_id_1, alt_camera_id_2 = :alt_camera_id_2, alt_camera_id_3 = :alt_camera_id_3, alt_camera_id_4 = :alt_camera_id_4, alt_camera_id_5 = :alt_camera_id_5, alt_camera_id_6 = :alt_camera_id_6, alt_camera_id_7 = :alt_camera_id_7, cms_levels = :cms_levels, path = :path where house_entrance_id = $entranceId", [
                    ":entrance_type" => $entranceType,
                    ":entrance" => $entrance,
                    ":lat" => (float)$lat,
                    ":lon" => (float)$lon,
                    ":shared" => $shared,
                    ":plog" => $plog,
                    ":caller_id" => $callerId,
                    ":house_domophone_id" => (int)$domophoneId,
                    ":domophone_output" => (int)$domophoneOutput,
                    ":cms" => $cms,
                    ":cms_type" => $cmsType,
                    ":camera_id" => (int)$cameraId ?: null,
                    ":alt_camera_id_1" => @(int)$altCamerasIds[1] ?: null,
                    ":alt_camera_id_2" => @(int)$altCamerasIds[2] ?: null,
                    ":alt_camera_id_3" => @(int)$altCamerasIds[3] ?: null,
                    ":alt_camera_id_4" => @(int)$altCamerasIds[4] ?: null,
                    ":alt_camera_id_5" => @(int)$altCamerasIds[5] ?: null,
                    ":alt_camera_id_6" => @(int)$altCamerasIds[6] ?: null,
                    ":alt_camera_id_7" => @(int)$altCamerasIds[7] ?: null,
                    ":cms_levels" => $cmsLevels,
                    ":path" => (int)$path ?: null,
                ]) !== false;

                if (!$cms) { // Set CMS matrix to empty...
                    $this->setCms($entranceId, []);
                } else { // ...or adjust the current matrix to the new CMS model
                    $currentCmsMatrix = $this->getCms($entranceId);

                    if ($currentCmsMatrix !== false) {
                        $configsBackend = loadBackend('configs');
                        $cmsSettings = $configsBackend->getCMSes()[$cms];
                        $cmsMatrixSettings = array_values($cmsSettings['cms']);

                        $minTens = $cmsSettings['dozen_start'];
                        $maxHundreds = array_key_last($cmsMatrixSettings);
                        $newCmsMatrix = [];

                        foreach ($currentCmsMatrix as $cmsMatrixItem) {
                            ['cms' => $hundreds, 'dozen' => $tens, 'unit' => $units] = $cmsMatrixItem;

                            if ($hundreds > $maxHundreds) {
                                continue;
                            }

                            $unitSettings = $cmsMatrixSettings[$hundreds];
                            $minUnits = array_key_first($unitSettings);
                            $maxUnits = array_key_last($unitSettings);

                            if ($units < $minUnits || $units > $maxUnits) {
                                continue;
                            }

                            $maxTens = $minTens + $unitSettings[$units] - 1;

                            if ($tens < $minTens || $tens > $maxTens) {
                                continue;
                            }

                            $newCmsMatrix[] = $cmsMatrixItem;
                        }

                        $this->setCms($entranceId, $newCmsMatrix);
                    }
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("entrance", $entranceId);
                }

                if (!$r1 || !$r2) {
                    setLastError("cantModifyEntrance");
                }

                return $r1 && $r2;
            }

            /**
             * @inheritDoc
             */

            function deleteEntrance($entranceId, $houseId) {
                if (!checkInt($houseId) || !checkInt($entranceId)) {
                    return false;
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("entrance", $entranceId);
                    $queue->changed("house", $houseId);
                }

                $r = $this->db->modify("delete from houses_houses_entrances where address_house_id = $houseId and house_entrance_id = $entranceId") !== false;
                $r = $r && $this->db->modify("delete from houses_entrances where house_entrance_id not in (select house_entrance_id from houses_houses_entrances)") !== false;
                $r = $r && $this->db->modify("delete from houses_entrances_flats where house_entrance_id not in (select house_entrance_id from houses_entrances)") !== false;

                if (!$r) {
                    setLastError("cantDeleteEntrance");
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            function addFlat($houseId, $floor, $flat, $code, $entrances, $apartmentsAndLevels, $manualBlock, $adminBlock, $openCode, $plog, $autoOpen, $whiteRabbit, $sipEnabled, $sipPassword, $sipAlt) {
                $autoOpen = (int)$autoOpen;

                if (checkInt($houseId) && trim($flat) && checkInt($manualBlock) && checkInt($adminBlock) && checkInt($whiteRabbit) && checkInt($sipEnabled) && checkInt($plog) && checkInt($autoOpen)) {

                    if ($openCode == "!") {
                        // TODO add unique check !!!
                        $openCode = 11000 + rand(0, 88999);
                    }

                    if ($openCode == "00000") {
                        $openCode = false;
                    }

                    $flatId = $this->db->insert("insert into houses_flats (address_house_id, floor, flat, code, manual_block, admin_block, open_code, plog, auto_open, white_rabbit, sip_enabled, sip_password, cms_enabled, sip_alt) values (:address_house_id, :floor, :flat, :code, :manual_block, :admin_block, :open_code, :plog, :auto_open, :white_rabbit, :sip_enabled, :sip_password, 1, :sip_alt)", [
                        ":address_house_id" => $houseId,
                        ":floor" => (int)$floor,
                        ":flat" => $flat,
                        ":code" => $code,
                        ":plog" => $plog,
                        ":manual_block" => $manualBlock,
                        ":admin_block" => $adminBlock,
                        ":open_code" => $openCode ?: '',
                        ":auto_open" => $autoOpen,
                        ":white_rabbit" => $whiteRabbit,
                        ":sip_enabled" => $sipEnabled,
                        ":sip_password" => $sipPassword,
                        ":sip_alt" => $sipAlt,
                    ]);

                    if ($flatId) {
                        for ($i = 0; $i < count($entrances); $i++) {
                            if (!checkInt($entrances[$i])) {
                                return false;
                            } else {
                                $ap = $flat;
                                $lv = "";
                                if ($apartmentsAndLevels && @$apartmentsAndLevels[$entrances[$i]]) {
                                    $ap = (int)$apartmentsAndLevels[$entrances[$i]]["apartment"];
                                    if (!$ap || $ap <= 0 || $ap > 9999) {
                                        $ap = $flat;
                                    }
                                    $lv = @$apartmentsAndLevels[$entrances[$i]]["apartmentLevels"];
                                }
                                if ($this->db->modify("insert into houses_entrances_flats (house_entrance_id, house_flat_id, apartment, cms_levels) values (:house_entrance_id, :house_flat_id, :apartment, :cms_levels)", [
                                        ":house_entrance_id" => $entrances[$i],
                                        ":house_flat_id" => $flatId,
                                        ":apartment" => $ap,
                                        ":cms_levels" => $lv,
                                    ]) === false) {
                                    return false;
                                }
                            }
                        }
                        $queue = loadBackend("queue");
                        if ($queue) {
                            $queue->changed("flat", $flatId);
                        }
                        return $flatId;
                    } else {
                        setLastError("cantAddFlat");
                        return false;
                    }
                } else {
                    setLastError("cantAddFlat");
                    return false;
                }
            }

            /**
             * @inheritDoc
             */

            function modifyFlat($flatId, $params) {
                if (checkInt($flatId)) {
                    if (array_key_exists("flat", $params) &&
                        (!is_scalar($params["flat"]) || is_bool($params["flat"]) || trim((string)$params["flat"]) === "")) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("manualBlock", $params) && !checkInt($params["manualBlock"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("adminBlock", $params) && !checkInt($params["adminBlock"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("autoBlock", $params) && !checkInt($params["autoBlock"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("whiteRabbit", $params) && !checkInt($params["whiteRabbit"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("sipEnabled", $params) && !checkInt($params["sipEnabled"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("cmsEnabled", $params) && !checkInt($params["cmsEnabled"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("code", $params) && !checkStr($params["code"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("plog", $params) && !checkInt($params["plog"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("autoOpen", $params)) {
                        $params["autoOpen"] = (int)$params["autoOpen"];
                    }

                    if (@$params["code"] == "!") {
                        $params["code"] = md5(GUIDv4());
                    }

                    if (array_key_exists("openCode", $params)) {
                        if ($params["openCode"] == "!") {
                            // TODO add unique check !!!
                            $params["openCode"] = 11000 + rand(0, 88999);
                        }

                        if ($params["openCode"] == "00000") {
                            $params["openCode"] = false;
                        }
                    }

                    if (array_key_exists("contract", $params) && !checkStr($params["contract"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("login", $params) && !checkStr($params["login"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("password", $params) && !checkStr($params["password"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if ((array_key_exists("login", $params) || array_key_exists("password", $params)) && (!$params["login"] || !$params["password"])) {
                        $params["login"] = null;
                        $params["password"] = null;
                    }

                    if (array_key_exists("floor", $params) && !is_array($params["floor"]) && trim((string)$params["floor"]) === "") {
                        $params["floor"] = 0;
                    }

                    if (array_key_exists("floor", $params) && !checkInt($params["floor"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if (array_key_exists("licensePlates", $params)) {
                        $this->modifyFlatPlateNumbers($flatId, $params["licensePlates"]);
                    } elseif (array_key_exists("cars", $params)) {
                        $this->modifyFlatPlateNumbers($flatId, $params["cars"]);
                    }

                    if (array_key_exists("subscribersLimit", $params)) {
                        if (!$params["subscribersLimit"]) {
                            $params["subscribersLimit"] = -1;
                        }
                        if (!checkInt($params["subscribersLimit"])) {
                            setLastError("invalidParams");
                            return false;
                        }
                    }

                    $mod = $this->db->modifyEx("update houses_flats set %s = :%s where house_flat_id = $flatId", [
                        "floor" => "floor",
                        "flat" => "flat",
                        "code" => "code",
                        "plog" => "plog",
                        "manual_block" => "manualBlock",
                        "admin_block" => "adminBlock",
                        "auto_block" => "autoBlock",
                        "open_code" => "openCode",
                        "auto_open" => "autoOpen",
                        "white_rabbit" => "whiteRabbit",
                        "sip_enabled" => "sipEnabled",
                        "sip_password" => "sipPassword",
                        "cms_enabled" => "cmsEnabled",
                        "contract" => "contract",
                        "login" => "login",
                        "password" => "password",
                        "subscribers_limit" => "subscribersLimit",
                        "sip_alt" => "sipAlt",
                    ], $params);

                    if ($mod !== false && array_key_exists("entrances", $params) && array_key_exists("apartmentsAndLevels", $params) && is_array($params["entrances"]) && is_array($params["apartmentsAndLevels"])) {
                        if (!array_key_exists("flat", $params)) {
                            $params["flat"] = $this->getFlat($flatId)["flat"];
                        }

                        $entrances = $params["entrances"];
                        $apartmentsAndLevels = $params["apartmentsAndLevels"];

                        if ($this->db->modify("delete from houses_entrances_flats where house_flat_id = $flatId") === false) {
                            return false;
                        }

                        for ($i = 0; $i < count($entrances); $i++) {
                            if (!checkInt($entrances[$i])) {
                                return false;
                            } else {
                                $ap = (int)$params["flat"];
                                $lv = "";

                                if ($apartmentsAndLevels && @$apartmentsAndLevels[$entrances[$i]]) {
                                    $ap = (int)$apartmentsAndLevels[$entrances[$i]]["apartment"];
                                    if (!$ap || $ap <= 0 || $ap > 9999) {
                                        $ap = (int)$params["flat"];
                                    }
                                    $lv = @$apartmentsAndLevels[$entrances[$i]]["apartmentLevels"];
                                }

                                $mod = $mod && $this->db->modify("insert into houses_entrances_flats (house_entrance_id, house_flat_id, apartment, cms_levels) values (:house_entrance_id, :house_flat_id, :apartment, :cms_levels)", [
                                    ":house_entrance_id" => $entrances[$i],
                                    ":house_flat_id" => $flatId,
                                    ":apartment" => $ap,
                                    ":cms_levels" => $lv,
                                ]);
                            }
                        }
                    }

                    $queue = loadBackend("queue");

                    if ($mod && $queue) {
                        $queue->changed("flat", $flatId);
                    }

                    return $mod;
                } else {
                    setLastError("cantModifyFlat");
                    return false;
                }
            }

            /**
             * @inheritDoc
             */

            function deleteFlat($flatId) {
                if (!checkInt($flatId)) {
                    return false;
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("flat", $flatId);
                }

                $customFields = loadBackend("customFields");

                $r = true;

                if ($customFields) {
                    $r = $customFields->deleteValues("flat", $flatId);
                }

                $r = $r && $this->db->modify("delete from link_lp_flat where flat_id = $flatId") !== false;
                $r = $r && $this->db->modify("delete from license_plate_numbers where lp_id not in (select lp_id from link_lp_flat)") !== false;
                $r = $r && $this->db->modify("delete from houses_flats where house_flat_id = $flatId") !== false;
                $r = $r && $this->db->modify("delete from houses_entrances_flats where house_flat_id not in (select house_flat_id from houses_flats)") !== false;
                $r = $r && $this->db->modify("delete from houses_flats_subscribers where house_flat_id not in (select house_flat_id from houses_flats)") !== false;
                $r = $r && $this->db->modify("delete from houses_cameras_flats where house_flat_id not in (select house_flat_id from houses_flats)") !== false;
                $r = $r && $this->db->modify("delete from houses_rfids where access_to not in (select house_flat_id from houses_flats) and access_type = 2") !== false;

                if (!$r) {
                    setLastError("cantDeleteFlat");
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            function getSharedEntrances($houseId = false) {
                if ($houseId && !checkInt($houseId)) {
                    return false;
                }

                if ($houseId) {
                    return $this->db->get("select * from (select house_entrance_id, entrance_type, entrance, (select address_house_id from houses_houses_entrances where houses_houses_entrances.house_entrance_id = houses_entrances.house_entrance_id and address_house_id <> $houseId limit 1) address_house_id from houses_entrances where shared = 1 and house_entrance_id in (select house_entrance_id from houses_houses_entrances where house_entrance_id not in (select house_entrance_id from houses_houses_entrances where address_house_id = $houseId))) as t1 where address_house_id is not null", false, [
                        "house_entrance_id" => "entranceId",
                        "entrance_type" => "entranceType",
                        "entrance" => "entrance",
                        "address_house_id" => "houseId",
                    ]);
                } else {
                    return $this->db->get("select * from (select house_entrance_id, entrance_type, entrance, (select address_house_id from houses_houses_entrances where houses_houses_entrances.house_entrance_id = houses_entrances.house_entrance_id limit 1) address_house_id from houses_entrances where shared = 1) as t1 where address_house_id is not null", false, [
                        "house_entrance_id" => "entranceId",
                        "entrance_type" => "entranceType",
                        "entrance" => "entrance",
                        "address_house_id" => "houseId",
                    ]);
                }
            }

            /**
             * @inheritDoc
             */

            function destroyEntrance($entranceId) {
                if (!checkInt($entranceId)) {
                    return false;
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("entrance", $entranceId);
                }

                $r = $this->db->modify("delete from houses_entrances where house_entrance_id = $entranceId") !== false;
                $r = $r && $this->db->modify("delete from houses_houses_entrances where house_entrance_id not in (select house_entrance_id from houses_entrances)") !== false;
                $r = $r && $this->db->modify("delete from houses_entrances_flats where house_entrance_id not in (select house_entrance_id from houses_entrances)") !== false;

                if (!$r) {
                    setLastError("cantDestroyentrance");
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            public function getCms($entranceId) {
                if (!checkInt($entranceId)) {
                    setLastError("noEntranceId");
                    return false;
                }

                return $this->db->get("select * from houses_entrances_cmses where house_entrance_id = $entranceId", false, [
                    "cms" => "cms",
                    "dozen" => "dozen",
                    "unit" => "unit",
                    "apartment" => "apartment",
                ]);
            }

            /**
             * @inheritDoc
             */

            public function setCms($entranceId, $cms) {
                if (!checkInt($entranceId)) {
                    setLastError("noEntranceId");
                    return false;
                }

                $r = $this->db->modify("delete from houses_entrances_cmses where house_entrance_id = $entranceId") !== false;

                foreach ($cms as $e) {
                    if (!checkInt($e["cms"]) || !checkInt($e["dozen"]) || !checkInt($e["unit"]) || !checkInt($e["apartment"])) {
                        setLastError("cmsError");
                        return false;
                    }

                    $r = $r && $this->db->modify("insert into houses_entrances_cmses (house_entrance_id, cms, dozen, unit, apartment) values (:house_entrance_id, :cms, :dozen, :unit, :apartment)", [
                        "house_entrance_id" => $entranceId,
                        "cms" => $e["cms"],
                        "dozen" => $e["dozen"],
                        "unit" => $e["unit"],
                        "apartment" => $e["apartment"],
                    ]);
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("entrance", $entranceId);
                }

                if (!$r) {
                    setLastError("cantSetCms");
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            public function getDomophones($by = "all", $query = -1, $withStatus = false) {
                $q = "select * from houses_domophones order by house_domophone_id";

                $p = false;

                $r = [
                    "house_domophone_id" => "domophoneId",
                    "enabled" => "enabled",
                    "model" => "model",
                    "server" => "server",
                    "url" => "url",
                    "credentials" => "credentials",
                    "dtmf" => "dtmf",
                    "first_time" => "firstTime",
                    "nat" => "nat",
                    "locks_are_open" => "locksAreOpen",
                    "comments" => "comments",
                    "name" => "name",
                    "ip" => "ip",
                    "sub_id" => "sub_id",
                    "display" => "display",
                    "video" => "video",
                    "monitoring" => "monitoring",
                    "ble_enabled" => "bleEnabled",
                    "ble_config" => "bleConfig",
                    "ext" => "ext",
                    "concierge" => "concierge",
                    "sos" => "sos",
                    "tree" => "tree",
                ];

                switch ($by) {
                    case "house":
                        $query = (int)$query;

                        $q = "
                            select * from houses_domophones where house_domophone_id in (
                                select house_domophone_id from houses_entrances where house_entrance_id in (
                                    select house_entrance_id from houses_houses_entrances where address_house_id = $query
                                ) group by house_domophone_id
                            ) order by house_domophone_id
                        ";
                        break;

                    case "entrance":
                        $query = (int)$query;

                        $q = "
                            select * from houses_domophones where house_domophone_id in (
                                select house_domophone_id from houses_entrances where house_entrance_id = $query group by house_domophone_id
                            ) order by house_domophone_id
                        ";
                        break;

                    case "flat":
                        $query = (int)$query;

                        $q = "
                            select * from houses_domophones where house_domophone_id in (
                                select house_domophone_id from houses_entrances where house_entrance_id in (
                                    select house_entrance_id from houses_entrances_flats where house_flat_id = $query
                                ) group by house_domophone_id
                            ) order by house_domophone_id
                        ";
                        break;

                    case "ip":
                        $query = long2ip(ip2long($query));

                        $q = "select * from houses_domophones where ip = '$query'";
                        break;

                    case "subId":
                        $q = "select * from houses_domophones where sub_id = :sub_id";
                        $p = ["sub_id" => (string)$query];
                        break;

                    case "subscriber":
                        $query = (int)$query;

                        $q = "
                            select * from houses_domophones where house_domophone_id in (
                                select house_domophone_id from houses_entrances where house_entrance_id in (
                                    select house_entrance_id from houses_entrances_flats where house_flat_id in (
                                        select house_flat_id from houses_flats_subscribers where house_subscriber_id = $query
                                    )
                                ) group by house_domophone_id
                            ) order by house_domophone_id
                        ";
                        break;

                    case "company":
                        $query = (int)$query;

                        $q = "
                            select * from houses_domophones where house_domophone_id in (
                                select house_domophone_id from houses_entrances where house_entrance_id in (
                                    select house_entrance_id from houses_houses_entrances where address_house_id in (
                                        select address_house_id from addresses_houses_companies where company_id = $query
                                    )
                                ) group by house_domophone_id
                            ) order by house_domophone_id
                        ";
                        break;

                    case "tree":
                        // TODO: dirty hack (typecast), need to fix!
                        $q = "select * from houses_domophones where tree like concat(:tree::character varying, '%') order by house_domophone_id";
                        $p = [
                            "tree" => $query,
                        ];
                        break;
                }

                $domophones = $this->db->get($q, $p, $r);

                foreach ($domophones as $key => $domophone) {
                    $domophones[$key]["bleConfig"] = json_decode($domophone["bleConfig"]);
                    $domophones[$key]["ext"] = $domophone["ext"] ? json_decode($domophone["ext"]) : "";
                }

                $monitoring = loadBackend("monitoring");

                if ($monitoring && $withStatus) {
                    $targetHosts = [];

                    foreach ($domophones as $domophone) {
                        $targetHosts[] = [
                            'hostId' => $domophone['domophoneId'],
                            'enabled' => $domophone['enabled'],
                            'ip' => $domophone['ip'],
                            'url' => $domophone['url'],
                        ];
                    }

                    $targetStatus = $monitoring->devicesStatus("domophone", $targetHosts);

                    if ($targetStatus) {
                        foreach ($domophones as &$domophone) {
                            $domophone["status"] = $targetStatus[$domophone["domophoneId"]]['status'];
                        }
                    }
                }

                return $domophones;
            }

            private function validBleConfig($config, array $fields): bool {
                if ($config === null || $config === []) {
                    return true;
                }

                if (!is_array($config) || count($config) !== count($fields)) {
                    return false;
                }

                foreach ($fields as $key => $field) {
                    $value = $config[$key] ?? null;

                    switch ($field['type']) {
                        case 'boolean':
                            if (!is_bool($value)) {
                                return false;
                            }
                            break;
                        case 'integer':
                            if (!is_int($value) || (isset($field['min']) && $value < $field['min'])
                                || (isset($field['max']) && $value > $field['max'])
                                || ($value - ($field['min'] ?? 0)) % ($field['step'] ?? 1) !== 0) {
                                return false;
                            }
                            break;
                        default:
                            return false;
                    }
                }
                return true;
            }

            /**
             * @inheritDoc
             */

            public function addDomophone($enabled, $model, $server, $url,  $credentials, $dtmf, $nat, $comments, $name, $display, $video, $monitoring, $bleEnabled, $ext, $concierge, $sos, $tree = '', $bleConfig = null) {
                if (!$model) {
                    setLastError("moModel");
                    return false;
                }

                $configs = loadBackend("configs");
                $models = $configs->getDomophonesModels();

                if (!@$models[$model]) {
                    setLastError("modelUnknown");
                    return false;
                }

                if (!trim($server)) {
                    setLastError("noServer");
                    return false;
                }

                if (!$this->validBleConfig($bleConfig, $models[$model]['ble']['fields'] ?? [])) {
                    setLastError("invalidBleConfig");
                    return false;
                }

                if (!trim($url)) {
                    return false;
                }

                if (in_array(trim($dtmf), [ "*", "#", "0", "1", "2", "3", "4", "5", "6", "7", "8", "9" ]) === false) {
                    setLastError("dtmf");
                    return false;
                }

                if (!checkInt($nat)) {
                    setLastError("nat");
                    return false;
                }

                if (!checkInt($monitoring)) {
                    setLastError("monitoring");
                    return false;
                }

                if (!checkStr($video)) {
                    return false;
                }

                $display = explode("\n", $display);
                $t = [];
                foreach ($display as $line) {
                    $line = trim($line);
                    if ($line) {
                        $t[] = $line;
                    }
                }
                $display = trim(implode("\n", $t));

                $domophoneId = $this->db->insert("insert into houses_domophones (enabled, model, server, url, credentials, dtmf, nat, comments, name, display, video, monitoring, ble_enabled, ble_config, ext, concierge, sos, tree) values (:enabled, :model, :server, :url, :credentials, :dtmf, :nat, :comments, :name, :display, :video, :monitoring, :ble_enabled, :ble_config, :ext, :concierge, :sos, :tree)", [
                    "enabled" => (int)$enabled,
                    "model" => $model,
                    "server" => $server,
                    "url" => $url,
                    "credentials" => $credentials,
                    "dtmf" => $dtmf,
                    "nat" => $nat,
                    "comments" => $comments,
                    "name" => $name,
                    "display" => $display ?: null,
                    "video" => $video,
                    "monitoring" => $monitoring,
                    "ble_enabled" => isset($models[$model]["ble"]) ? (int)$bleEnabled : 0,
                    "ble_config" => json_encode((object)$bleConfig),
                    "ext" => json_encode($ext),
                    "concierge" => $concierge ?: null,
                    "sos" => $sos ?: null,
                    "tree" => $tree ?: '',
                ]);

                if ($domophoneId) {
                    $queue = loadBackend("queue");
                    if ($queue) {
                        $queue->changed("domophone", $domophoneId);
                    }

                    // for SPUTNIK
                    $this->updateDeviceIds($domophoneId, $model, $url, $credentials);
                }

                return $domophoneId;
            }

            /**
             * @inheritDoc
             */

            public function modifyDomophone($domophoneId, $enabled, $model, $server, $url, $credentials, $dtmf, $firstTime, $nat, $locksAreOpen, $comments, $name, $display, $video, $monitoring, $bleEnabled, $ext, $concierge, $sos, $tree = '', $bleConfig = null) {
                if (!checkInt($domophoneId)) {
                    setLastError("noId");
                    return false;
                }

                if (!$model) {
                    setLastError("noModel");
                    return false;
                }

                if (!trim($server)) {
                    setLastError("noServer");
                    return false;
                }

                $configs = loadBackend("configs");
                $models = $configs->getDomophonesModels();

                if (!@$models[$model]) {
                    setLastError("modelUnknown");
                    return false;
                }

                if (!$this->validBleConfig($bleConfig, $models[$model]['ble']['fields'] ?? [])) {
                    setLastError("invalidBleConfig");
                    return false;
                }

                if (!trim($url)) {
                    setLastError("noUrl");
                    return false;
                }

                if (in_array(trim($dtmf), [ "*", "#", "0", "1", "2", "3", "4", "5", "6", "7", "8", "9" ]) === false) {
                    setLastError("dtmf");
                    return false;
                }

                if (!checkInt($firstTime)) {
                    setLastError("firstTime");
                    return false;
                }

                if (!checkInt($nat)) {
                    setLastError("nat");
                    return false;
                }

                if (!checkInt($monitoring)) {
                    setLastError("monitoring");
                    return false;
                }

                if (!checkInt($locksAreOpen)) {
                    setLastError("locksAreOpen");
                    return false;
                }

                if (!checkStr($video)) {
                    return false;
                }

                $display = explode("\n", $display);
                $t = [];
                foreach ($display as $line) {
                    $line = trim($line);
                    if ($line) {
                        $t[] = $line;
                    }
                }
                $display = trim(implode("\n", $t));

                $r = $this->db->modify("update houses_domophones set enabled = :enabled, model = :model, server = :server, url = :url, credentials = :credentials, dtmf = :dtmf, first_time = :first_time, nat = :nat, locks_are_open = :locks_are_open, comments = :comments, name = :name, display = :display, video = :video, monitoring = :monitoring, ble_enabled = coalesce(:ble_enabled, ble_enabled), ble_config = coalesce(cast(:ble_config as jsonb), case when model = :config_model then ble_config else '{}'::jsonb end), ext = :ext, concierge = :concierge, sos = :sos, tree = :tree where house_domophone_id = $domophoneId", [
                    "enabled" => (int)$enabled,
                    "model" => $model,
                    "server" => $server,
                    "url" => $url,
                    "credentials" => $credentials,
                    "dtmf" => $dtmf,
                    "first_time" => $firstTime,
                    "nat" => $nat,
                    "locks_are_open" => $locksAreOpen,
                    "comments" => $comments,
                    "name" => $name,
                    "display" => $display ?: null,
                    "video" => $video,
                    "monitoring" => $monitoring,
                    "ble_enabled" => !isset($models[$model]["ble"]) ? 0 : ($bleEnabled === null ? null : (int)$bleEnabled),
                    "ble_config" => $bleConfig === null ? null : json_encode((object)$bleConfig),
                    "config_model" => $model,
                    "ext" => json_encode($ext),
                    "concierge" => $concierge ?: null,
                    "sos" => $sos ?: null,
                    "tree" => $tree ?: '',
                ]);

                if ($r) {
                    $queue = loadBackend("queue");
                    if ($queue) {
                        $queue->changed("domophone", $domophoneId);
                    }

                    // for SPUTNIK
                    $this->updateDeviceIds($domophoneId, $model, $url, $credentials);
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            public function autoconfigureDomophone($domophoneId, $firstTime) {
                if (!checkInt($firstTime)) {
                    setLastError("firstTime");
                    return false;
                }

                if (!checkInt($domophoneId)) {
                    setLastError("noId");
                    return false;
                }

                $r = $this->db->modify("update houses_domophones set enabled = 1, first_time = :first_time where house_domophone_id = $domophoneId", [
                    "first_time" => $firstTime,
                ]);

                if ($r) {
                    $queue = loadBackend("queue");
                    if ($queue) {
                        $queue->changed("domophone", $domophoneId);
                    }
                }
                return $r;
            }

            /**
             * @inheritDoc
             */

            public function autoconfigDone($domophoneId) {
                if (!checkInt($domophoneId)) {
                    setLastError("noId");
                    return false;
                }

                $result = $this->db->modify("update houses_domophones set first_time = 0 where house_domophone_id = $domophoneId");
            }

            /**
             * @inheritDoc
             */

            public function deleteDomophone($domophoneId) {
                if (!checkInt($domophoneId)) {
                    setLastError("noId");
                    return false;
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("domophone", $domophoneId);
                }

                $r = $this->db->modify("delete from houses_domophones where house_domophone_id = $domophoneId") !== false;

                return $r;
            }

            /**
             * @inheritDoc
             */

            public function getDomophone($domophoneId) {
                if (!checkInt($domophoneId)) {
                    return false;
                }

                $domophone = $this->db->get("select * from houses_domophones where house_domophone_id = $domophoneId", false, [
                    "house_domophone_id" => "domophoneId",
                    "enabled" => "enabled",
                    "model" => "model",
                    "server" => "server",
                    "url" => "url",
                    "credentials" => "credentials",
                    "dtmf" => "dtmf",
                    "first_time" => "firstTime",
                    "nat" => "nat",
                    "locks_are_open" => "locksAreOpen",
                    "comments" => "comments",
                    "name" => "name",
                    "ip" => "ip",
                    "sub_id" => "sub_id",
                    "display" => "display",
                    "video" => "video",
                    "monitoring" => "monitoring",
                    "ble_enabled" => "bleEnabled",
                    "ble_config" => "bleConfig",
                    "ext" => "ext",
                    "concierge" => "concierge",
                    "sos" => "sos",
                    "tree" => "tree",
                ], [
                    "singlify"
                ]);

                if ($domophone) {
                    $monitoring = loadBackend("monitoring");

                    if ($monitoring) {
                        $targetHost = [
                            'hostId' => $domophone['domophoneId'],
                            'enabled' => $domophone['enabled'],
                            'ip' => $domophone["ip"],
                            'url' => $domophone["url"],
                        ];
                        $domophone["status"] = $monitoring->deviceStatus("domophone", $targetHost);
                    }

                    $domophone["json"] = json_decode(file_get_contents(__DIR__ . "/../../../hw/ip/domophone/models/" . $domophone["model"]), true);
                    $domophone["bleConfig"] = json_decode($domophone["bleConfig"]);
                    $domophone["ext"] = $domophone["ext"] ? json_decode($domophone["ext"]) : null;
                }

                return $domophone;
            }

            /**
             * @inheritDoc
             */

            public function getSubscribers($by, $query, $options = []) {
                $q = "";
                $p = false;

                switch ($by) {
                    case "flatId":
                        $q = "select * from houses_subscribers_mobile where house_subscriber_id in (select house_subscriber_id from houses_flats_subscribers where house_flat_id = :house_flat_id) order by id";
                        $p = [
                            "house_flat_id" => (int)$query,
                        ];
                        break;

                    case "entranceId":
                        $q = "select * from houses_subscribers_mobile where house_subscriber_id in (select house_subscriber_id from houses_flats_subscribers where house_flat_id in (select house_flat_id from houses_entrances_flats where house_entrance_id = :house_entrance_id)) order by id";
                        $p = [
                            "house_entrance_id" => (int)$query,
                        ];
                        break;

                    case "houseId":
                        $q = "select * from houses_subscribers_mobile where house_subscriber_id in (select house_subscriber_id from houses_flats_subscribers where house_flat_id in (select house_flat_id from houses_flats where address_house_id = :address_house_id)) order by id";
                        $p = [
                            "address_house_id" => (int)$query,
                        ];
                        break;

                    case "houseIds":
                        $in = str_repeat('?, ', count($query) - 1) . '?';
                        $q = "select * from houses_subscribers_mobile where house_subscriber_id in (select house_subscriber_id from houses_flats_subscribers where house_flat_id in (select house_flat_id from houses_flats where address_house_id in ($in))) order by id";
                        $p = $query;
                        break;

                    case "mobile":
                        $q = "select * from houses_subscribers_mobile where id = :id";
                        $p = [
                            "id" => $query,
                        ];
                        break;

                    case "id":
                        $q = "select * from houses_subscribers_mobile where house_subscriber_id = :house_subscriber_id";
                        $p = [
                            "house_subscriber_id" => (int)$query,
                        ];
                        break;
                }

                $subscribers = $this->db->get($q, $p, [
                    "house_subscriber_id" => "subscriberId",
                    "id" => "mobile",
                    "registered" => "registered",
                    "subscriber_name" => "subscriberName",
                    "subscriber_patronymic" => "subscriberPatronymic",
                    "subscriber_last" => "subscriberLast",
                    "subscriber_full" => "subscriberFull",
                ]);

                if (array_search("noDetail", $options) === false) {
                    $addresses = loadBackend("addresses");

                    foreach ($subscribers as &$subscriber) {
                        $flats = $this->db->get("select house_flat_id, role, flat, address_house_id from houses_flats_subscribers left join houses_flats using (house_flat_id) where house_subscriber_id = :house_subscriber_id",
                            [
                                "house_subscriber_id" => $subscriber["subscriberId"]
                            ],
                            [
                                "house_flat_id" => "flatId",
                                "role" => "role",
                                "flat" => "flat",
                                "address_house_id" => "addressHouseId",
                            ]
                        );

                        if (array_search("withoutHouses", $options) === false) {
                            foreach ($flats as &$flat) {
                                $flat["house"] = $addresses->getHouse($flat["addressHouseId"]);
                            }
                        } else {
                            foreach ($flats as &$flat) {
                                $flat["house"]["houseId"] = $flat["addressHouseId"];
                            }
                        }

                        $subscriber["flats"] = $flats;
                    }
                }

                return $subscribers;
            }

            /**
             * @inheritDoc
             */

            public function addSubscriber($mobile, $name = '', $patronymic = '', $last = '', $flatId = false, $message = false, $owner = false) {
                if (
                    !checkStr($mobile, [ "minLength" => 6, "maxLength" => 32, "validChars" => [ '+', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ] ]) ||
                    !checkStr($name, [ "maxLength" => 32 ]) ||
                    !checkStr($patronymic, [ "maxLength" => 32 ]) ||
                    !checkStr($last, [ "maxLength" => 32 ]) ||
                    !checkInt($owner) ||
                    !in_array($owner, [ 0, 1 ], true)
                ) {
                    setLastError("invalidParams");
                    return false;
                }

                $full = trim(preg_replace('/\s+/', ' ', ($last ?? '') . ' ' . ($name ?? '') . ' ' . ($patronymic ?? '')));

                $subscriberId = $this->db->get("select house_subscriber_id from houses_subscribers_mobile where id = :mobile", [
                    "mobile" => $mobile,
                ], [
                    "house_subscriber_id" => "subscriberId"
                ], [
                    "fieldlify",
                ]);

                if (!$subscriberId) {
                    $subscriberId = $this->db->insert("insert into houses_subscribers_mobile (id, subscriber_name, subscriber_patronymic, subscriber_last, subscriber_full, registered) values (:mobile, :subscriber_name, :subscriber_patronymic, :subscriber_last, :subscriber_full, :registered)", [
                        "mobile" => $mobile,
                        "subscriber_name" => $name,
                        "subscriber_patronymic" => $patronymic,
                        "subscriber_last" => $last,
                        "subscriber_full" => $full,
                        "registered" => time(),
                    ]);
                } else {
                    $this->modifySubscriber($subscriberId, [
                        "subscriberName" => $name,
                        "subscriberPatronymic" => $patronymic,
                        "subscriberLast" => $last,
                    ]);
                }

                if ($subscriberId && $flatId) {
                    if (!checkInt($flatId)) {
                        setLastError("invalidFlat");
                        return false;
                    }

                    $flat = $this->getFlat($flatId);
                    if ((int)$flat["subscribersLimit"] > 0) {
                        $already = (int)$this->db->get("select count(*) as subscribers from houses_flats_subscribers where house_flat_id = :house_flat_id", [
                            "house_flat_id" => $flatId,
                        ], [
                            "subscribers" => "subscribers",
                        ], [
                            "fieldlify"
                        ]);

                        if ($already >= (int)$flat["subscribersLimit"]) {
                            setLastError("subscribersLimitExceeded");
                            return false;
                        }
                    }

                    if ($message) {
                        $inbox = loadBackend("inbox");

                        if ($inbox) {
                            $inbox->sendMessage($subscriberId, $message['title'], $message['msg'], $action = "newAddress");
                        }
                    }

                    if (!$this->db->insert("insert into houses_flats_subscribers (house_subscriber_id, house_flat_id, role) values (:house_subscriber_id, :house_flat_id, :role)", [
                        "house_subscriber_id" => $subscriberId,
                        "house_flat_id" => $flatId,
                        "role" => $owner ? 0 : 1,
                    ])) {
                        return false;
                    }

                    $devices = $this->getDevices("subscriber", $subscriberId);

                    foreach($devices as $device) {
                        $this->setDeviceFlat($device["deviceId"], $flatId, 1);
                    }
                }

                if ($subscriberId) {
                    $queue = loadBackend("queue");
                    if ($queue) {
                        $queue->changed("subscriber", $subscriberId);
                    }
                }

                return $subscriberId;
            }

            /**
             * @inheritDoc
             */

            public function deleteSubscriber($subscriberId) {
                if (!checkInt($subscriberId)) {
                    return false;
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("subscriber", $subscriberId);
                }

                $this->db->modify("delete from houses_subscribers_devices where house_subscriber_id = $subscriberId");

                $result = $this->db->modify("delete from houses_subscribers_mobile where house_subscriber_id = $subscriberId");

                if ($result === false) {
                    return false;
                } else {
                    return $this->db->modify("delete from houses_flats_subscribers where house_subscriber_id not in (select house_subscriber_id from houses_subscribers_mobile)");
                }
            }

            /**
             * @inheritDoc
             */

            public function removeSubscriberFromFlat($flatId, $subscriberId) {
                if (!checkInt($flatId)) {
                    return false;
                }

                if (!checkInt($subscriberId)) {
                    return false;
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("flat", $flatId);
                    $queue->changed("subscriber", $subscriberId);
                }

                $devices = $this->getDevices("subscriber", $subscriberId);

                foreach ($devices as $device) {
                    $this->db->modify("delete from houses_flats_devices where subscriber_device_id = :subscriber_device_id and house_flat_id = :house_flat_id", [
                        "house_flat_id" => $flatId,
                        "subscriber_device_id" => $device["deviceId"],
                    ]);
                }

                $result = $this->db->modify("delete from houses_flats_subscribers where house_subscriber_id = :house_subscriber_id and house_flat_id = :house_flat_id", [
                    "house_flat_id" => $flatId,
                    "house_subscriber_id" => $subscriberId,
                ]);

                return $result;
            }

            /**
             * @inheritDoc
             */

            public function modifySubscriber($subscriberId, $params = []) {
                if (!checkInt($subscriberId)) {
                    return false;
                }

                if (@$params["mobile"]) {
                    if (!checkStr($params["mobile"], [ "minLength" => 6, "maxLength" => 32, "validChars" => [ '+', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ] ])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if ($this->db->modify("update houses_subscribers_mobile set id = :id where house_subscriber_id = $subscriberId", [ "id" => $params["mobile"] ]) === false) {
                        return false;
                    }
                }

                $full = '';

                if (@$params["subscriberName"] || @$params["forceNames"]) {
                    if (!checkStr($params["subscriberName"], [ "maxLength" => 32 ])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    $full = trim(preg_replace('/\s+/', ' ', ($params["subscriberLast"] ?? '') . ' ' . ($params["subscriberName"] ?? '') . ' ' . ($params["subscriberPatronymic"] ?? '')));

                    if ($this->db->modify("update houses_subscribers_mobile set subscriber_name = :subscriber_name where house_subscriber_id = $subscriberId", [ "subscriber_name" => $params["subscriberName"] ]) === false) {
                        return false;
                    }
                }

                if (@$params["subscriberPatronymic"] || @$params["forceNames"]) {
                    if (!checkStr($params["subscriberPatronymic"], [ "maxLength" => 32 ])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    $full = trim(preg_replace('/\s+/', ' ', ($params["subscriberLast"] ?? '') . ' ' . ($params["subscriberName"] ?? '') . ' ' . ($params["subscriberPatronymic"] ?? '')));

                    if ($this->db->modify("update houses_subscribers_mobile set subscriber_patronymic = :subscriber_patronymic where house_subscriber_id = $subscriberId", [ "subscriber_patronymic" => $params["subscriberPatronymic"] ]) === false) {
                        return false;
                    }
                }

                if (@$params["subscriberLast"] || @$params["forceNames"]) {
                    if (!checkStr($params["subscriberLast"], [ "maxLength" => 32 ])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    $full = trim(preg_replace('/\s+/', ' ', ($params["subscriberLast"] ?? '') . ' ' . ($params["subscriberName"] ?? '') . ' ' . ($params["subscriberPatronymic"] ?? '')));

                    if ($this->db->modify("update houses_subscribers_mobile set subscriber_last = :subscriber_last where house_subscriber_id = $subscriberId", [ "subscriber_last" => $params["subscriberLast"] ]) === false) {
                        return false;
                    }
                }

                if ($full) {
                    if ($this->db->modify("update houses_subscribers_mobile set subscriber_full = :subscriber_full where house_subscriber_id = $subscriberId", [ "subscriber_full" => $full ]) === false) {
                        return false;
                    }
                }

                $r = true;

                if (!$r) {
                    setLastError("cantModifySubscriber");
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            public function setSubscriberFlats($subscriberId, $flats, $limitCheck = false) {
                if (!checkInt($subscriberId)) {
                    setLastError("invalidParams");
                    return false;
                }

                foreach ($flats as $flatId => $flat) {
                    $_flat = $this->getFlat($flatId);

                    $already = $this->db->get("select count(*) as subscribers from houses_flats_subscribers where house_flat_id = :house_flat_id", [
                        "house_flat_id" => $flatId,
                    ], [
                        "subscribers" => "subscribers",
                    ], [
                        "fieldlify"
                    ]);

                    if ($limitCheck && (int)$_flat["subscribersLimit"] > 0 && $already >= (int)$_flat["subscribersLimit"]) {
                        setLastError("subscribersLimitExceeded");
                        return false;
                    }
                }

                if (!$this->db->modify("delete from houses_flats_subscribers where house_subscriber_id = $subscriberId")) {
                    return false;
                }

                $r = true;

                foreach ($flats as $flatId => $flat) {
                    $r = $r && $this->db->insert("insert into houses_flats_subscribers (house_subscriber_id, house_flat_id, role) values (:house_subscriber_id, :house_flat_id, :role)", [
                        "house_subscriber_id" => $subscriberId,
                        "house_flat_id" => $flatId,
                        "role" => $flat["role"] ? 0 : 1,
                    ]) !== false;
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("subscriber", $subscriberId);
                }

                if (!$r) {
                    setLastError("cantSetSubscribersFlats");
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            public function getKeys($by, $query) {
                $q = "";
                $p = false;

                if (checkInt($by) !== false && checkInt($query) !== false) {
                    $q = "select * from houses_rfids where access_to = $query and access_type = $by";
                } else {
                    switch ($by) {
                        case "flatId":
                            $q = "select * from houses_rfids where access_to = :flat_id and access_type = 2";
                            $p = [
                                "flat_id" => (int)$query,
                            ];
                            break;

                        case "rfId":
                            $q = "select * from houses_rfids where rfid = :rfid";
                            $p = [
                                "rfid" => $query,
                            ];
                            break;

                        case "keyId":
                            $q = "select * from houses_rfids where house_rfid_id = :house_rfid_id";
                            $p = [
                                "house_rfid_id" => $query,
                            ];
                            break;

                        case "subscriberId":
                            $q = "select * from houses_rfids where access_type = 1 and access_to = :house_subscriber_id";
                            $p = [
                                "house_subscriber_id" => $query,
                            ];
                            break;

                        case "subscriberMobile":
                            $q = "select * from houses_rfids where access_type = 1 and access_to in (select house_subscriber_id from houses_subscribers_mobile where id = :id)";
                            $p = [
                                "id" => $query,
                            ];
                            break;

                        case "domophoneId":
                            $addresses = loadBackend("addresses");
                            $q = "select address_house_id from houses_houses_entrances where house_entrance_id in (select house_entrance_id from houses_entrances where house_domophone_id = :domophone_id)";

                            $c = [];
                            $r = $this->db->get($q, [
                                "domophone_id" => (int)$query,
                            ], [
                                "address_house_id" => "houseId",
                            ]);

                            foreach ($r as $i) {
                                $h = $addresses->getHouse($i["houseId"]);
                                foreach ($h["companyIds"] ?? [] as $companyId) {
                                    $c[] = (int)$companyId;
                                }
                            }

                            $c = array_unique($c, SORT_NUMERIC);
                            $c = !empty($c) ? implode(",", $c) : 'NULL';

                            $q = "
                                -- type 0 (any)
                                select * from houses_rfids where access_to = 0 and access_type = 0
                                union
                                -- type 1 (subscriber)
                                select * from houses_rfids where access_to in (select house_subscriber_id from houses_flats_subscribers where house_flat_id in (select house_flat_id from houses_entrances_flats where house_entrance_id in (select house_entrance_id from houses_entrances where house_domophone_id = :domophone_id))) and access_type = 1
                                union
                                -- type 2 (flat)
                                select * from houses_rfids where access_to in (select house_flat_id from houses_entrances_flats where house_entrance_id in (select house_entrance_id from houses_entrances where house_domophone_id = :domophone_id)) and access_type = 2
                                union
                                -- type 3 (entrance)
                                select * from houses_rfids where access_to in (select house_entrance_id from houses_entrances where house_domophone_id = :domophone_id) and access_type = 3
                                union
                                -- type 4 (house)
                                select * from houses_rfids where access_to in (select address_house_id from houses_houses_entrances where house_entrance_id in (select house_entrance_id from houses_entrances where house_domophone_id = :domophone_id)) and access_type = 4
                                union
                                -- type 5 (company)
                                select * from houses_rfids where access_to in ($c) and access_type = 5
                            ";
                            $p = [
                                "domophone_id" => (int)$query,
                            ];
                            break;
                    }
                }

                return $this->db->get($q, $p, [
                    "house_rfid_id" => "keyId",
                    "rfid" => "rfId",
                    "access_type" => "accessType",
                    "access_to" => "accessTo",
                    "last_seen" => "lastSeen",
                    "comments" => "comments",
                ]);
            }

            /**
             * @inheritDoc
             */

            public function addKey($rfId, $accessType, $accessTo, $comments) {
                if (!checkInt($accessTo) || !checkInt($accessType) || !checkStr($rfId, [ "minLength" => 6, "maxLength" => 32 ]) || !checkStr($comments, [ "maxLength" => 128 ])) {
                    setLastError("invalidParams");
                    return false;
                }

                $r = $this->db->insert("insert into houses_rfids (rfid, access_type, access_to, comments) values (:rfid, :access_type, :access_to, :comments)", [
                    "rfid" => $rfId,
                    "access_type" => $accessType,
                    "access_to" => $accessTo,
                    "comments" => $comments,
                ]);

                if ($r) {
                    $queue = loadBackend("queue");
                    if ($queue) {
                        $queue->changed("key", $r);
                    }
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            public function addKeys($rfIds, $accessType, $accessTo, $comments) {
                if (
                    !is_array($rfIds) ||
                    !checkInt($accessTo) ||
                    !checkInt($accessType) ||
                    !checkStr($comments, [ "maxLength" => 128 ])
                ) {
                    setLastError("invalidParams");
                    return false;
                }

                $normalizedRfIds = [];
                foreach ($rfIds as $rfId) {
                    $rfId = trim((string)$rfId);

                    if ($rfId !== "" && !in_array($rfId, $normalizedRfIds)) {
                        $normalizedRfIds[] = $rfId;
                    }
                }

                if (!count($normalizedRfIds)) {
                    setLastError("invalidParams");
                    return false;
                }

                $r = [
                    "total" => count($normalizedRfIds),
                    "added" => [],
                    "failed" => [],
                ];

                foreach ($normalizedRfIds as $rfId) {
                    $keyId = $this->addKey($rfId, $accessType, $accessTo, $comments);

                    if ($keyId !== false) {
                        $r["added"][] = [
                            "rfId" => $rfId,
                            "keyId" => $keyId,
                        ];
                    } else {
                        $r["failed"][] = [
                            "rfId" => $rfId,
                            "error" => getLastError() ?: "unknown",
                        ];
                    }
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            public function deleteKey($keyId) {
                if (!checkInt($keyId)) {
                    setLastError("invalidParams");
                    return false;
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("key", $keyId);
                }

                return $this->db->modify("delete from houses_rfids where house_rfid_id = $keyId");
            }

            /**
             * @inheritDoc
             */

            public function modifyKey($keyId, $comments) {
                return $this->db->modify("update houses_rfids set comments = :comments where house_rfid_id = $keyId", [
                    "comments" => $comments,
                ]);
            }

            /**
             * @inheritDoc
             */

            public function lastSeenKey($rfId) {
                if (!checkStr($rfId, [ "minLength" => 6, "maxLength" => 32 ])) {
                    setLastError("invalidParams");
                    return false;
                }

                return $this->db->modify("update houses_rfids set last_seen = :last_seen where rfid = :rfid", [
                    "last_seen" => time(),
                    "rfid" => $rfId,
                ]);
            }

            /**
             * @inheritDoc
             */

            function doorOpened($flatId) {
                if (!checkInt($flatId)) {
                    setLastError("invalidParams");
                    return false;
                }

                return $this->db->modify("update houses_flats set last_opened = :now where house_flat_id = $flatId", [
                    "now" => time(),
                ]);
            }

            /**
             * @inheritDoc
             */

            function getEntrance($entranceId) {
                if (!checkInt($entranceId)) {
                    return false;
                }

                return $this->db->get("select house_entrance_id, entrance_type, entrance, lat, lon, shared, caller_id, house_domophone_id, domophone_output, cms, cms_type, camera_id, coalesce(cms_levels, '') as cms_levels, plog, path from houses_entrances where house_entrance_id = $entranceId order by entrance_type, entrance",
                    false,
                    [
                        "house_entrance_id" => "entranceId",
                        "entrance_type" => "entranceType",
                        "entrance" => "entrance",
                        "lat" => "lat",
                        "lon" => "lon",
                        "shared" => "shared",
                        "plog" => "plog",
                        "caller_id" => "callerId",
                        "house_domophone_id" => "domophoneId",
                        "domophone_output" => "domophoneOutput",
                        "cms" => "cms",
                        "cms_type" => "cmsType",
                        "camera_id" => "cameraId",
                        "cms_levels" => "cmsLevels",
                        "path" => "path",
                    ],
                    [ "singlify" ]
                );
            }

            /**
             * @inheritDoc
             */

            public function dismissToken($token) {
                return
                    $this->db->modify("update houses_subscribers_devices set push_token = null where push_token = :push_token", [ "push_token" => $token ])
                    or
                    $this->db->modify("update houses_subscribers_devices set voip_token = null where voip_token = :voip_token", [ "voip_token" => $token ]);
            }

            /**
             * @inheritDoc
             */

            function getEntrances($by, $query) {
                $where = '';
                $p = [];
                $q = '';

                switch ($by) {
                    case "domophoneId":
                        $where = "house_domophone_id = :house_domophone_id and domophone_output = :domophone_output";
                        $p = [
                            "house_domophone_id" => $query["domophoneId"],
                            "domophone_output" => $query["output"],
                        ];
                        break;

                    case "cameraId":
                        $where = "(camera_id = :camera_id or alt_camera_id_1 = :camera_id or alt_camera_id_2 = :camera_id or alt_camera_id_3 = :camera_id or alt_camera_id_4 = :camera_id or alt_camera_id_5 = :camera_id or alt_camera_id_6 = :camera_id or alt_camera_id_7 = :camera_id)";
                        $p = [
                            "camera_id" => $query["cameraId"],
                        ];
                        break;

                    case "houseId":
                        if (!checkInt($query)) {
                            return false;
                        }
                        $q = "select
                                address_house_id,
                                prefix,
                                house_entrance_id,
                                entrance_type,
                                entrance,
                                lat,
                                lon,
                                shared,
                                plog,
                                prefix,
                                caller_id,
                                house_domophone_id,
                                domophone_output,
                                cms,
                                cms_type,
                                camera_id,
                                alt_camera_id_1,
                                alt_camera_id_2,
                                alt_camera_id_3,
                                alt_camera_id_4,
                                alt_camera_id_5,
                                alt_camera_id_6,
                                alt_camera_id_7,
                                coalesce(cms_levels, '') as cms_levels,
                                path,
                                (select count(*) from houses_houses_entrances h2 where h1.house_entrance_id = h2.house_entrance_id) installed
                            from
                                houses_houses_entrances h1
                            left join houses_entrances using (house_entrance_id)
                            where
                                address_house_id = $query
                            order by
                                entrance_type,
                                entrance
                        ";
                        break;

                    case "flatId":
                        if (!checkInt($query)) {
                            return false;
                        }
                        $q = "select
                                address_house_id,
                                prefix,
                                house_entrance_id,
                                entrance_type,
                                entrance,
                                lat,
                                lon,
                                shared,
                                plog,
                                prefix,
                                caller_id,
                                house_domophone_id,
                                domophone_output,
                                cms,
                                cms_type,
                                camera_id,
                                alt_camera_id_1,
                                alt_camera_id_2,
                                alt_camera_id_3,
                                alt_camera_id_4,
                                alt_camera_id_5,
                                alt_camera_id_6,
                                alt_camera_id_7,
                                coalesce(cms_levels, '') as cms_levels,
                                path,
                                (select count(*) from houses_houses_entrances h2 where h1.house_entrance_id = h2.house_entrance_id) installed
                            from
                                houses_houses_entrances h1
                            left join houses_entrances using (house_entrance_id)
                            where
                                house_entrance_id in (select house_entrance_id from houses_entrances_flats where house_flat_id = $query)
                            order by
                                entrance_type,
                                entrance";
                        break;

                    case "domophone":
                        $domophone = false;

                        if ($query["subId"]) {
                            $domophones = $this->getDomophones("subId", $query["subId"]);
                        } else
                        if ($query["ip"]) {
                            $domophones = $this->getDomophones("ip", $query["ip"]);
                        }

                        if (!$domophones) {
                            return false;
                        }

                        $domophone = @$domophones[0];

                        if (!$domophone) {
                            return false;
                        }

                        $where = "house_domophone_id = :house_domophone_id and domophone_output = :domophone_output";
                        $p = [
                            "house_domophone_id" => $domophone["domophoneId"],
                            "domophone_output" => $query["output"],
                        ];
                        break;
                }

                if (!$q) {
                    $q = "select
                            address_house_id,
                            prefix,
                            house_entrance_id,
                            entrance_type,
                            entrance,
                            lat,
                            lon,
                            shared,
                            plog,
                            caller_id,
                            house_domophone_id,
                            domophone_output,
                            cms,
                            cms_type,
                            camera_id,
                            alt_camera_id_1,
                            alt_camera_id_2,
                            alt_camera_id_3,
                            alt_camera_id_4,
                            alt_camera_id_5,
                            alt_camera_id_6,
                            alt_camera_id_7,
                            coalesce(cms_levels, '') as cms_levels,
                            path,
                            (select count(*) from houses_houses_entrances h2 where h1.house_entrance_id = h2.house_entrance_id) installed
                        from
                            houses_entrances h1
                        left join
                            houses_houses_entrances using (house_entrance_id)
                        where
                            $where
                        order by
                            entrance_type,
                            entrance";
                }

                return $this->db->get($q,
                    $p,
                    [
                        "address_house_id" => "houseId",
                        "house_entrance_id" => "entranceId",
                        "entrance_type" => "entranceType",
                        "entrance" => "entrance",
                        "lat" => "lat",
                        "lon" => "lon",
                        "shared" => "shared",
                        "plog" => "plog",
                        "prefix" => "prefix",
                        "caller_id" => "callerId",
                        "house_domophone_id" => "domophoneId",
                        "domophone_output" => "domophoneOutput",
                        "cms" => "cms",
                        "cms_type" => "cmsType",
                        "camera_id" => "cameraId",
                        "alt_camera_id_1" => "altCameraId1",
                        "alt_camera_id_2" => "altCameraId2",
                        "alt_camera_id_3" => "altCameraId3",
                        "alt_camera_id_4" => "altCameraId4",
                        "alt_camera_id_5" => "altCameraId5",
                        "alt_camera_id_6" => "altCameraId6",
                        "alt_camera_id_7" => "altCameraId7",
                        "cms_levels" => "cmsLevels",
                        "path" => "path",
                        "installed" => "installed",
                    ]
                );
            }

            /**
             * @inheritDoc
             */

            public function getCameras($by, $params) {

                $cameras = loadBackend("cameras");

                if (!$cameras) {
                    return false;
                }

                $q = "";
                $p = false;

                switch ($by) {
                    case "id":
                        if (!checkInt($params)) {
                            return [];
                        }
                        $q = "select camera_id, null path, null path_order from cameras where camera_id = $params";
                        break;

                    case "houseId":
                        if (!checkInt($params)) {
                            return [];
                        }
                        $q = "select camera_id, path, path_order from houses_cameras_houses where address_house_id = $params";
                        break;

                    case "flatId":
                        if (!checkInt($params)) {
                            return [];
                        }
                        $q = "select camera_id, path, path_order from houses_cameras_flats where house_flat_id = $params";
                        break;

                    case "subscriberId":
                        if (!checkInt($params)) {
                            return [];
                        }
                        $q = "select camera_id, null path, null path_order from houses_cameras_subscribers where house_subscriber_id = $params";
                        break;
                }

                if ($q) {
                    $list = [];

                    $ids = $this->db->get($q, $p, [
                        "camera_id" => "cameraId",
                        "path" => "path",
                        "path_order" => "pathOrder",
                    ]);

                    if ($ids === false) {
                        return false;
                    }

                    foreach ($ids as $id) {
                        $cam = $cameras->getCamera($id["cameraId"]);
                        if ($cam) {
                            $cam["path"] = $id["path"];
                            $cam["pathOrder"] = $id["pathOrder"];
                            $list[] = $cam;
                        }
                    }

                    return $list;
                } else {
                    return [];
                }
            }

            /**
             * @inheritDoc
             */

            public function addCamera($to, $id, $cameraId) {
                switch ($to) {
                    case "house":
                        if (checkInt($id) !== false && checkInt($cameraId) !== false ) {
                            return $this->db->insert("insert into houses_cameras_houses (camera_id, address_house_id) values ($cameraId, $id)");
                        } else {
                            return false;
                        }
                    case "flat":
                        if (checkInt($id) !== false && checkInt($cameraId) !== false) {
                            return $this->db->insert("insert into houses_cameras_flats (camera_id, house_flat_id) values ($cameraId, $id)");
                        } else {
                            return false;
                        }
                    case "subscriber":
                        if (checkInt($id) !== false && checkInt($cameraId) !== false) {
                            return $this->db->insert("insert into houses_cameras_subscribers (camera_id, house_subscriber_id) values ($cameraId, $id)");
                        } else {
                            return false;
                        }
                }

                return false;
            }

            /**
             * @inheritDoc
             */

            public function unlinkCamera($from, $id, $cameraId) {
                switch ($from) {
                    case "house":
                        if (checkInt($id) !== false && checkInt($cameraId) !== false) {
                            return $this->db->modify("delete from houses_cameras_houses where camera_id = $cameraId and address_house_id = $id");
                        } else {
                            return false;
                        }
                    case "flat":
                        if (checkInt($id) !== false && checkInt($cameraId) !== false) {
                            return $this->db->modify("delete from houses_cameras_flats where camera_id = $cameraId and house_flat_id = $id");
                        } else {
                            return false;
                        }
                    case "subscriber":
                        if (checkInt($id) !== false && checkInt($cameraId) !== false) {
                            return $this->db->modify("delete from houses_cameras_subscribers where camera_id = $cameraId and house_subscriber_id = $id");
                        } else {
                            return false;
                        }
                }

                return false;
            }

            public function modifyCamera($from, $id, $cameraId, $path, $pathOrder = null) {
                if ($pathOrder !== null && $pathOrder !== "" && checkInt($pathOrder) !== false) {
                    $pathOrder = (int)$pathOrder;
                } else {
                    $pathOrder = null;
                }

                switch ($from) {
                    case "house":
                        if (checkInt($id) !== false && checkInt($cameraId) !== false) {
                            return $this->db->modify("update houses_cameras_houses set path = :path, path_order = :path_order where camera_id = $cameraId and address_house_id = $id", [
                                "path" => $path ?: null,
                                "path_order" => $pathOrder,
                            ]);
                        } else {
                            return false;
                        }
                    case "flat":
                        if (checkInt($id) !== false && checkInt($cameraId) !== false) {
                            return $this->db->modify("update houses_cameras_flats set path = :path, path_order = :path_order where camera_id = $cameraId and house_flat_id = $id", [
                                "path" => $path ?: null,
                                "path_order" => $pathOrder,
                            ]);
                        } else {
                            return false;
                        }
                }

                return false;
            }

            /**
             * @inheritDoc
             */

            public function cleanup() {
                $cameras = loadBackend("cameras");
                $addresses = loadBackend("addresses");
                $companies = loadBackend("companies");

                $n = 0;

                if ($cameras) {
                    $cl = [];

                    $cameras = $cameras->getCameras();

                    if ($cameras !== false) {
                        foreach ($cameras as $camera) {
                            $cl[] = $camera["cameraId"];
                        }
                    } else {
                        return false;
                    }

                    $hc = $this->db->get("select camera_id from houses_cameras_houses");
                    foreach ($hc as $ci) {
                        if (!in_array($ci["camera_id"], $cl)) {
                            $n += $this->db->modify("delete from houses_cameras_houses where camera_id = :camera_id", [
                                "camera_id" => $ci["camera_id"],
                            ]);
                        }
                    }

                    $fc = $this->db->get("select camera_id from houses_cameras_flats");
                    foreach ($fc as $ci) {
                        if (!in_array($ci["camera_id"], $cl)) {
                            $n += $this->db->modify("delete from houses_cameras_flats where camera_id = :camera_id", [
                                "camera_id" => $ci["camera_id"],
                            ]);
                        }
                    }

                    $sc = $this->db->get("select camera_id from houses_cameras_subscribers");
                    foreach ($sc as $ci) {
                        if (!in_array($ci["camera_id"], $cl)) {
                            $n += $this->db->modify("delete from houses_cameras_subscribers where camera_id = :camera_id", [
                                "camera_id" => $ci["camera_id"],
                            ]);
                        }
                    }

                    $ec = $this->db->get("select camera_id from houses_entrances");
                    foreach ($ec as $ci) {
                        if (!in_array($ci["camera_id"], $cl)) {
                            $n += $this->db->modify("update houses_entrances set camera_id = null where camera_id = :camera_id", [
                                "camera_id" => $ci["camera_id"],
                            ]);
                        }
                    }
                }

                if ($addresses) {
                    $hi = [];

                    $houses = $addresses->getHouses();

                    if ($houses !== false) {
                        foreach ($houses as $house) {
                            $hi[] = $house["houseId"];
                        }
                    } else {
                        return false;
                    }

                    $fl = $this->db->get("select address_house_id from houses_flats");
                    foreach ($fl as $fi) {
                        if (!in_array($fi["address_house_id"], $hi)) {
                            $n += $this->db->modify("delete from houses_flats where address_house_id = :address_house_id", [
                                "address_house_id" => $fi["address_house_id"],
                            ]);
                        }
                    }

                    $el = $this->db->get("select address_house_id from houses_houses_entrances");
                    foreach ($el as $ei) {
                        if (!in_array($ei["address_house_id"], $hi)) {
                            $n += $this->db->modify("delete from houses_houses_entrances where address_house_id = :address_house_id", [
                                "address_house_id" => $ei["address_house_id"],
                            ]);
                        }
                    }

                    $rl = $this->db->get("select access_to as address_house_id from houses_rfids where access_type = 4 group by access_to");
                    foreach ($rl as $ri) {
                        if (!in_array($ri["address_house_id"], $hi)) {
                            $n += $this->db->modify("delete from houses_rfids where access_to = :address_house_id and access_type = 4", [
                                "address_house_id" => $ri["address_house_id"],
                            ]);
                        }
                    }
                }

                if ($companies) {
                    $ol = [];

                    $companies = $companies->getCompanies();

                    if ($companies !== false) {
                        foreach ($companies as $companies) {
                            $ol[] = $companies["companyId"];
                        }
                    } else {
                        return false;
                    }

                    $rl = $this->db->get("select access_to as company_id from houses_rfids where access_type = 5 group by access_to");
                    foreach ($rl as $ri) {
                        if (!in_array($ri["company_id"], $ol)) {
                            $n += $this->db->modify("delete from houses_rfids where access_to = :company_id and access_type = 5", [
                                "company_id" => $ri["company_id"],
                            ]);
                        }
                    }
                }

                $n = $this->db->modify("delete from houses_flats_subscribers where house_flat_id not in (select house_flat_id from houses_flats)");
                $n = $this->db->modify("delete from houses_flats_subscribers where house_subscriber_id not in (select house_subscriber_id from houses_subscribers_mobile)");
                $n = $this->db->modify("delete from houses_cameras_subscribers where house_subscriber_id not in (select house_subscriber_id from houses_subscribers_mobile)");

                $n += $this->db->modify("delete from houses_entrances_flats where house_flat_id not in (select house_flat_id from houses_flats)");
                $n += $this->db->modify("delete from houses_flats_subscribers where house_flat_id not in (select house_flat_id from houses_flats)");
                $n += $this->db->modify("delete from houses_cameras_flats where house_flat_id not in (select house_flat_id from houses_flats)");

                $n += $this->db->modify("delete from houses_rfids where access_to not in (select house_subscriber_id from houses_subscribers_mobile) and access_type = 1");
                $n += $this->db->modify("delete from houses_rfids where access_to not in (select house_flat_id from houses_flats) and access_type = 2");
                $n += $this->db->modify("delete from houses_rfids where access_to not in (select house_entrance_id from houses_entrances) and access_type = 3");

                $n += $this->db->modify("delete from houses_entrances_cmses where house_entrance_id not in (select house_entrance_id from houses_entrances)");
                $n += $this->db->modify("delete from houses_houses_entrances where house_entrance_id not in (select house_entrance_id from houses_entrances)");
                $n += $this->db->modify("delete from houses_entrances where house_entrance_id not in (select house_entrance_id from houses_houses_entrances)");

                $n += $this->db->modify("delete from houses_subscribers_devices where house_subscriber_id not in (select house_subscriber_id from houses_subscribers_mobile)");
                $n += $this->db->modify("delete from houses_flats_devices where house_flat_id not in (select house_flat_id from houses_flats)");
                $n += $this->db->modify("delete from houses_flats_devices where subscriber_device_id not in (select subscriber_device_id from houses_subscribers_devices)");

                // autoclean
                if (@$this->config["backends"]["households"]["autoclean_devices_interval"]) {
                    $n += $this->db->modify("delete from houses_subscribers_devices where last_seen < " . strtotime("-" . $this->config["backends"]["households"]["autoclean_devices_interval"], time()));
                }

                // TODO: paranoidEvent (pushes)
                // clear paranoid / watchers (if flat owner/plog/watcher/rfid... settings changes)

                $n += $this->db->modify("delete from houses_flats_devices where houses_flat_device_id in (select houses_flat_device_id from houses_flats_devices left join houses_subscribers_devices using (subscriber_device_id) left join houses_flats_subscribers on houses_subscribers_devices.house_subscriber_id = houses_flats_subscribers.house_subscriber_id and houses_flats_devices.house_flat_id = houses_flats_subscribers.house_flat_id where houses_flats_subscribers.house_flat_id is null)");

                return $n;
            }

            /**
             * @inheritDoc
             */

            public function cron($part) {
                if ($part === "hourly") {
                    $this->updateDevicesIds();
                }

                if ($part === "5min") {
                    $this->cleanup();
                }

                if ($part === "minutely") {
                    $messages = $this->db->get("select * from houses_subscribers_messages limit 1024", false, [
                        "bulk_message_id" => "bulkMessageId",
                        "house_subscriber_id" => "subscriberId",
                        "title" => "title",
                        "msg" => "msg",
                        "action" => "action",
                    ]);

                    if ($messages && count($messages)) {
                        $inbox = loadBackend("inbox");

                        foreach ($messages as $message) {
                            $inbox->sendMessage($message["subscriberId"], $message["title"], $message["msg"], $message["action"]);
                            $this->db->modify("delete from houses_subscribers_messages where bulk_message_id = :bulk_message_id", [
                                "bulk_message_id" => $message["bulkMessageId"],
                            ]);
                        }
                    }
                }

                return true;
            }

            protected function updateDevicesIds() {
                $query = "select house_domophone_id, model, url, credentials from houses_domophones";
                $devices = $this->db->get($query);

                foreach ($devices as $device) {
                    [
                        'house_domophone_id' => $deviceId,
                        'model' => $model,
                        'url' => $url,
                        'credentials' => $credentials
                    ] = $device;

                    // for SPUTNIK
                    $this->updateDeviceIds($deviceId, $model, $url, $credentials);
                }
            }

            protected function updateDeviceIds($deviceId, $model, $url, $credentials) {
                if ($model === 'sputnik.json') {
                    $device = loadDevice('domophone', $model, $url, $credentials);

                    if ($device) {
                        $this->db->modify("update houses_domophones set sub_id = :sub_id where house_domophone_id = " . $deviceId, [
                            "sub_id" => $device->uuid
                        ]);
                    }
                } else {
                    $ip = gethostbyname(parse_url($url, PHP_URL_HOST));

                    if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                        $this->db->modify("update houses_domophones set ip = :ip where house_domophone_id = " . $deviceId, [
                            "ip" => $ip
                        ]);
                    }
                }
            }

            /**
             * @inheritDoc
             */

            public function cliUsage() {
                $usage = parent::cliUsage();

                if (!@$usage["rfid"]) {
                    $usage["rfid"] = [];
                }

                $usage["rfid"]["rf-import"] = [
                    "value" => "string",
                    "placeholder" => "filename.csv",
                    "params" => [
                        [
                            "house-id" => [
                                "value" => "integer",
                                "placeholder" => "id",
                            ],
                            "rf-first" => [
                                "optional" => true,
                            ],
                        ]
                    ],
                ];

                return $usage;
            }

            /**
             * @inheritDoc
             */

            public function cli($args) {
                if (array_key_exists("--rf-import", $args)) {
                    $f1 = $this->getFlats("houseId", (int)$args["--house-id"]);
                    $f2 = [];
                    foreach ($f1 as $f) {
                        $f2[$f["flat"]] = $f["flatId"];
                    }

                    if (!count($f2)) {
                        die("no flats found\n");
                    }

                    if (!file_exists($args["--rf-import"])) {
                        die("file not found\n");
                    }

                    $r1 = explode("\n", @file_get_contents($args["--rf-import"]));
                    $r2 = [];
                    foreach ($r1 as $r) {
                        $r = explode(",", $r);
                        if (array_key_exists("--rf-first", $args)) {
                            $k = trim(@$r[0]);
                            $f = trim(@$r[1]);
                        } else {
                            $f = trim(@$r[0]);
                            $k = trim(@$r[1]);
                        }
                        if ($k && $f) {
                            $r2[$k] = $f;
                        }
                    }

                    if (!count($r2)) {
                        die("no keys found\n");
                    }

                    $s = 0;
                    foreach ($r2 as $k => $f) {
                        if (@$f2[$f]) {
                            try {
                                if ($f2[$f] && $this->addKey($k, 2, $f2[$f], "imported " . date("Y-m-d H:i:s"))) {
                                    echo "$k added into flat $f\n";
                                    $s++;
                                } else {
                                    echo "error while adding $k into flat $f\n";
                                }
                            } catch (Exception $e) {
                                echo "error while adding $k into flat $f\n";
                            }
                        }
                    }

                    echo "$s key(s) imported\n";

                    exit(0);
                }

                parent::cli($args);
            }

            /**
             * @inheritDoc
             */

            public function getDevices($by, $query) {
                $q = "";
                $p = false;

                switch ($by) {
                    case "flat":
                    case "flatId":
                        $q = "select * from houses_subscribers_devices where subscriber_device_id in (select subscriber_device_id from houses_flats_devices where house_flat_id = :house_flat_id) order by subscriber_device_id";
                        $p = [
                            "house_flat_id" => (int)$query,
                        ];
                        break;

                    case "subscriber":
                        $q = "select * from houses_subscribers_devices where house_subscriber_id = :house_subscriber_id order by subscriber_device_id";
                        $p = [
                            "house_subscriber_id" => (int)$query,
                        ];
                        break;

                    case "id":
                        $q = "select * from houses_subscribers_devices where subscriber_device_id = :subscriber_device_id order by subscriber_device_id";
                        $p = [
                            "subscriber_device_id" => (int)$query,
                        ];
                        break;

                    case "deviceToken":
                        $q = "select * from houses_subscribers_devices where device_token = :device_token order by subscriber_device_id";
                        $p = [
                            "device_token" => $query,
                        ];
                        break;

                    case "authToken":
                        $q = "select * from houses_subscribers_devices where auth_token = :auth_token order by subscriber_device_id";
                        $p = [
                            "auth_token" => $query,
                        ];
                        break;
                }

                $devices = $this->db->get($q, $p, [
                    "subscriber_device_id" => "deviceId",
                    "house_subscriber_id" => "subscriberId",
                    "device_token" => "deviceToken",
                    "auth_token" => "authToken",
                    "platform" => "platform",
                    "push_token" => "pushToken",
                    "push_token_type" => "tokenType",
                    "voip_token" => "voipToken",
                    "registered" => "registered",
                    "last_seen" => "lastSeen",
                    "voip_enabled" => "voipEnabled",
                    "push_disable" => "pushDisable",
                    "money_disable" => "moneyDisable",
                    "version" => "version",
                    "ua" => "ua",
                    "bundle" => "bundle",
                ]);

                foreach ($devices as &$device) {
                    $subscriber = $this->db->get("select * from houses_subscribers_mobile where house_subscriber_id = :house_subscriber_id",
                        [
                            "house_subscriber_id" => (int)$device["subscriberId"]
                        ],
                        [
                            "house_subscriber_id" => "subscriberId",
                            "id" => "mobile",
                            "subscriber_name" => "subscriberName",
                            "subscriber_patronymic" => "subscriberPatronymic",
                        ],
                        [
                            "singlify"
                        ]
                    );
                    $flats = $this->db->get("select house_flat_id, voip_enabled, flat, address_house_id from houses_flats_devices left join houses_flats using (house_flat_id) where subscriber_device_id = :subscriber_device_id",
                        [
                            "subscriber_device_id" => $device["deviceId"]
                        ],
                        [
                            "house_flat_id" => "flatId",
                            "voip_enabled" => "voipEnabled",
                            "flat" => "flat",
                            "address_house_id" => "addressHouseId",
                        ]
                    );
                    $device["subscriber"] = $subscriber;
                    $device["flats"] = $flats;
                }

                return $devices;
            }

            /**
             * @inheritDoc
             */

            public function addDevice($subscriber, $deviceToken, $platform, $authToken) {

                if (@$this->config["backends"]["households"]["max_devices_per_mobile"] > 0) {
                    do {
                        $already = (int)$this->db->get("select count(*) as devices from houses_subscribers_devices where house_subscriber_id = :house_subscriber_id", [
                            "house_subscriber_id" => $subscriber,
                        ], [
                            "devices" => "devices",
                        ], [
                            "fieldlify",
                        ]);
                        if ($already >= (int)$this->config["backends"]["households"]["max_devices_per_mobile"]) {
                            if (@$this->config["backends"]["households"]["max_devices_per_mobile_strategy"] == "replace") {
                                $last = (int)$this->db->get("select subscriber_device_id from houses_subscribers_devices where house_subscriber_id = :house_subscriber_id order by last_seen desc limit 1", [
                                    "house_subscriber_id" => $subscriber,
                                ], [
                                    "subscriber_device_id" => "subscriberDeviceId",
                                ], [
                                    "fieldlify",
                                ]);
                                $this->db->modify("delete from houses_subscribers_devices where subscriber_device_id = :subscriber_device_id", [
                                    "subscriber_device_id" => $last,
                                ]);
                            } else {
                                return false;
                            }
                        } else {
                            break;
                        }
                    } while (true);
                }

                $deviceId = $this->db->get("
                    insert into houses_subscribers_devices (house_subscriber_id, device_token, platform, auth_token, registered, voip_enabled)
                    values (:house_subscriber_id, :device_token, :platform, :auth_token, :registered, 1)
                    returning subscriber_device_id
                ", [
                    "house_subscriber_id" => $subscriber,
                    "device_token" => trim($deviceToken),
                    "platform" => $platform,
                    "auth_token" => $authToken,
                    "registered" => time(),
                ], [], ["fieldlify", "silent"]);

                if ($deviceId <= 0) {
                    error_log("Failed to create subscriber device");
                    return false;
                }

                $flats = $this->db->get("select house_flat_id, role, flat, address_house_id from houses_flats_subscribers left join houses_flats using (house_flat_id) where house_subscriber_id = :house_subscriber_id",
                    [
                        "house_subscriber_id" => $subscriber
                    ],
                    [
                        "house_flat_id" => "flatId",
                        "role" => "role",
                        "flat" => "flat",
                        "address_house_id" => "addressHouseId",
                    ]
                );

                foreach ($flats as $flat) {
                    $this->setDeviceFlat($deviceId, $flat["flatId"], 1);
                }

                return $deviceId;
            }

            /**
             * @inheritDoc
             */

            public function modifyDevice($deviceId, $params = []) {
                global $mobile;

                if (!checkInt($deviceId)) {
                    return false;
                }

                $result = 0;

                if (@$params["authToken"]) {
                    if (!checkStr($params["authToken"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if ($this->db->modify("update houses_subscribers_devices set auth_token = :auth_token where subscriber_device_id = $deviceId", [ "auth_token" => $params["authToken"] ], ["silent"]) !== 1) {
                        setLastError("cantModifySubscriberDevice");
                        return false;
                    }
                    $result++;
                }

                if (array_key_exists("platform", $params)) {
                    if (!checkInt($params["platform"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if ($this->db->modify("update houses_subscribers_devices set platform = :platform where subscriber_device_id = $deviceId", [ "platform" => $params["platform"] ]) !== false) {
                        $result++;
                    }
                }

                if (@$params["pushToken"]) {
                    if (!checkStr($params["pushToken"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    $this->db->modify("delete from houses_subscribers_devices where push_token = :push_token and subscriber_device_id <> $deviceId", [ "push_token" => $params["pushToken"] ]);

                    if ($this->db->modify("update houses_subscribers_devices set push_token = :push_token where subscriber_device_id = $deviceId", [ "push_token" => $params["pushToken"] ]) !== false) {
                        $result++;
                    }
                }

                if (array_key_exists("tokenType", $params)) {
                    if (!checkInt($params["tokenType"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if ($this->db->modify("update houses_subscribers_devices set push_token_type = :push_token_type where subscriber_device_id = $deviceId", [ "push_token_type" => $params["tokenType"] ]) !== false) {
                        $result++;
                    }
                }

                if (@$params["voipToken"]) {
                    if (!checkStr($params["voipToken"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if ($this->db->modify("update houses_subscribers_devices set voip_token = :voip_token where subscriber_device_id = $deviceId", [ "voip_token" => $params["voipToken"] ]) !== false) {
                        $result++;
                    }
                }

                if (array_key_exists("voipEnabled", $params)) {
                    if (!checkInt($params["voipEnabled"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if ($this->db->modify("update houses_subscribers_devices set voip_enabled = :voip_enabled where subscriber_device_id = $deviceId", [ "voip_enabled" => $params["voipEnabled"] ]) !== false) {
                        $result++;
                    }
                }

                if (array_key_exists("pushDisable", $params)) {
                    if (!checkInt($params["pushDisable"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if ($this->db->modify("update houses_subscribers_devices set push_disable = :push_disable where subscriber_device_id = $deviceId", [ "push_disable" => $params["pushDisable"] ]) !== false) {
                        $result++;
                    }
                }

                if (array_key_exists("moneyDisable", $params)) {
                    if (!checkInt($params["moneyDisable"])) {
                        setLastError("invalidParams");
                        return false;
                    }

                    if ($this->db->modify("update houses_subscribers_devices set money_disable = :money_disable where subscriber_device_id = $deviceId", [ "money_disable" => $params["moneyDisable"] ]) !== false) {
                        $result++;
                    }
                }

                if (array_key_exists("flats", $params)) {
                    foreach ($params["flats"] as $flat) {
                        if (!checkInt($flat["flatId"]) || !checkInt($flat["voipEnabled"])) {
                            setLastError("invalidParams");
                            return false;
                        }
                        if ($this->setDeviceFlat($deviceId, $flat["flatId"], $flat["voipEnabled"])) {
                            $result++;
                        }
                    }
                }

                if (array_key_exists("ua", $params)) {
                    if ($this->db->modify("update houses_subscribers_devices set ua = :ua where subscriber_device_id = $deviceId", [ "ua" => $params["ua"] ]) !== false) {
                        $result++;
                    }
                }

                if (array_key_exists("ip", $params)) {
                    if ($this->db->modify("update houses_subscribers_devices set ip = :ip where subscriber_device_id = $deviceId", [ "ip" => $params["ip"] ]) !== false) {
                        $result++;
                    }
                }

                if (array_key_exists("version", $params)) {
                    if ($this->db->modify("update houses_subscribers_devices set version = :version where subscriber_device_id = $deviceId", [ "version" => $params["version"] ]) !== false) {
                        $result++;
                    }
                }

                if (array_key_exists("bundle", $params)) {
                    if ($this->db->modify("update houses_subscribers_devices set bundle = :bundle where subscriber_device_id = $deviceId", [ "bundle" => $params["bundle"] ]) !== false) {
                        $result++;
                    }
                }

                if ($mobile && $this->db->modify("update houses_subscribers_devices set last_seen = :last_seen where subscriber_device_id = $deviceId", [ "last_seen" => time() ]) !== false) {
                    $result++;
                }

                if ($result <= 0) {
                    setLastError("cantModifySubscriberDevice");
                }

                return $result > 0;
            }

            /**
             * @inheritDoc
             */

            public function deleteDevice($deviceId) {
                if (!checkInt($deviceId)) {
                    return false;
                }

                $result = $this->db->modify("delete from houses_subscribers_devices where subscriber_device_id = $deviceId");

                if ($result === false) {
                    return false;
                } else {
                    return $this->db->modify("delete from houses_flats_devices where subscriber_device_id = $deviceId");
                }
            }

            /**
             * @inheritDoc
             */

            public function setDeviceFlat($deviceId, $flatId, $voipEnabled) {
                if (!checkInt($deviceId)) {
                    setLastError("invalidParams");
                    return false;
                }

                $r = $this->db->insert("
                    INSERT INTO houses_flats_devices (subscriber_device_id, house_flat_id, voip_enabled)
                    VALUES (:subscriber_device_id, :house_flat_id, :voip_enabled)
                    ON CONFLICT (subscriber_device_id, house_flat_id)
                    DO UPDATE SET voip_enabled = :voip_enabled
                ", [
                    "subscriber_device_id" => $deviceId,
                    "house_flat_id" => $flatId,
                    "voip_enabled" => $voipEnabled ? 1 : 0,
                ]) !== false;

                if (!$r) {
                    setLastError("cantSetSubscribersFlats");
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            public function searchSubscriber($search) {
                $search = trim(preg_replace('/\s+/', ' ', $search));
                $text_search_config = $this->config["db"]["text_search_config"] ?? "simple";

                switch (@$this->config["backends"]["addresses"]["text_search_mode"]) {
                    case "trgm":
                        $query = "select * from (
                            select *, greatest(similarity(subscriber_full, :search), similarity(id, :search)) as similarity from houses_subscribers_mobile where subscriber_full % :search or id = :search
                        ) as t1 order by similarity desc, subscriber_full limit 51";
                        $params = [ "search" => $search ];
                        break;

                    case "ftsa":
                        $search = str_replace(" ", " & ", $search);

                    case "fts":
                        $query = "select * from (
                            select *, ts_rank_cd(to_tsvector('$text_search_config', subscriber_full), to_tsquery(:search)) as similarity from houses_subscribers_mobile where to_tsvector('$text_search_config', subscriber_full) @@ to_tsquery('$text_search_config', :search)
                            union
                            select *, 1 as similarity from houses_subscribers_mobile where id = :search
                        ) as t1  order by similarity, subscriber_full desc limit 51";
                        $params = [ "search" => $search ];
                        break;

                    default:
                        $tokens = explode(" ", $search);
                        $query = [];
                        $params = [];
                        for ($i = 0; $i < count($tokens); $i++) {
                            $query[] = "(subscriber_full ilike '%' || :s$i || '%')";
                            $params["s$i"] = $tokens[$i];
                        }
                        $query = implode(" and ", $query);
                        $query = "select * from (
                            select *, least(levenshtein(subscriber_full, :search), levenshtein(id, :search)) as similarity from houses_subscribers_mobile where ($query) or id = :search
                        ) as t1 order by similarity asc, subscriber_full limit 51";
                        $params["search"] = $search;
                        break;
                }

                $result = $this->db->get($query, $params, [
                    "house_subscriber_id" => "subscriberId",
                    "id" => "mobile",
                    "subscriber_name" => "subscriberName",
                    "subscriber_patronymic" => "subscriberPatronymic",
                    "subscriber_last" => "subscriberLast",
                    "subscriber_full" => "subscriberFull",
                    "similarity" => "similarity",
                ]);

                $addresses = loadBackend("addresses");

                foreach ($result as &$subscriber) {
                    $subscriber["flats"] = $this->getFlats("subscriberId", [ "id" => $subscriber["mobile"] ]);
                    foreach ($subscriber["flats"] as &$flat) {
                        $flat["house"] = $addresses->getHouse($flat["houseId"]);
                    }
                }

                return $result;
            }

            /**
             * @inheritDoc
             */

            public function searchFlat($search) {
                $byLogin = $this->getFlats("login", [ "login" => $search ]);
                $byContract = $this->getFlats("contract", [ "contract" => $search ]);

                $already = [];
                $result = [];

                foreach ($byLogin as $flat) {
                    if (!$already) {
                        $result[] = $flat;
                        $already[$flat["flatId"]] = 1;
                    }
                }

                foreach ($byContract as $flat) {
                    if (!$already) {
                        $result[] = $flat;
                        $already[$flat["flatId"]] = 1;
                    }
                }

                $addresses = loadBackend("addresses");

                foreach ($result as &$flat) {
                    $flat["house"] = $addresses->getHouse($flat["houseId"]);
                }

                return $result;
            }

            /**
             * @inheritDoc
             */

            public function searchRf($search) {
                /*
                    type 0 (any)
                    type 1 (subscriber)
                    type 2 (flat)
                    type 3 (entrance)
                    type 4 (house)
                    type 5 (company)
                */
                $rfs = $this->getKeys("rfId", $search);

                $addresses = loadBackend("addresses");
                $companies = loadBackend("companies");

                foreach ($rfs as &$key) {
                    switch ((int)$key["accessType"]) {
                        case 1:
                            $key["subscriber"] = $this->getSubscribers("id", $key["accessTo"]);

                            if (count($key["subscriber"])) {
                                $key["subscriber"] = $key["subscriber"][0];
                            } else {
                                $key["subscriber"] = false;
                            }
                            break;

                        case 2:
                            $key["flat"] = $this->getFlat($key["accessTo"]);
                            $key["house"] = $addresses->getHouse($key["flat"]["houseId"]);
                            break;

                        case 3:
                            $houses = $this->db->get("select address_house_id from houses_houses_entrances where house_entrance_id = :house_entrance_id", [
                                "house_entrance_id" => $key["accessTo"],
                            ], [
                                "address_house_id" => "houseId",
                            ]);

                            $key["entrance"] = $this->getEntrance($key["accessTo"]);

                            foreach ($houses as $h) {
                                $key["houses"][] = $addresses->getHouse($h["houseId"]);
                            }
                            break;

                        case 4:
                            $key["house"] = $addresses->getHouse($key["accessTo"]);
                            break;

                        case 5:
                            $key["company"] = $companies->getCompany($key["accessTo"]);
                            break;
                    }
                }

                return $rfs;
            }

            /**
             * @inheritDoc
             */

            function searchPath($tree, $search) {
                $search = trim(preg_replace('/\s+/', ' ', $search));

                $tokens = explode(" ", $search);
                $query = [];
                $params = [];
                for ($i = 0; $i < count($tokens); $i++) {
                    $query[] = "(house_path_name ilike '%' || :s$i || '%')";
                    $params["s$i"] = $tokens[$i];
                }
                $query = implode(" and ", $query);

                $params["house_path_tree"] = $tree;

                $nodes = $this->db->get("select house_path_id, house_path_tree, coalesce(house_path_parent, 0) house_path_parent, house_path_name, house_path_icon, coalesce(house_path_type, 'list') house_path_type, house_path_visible_for_flats, (select count (*) from houses_paths as p2 where p2.house_path_parent = p1.house_path_id) childrens from houses_paths as p1 where house_path_tree = :house_path_tree and ($query) order by house_path_name", $params, [
                    "house_path_id" => "id",
                    "house_path_tree" => "tree",
                    "house_path_parent" => "parentId",
                    "house_path_name" => "text",
                    "house_path_icon" => "icon",
                    "house_path_type" => "viewType",
                    "house_path_visible_for_flats" => "visibleForFlats",
                    "childrens" => "children",
                ]);

                $raw = [];

                foreach ($nodes as $node) {
                    if ((int)$node["parentId"]) {
                        $s = $this->getPath($node["id"], true, false, false, $tree);
                        $t = [];
                        foreach ($s as $x) {
                            if (is_array($x["children"])) {
                                $t[] = $x;
                            }
                        }
                        $raw = array_merge($t, $raw);
                    } else {
                        $raw[] = $node;
                    }
                }

                return $this->mergePaths($raw);
            }

            /**
             * @inheritDoc
             */

            function getPath($treeOrFrom, $withParents = false, $childrens = false, $selected = false, $tree = false) {
                if ($withParents) {

                    if ((int)$treeOrFrom) {
                        $node = $this->db->get("select house_path_id, house_path_tree, coalesce(house_path_parent, 0) house_path_parent, house_path_name, house_path_icon, coalesce(house_path_type, 'list') house_path_type, house_path_visible_for_flats, (select count (*) from houses_paths as p2 where p2.house_path_parent = p1.house_path_id) childrens from houses_paths as p1 where house_path_id = :house_path_id", [
                            "house_path_id" => $treeOrFrom,
                        ], [
                            "house_path_id" => "id",
                            "house_path_tree" => "tree",
                            "house_path_parent" => "parentId",
                            "house_path_name" => "text",
                            "house_path_icon" => "icon",
                            "house_path_type" => "viewType",
                            "house_path_visible_for_flats" => "visibleForFlats",
                            "childrens" => "children",
                        ], [
                            "singlify"
                        ]);
                    } else {
                        $node = false;
                    }

                    if (!$node || !count($node)) {
                        return $this->getPath($tree);
                    }

                    if ((int)$node["parentId"]) {
                        $siblings = $this->db->get("select house_path_id, house_path_tree, coalesce(house_path_parent, 0) house_path_parent, house_path_name, house_path_icon, coalesce(house_path_type, 'list') house_path_type, house_path_visible_for_flats, (select count (*) from houses_paths as p2 where p2.house_path_parent = p1.house_path_id) childrens from houses_paths as p1 where house_path_parent in (select house_path_id from houses_paths where house_path_id = :house_path_id) order by house_path_name", [
                            "house_path_id" => $node["parentId"],
                        ], [
                            "house_path_id" => "id",
                            "house_path_tree" => "tree",
                            "house_path_parent" => "parentId",
                            "house_path_name" => "text",
                            "house_path_icon" => "icon",
                            "house_path_type" => "viewType",
                            "house_path_visible_for_flats" => "visibleForFlats",
                            "childrens" => "children",
                        ]);
                    } else {
                        $siblings = $this->db->get("select house_path_id, house_path_tree, coalesce(house_path_parent, 0) house_path_parent, house_path_name, house_path_icon, coalesce(house_path_type, 'list') house_path_type, house_path_visible_for_flats, (select count (*) from houses_paths as p2 where p2.house_path_parent = p1.house_path_id) childrens from houses_paths as p1 where house_path_parent is null and house_path_tree = :house_path_tree order by house_path_name", [
                            "house_path_tree" => $node["tree"],
                        ], [
                            "house_path_id" => "id",
                            "house_path_tree" => "tree",
                            "house_path_parent" => "parentId",
                            "house_path_name" => "text",
                            "house_path_icon" => "icon",
                            "house_path_type" => "viewType",
                            "house_path_visible_for_flats" => "visibleForFlats",
                            "childrens" => "children",
                        ]);
                    }

                    foreach ($siblings as &$sibling) {
                        if ($sibling["id"] == $selected) {
                            $sibling["state"]["selected"] = true;
                        }
                        $sibling["children"] = !!(int)$sibling["children"];
                    }

                    if ($childrens && is_countable($childrens) && count($childrens)) {
                        foreach ($siblings as &$sibling) {
                            if ($sibling["id"] == $childrens[0]["parentId"]) {
                                $sibling["children"] = $childrens;
                                $sibling["state"]["opened"] = true;
                            }
                        }
                    }

                    if ($node["parentId"]) {
                        return $this->getPath($node["parentId"], true, $siblings);
                    } else {
                        return $siblings;
                    }

                    return $tree;
                } else {
                    if (is_numeric($treeOrFrom)) {
                        $siblings = $this->db->get("select house_path_id, house_path_tree, coalesce(house_path_parent, 0) house_path_parent, house_path_name, house_path_icon, coalesce(house_path_type, 'list') house_path_type, house_path_visible_for_flats, (select count (*) from houses_paths as p2 where p2.house_path_parent = p1.house_path_id) childrens from houses_paths as p1 where house_path_parent = :house_path_parent order by house_path_name", [
                            "house_path_parent" => $treeOrFrom,
                        ], [
                            "house_path_id" => "id",
                            "house_path_tree" => "tree",
                            "house_path_parent" => "parentId",
                            "house_path_name" => "text",
                            "house_path_icon" => "icon",
                            "house_path_type" => "viewType",
                            "house_path_visible_for_flats" => "visibleForFlats",
                            "childrens" => "children",
                        ]);
                    } else {
                        $siblings = $this->db->get("select house_path_id, house_path_tree, coalesce(house_path_parent, 0) house_path_parent, house_path_name, house_path_icon, coalesce(house_path_type, 'list') house_path_type, house_path_visible_for_flats, (select count (*) from houses_paths as p2 where p2.house_path_parent = p1.house_path_id) childrens from houses_paths as p1 where house_path_tree = :house_path_tree and house_path_parent is null order by house_path_name", [
                            "house_path_tree" => $treeOrFrom,
                        ], [
                            "house_path_id" => "id",
                            "house_path_tree" => "tree",
                            "house_path_parent" => "parentId",
                            "house_path_name" => "text",
                            "house_path_icon" => "icon",
                            "house_path_type" => "viewType",
                            "house_path_visible_for_flats" => "visibleForFlats",
                            "childrens" => "children",
                        ]);
                    }
                    foreach ($siblings as &$sibling) {
                        $sibling["children"] = !!(int)$sibling["children"];
                    }
                    return $siblings;
                }
            }

            /**
             * @inheritDoc
             */

            function addRootPathNode($tree, $text, $icon, $type = "list", $visibleForFlats = null) {
                if (!checkStr($tree) || !checkStr($text)) {
                    return false;
                }

                $type = in_array($type, [ "list", "map" ]) ? $type : "list";

                $visibleForFlats = trim((string)$visibleForFlats) ?: null;

                return $this->db->insert("insert into houses_paths (house_path_tree, house_path_parent, house_path_name, house_path_icon, house_path_type, house_path_visible_for_flats) values (:house_path_tree, :house_path_parent, :house_path_name, :house_path_icon, :house_path_type, :house_path_visible_for_flats)", [
                    "house_path_tree" => $tree,
                    "house_path_parent" => null,
                    "house_path_name" => $text,
                    "house_path_icon" => $icon,
                    "house_path_type" => $type,
                    "house_path_visible_for_flats" => $visibleForFlats,
                ]);
            }

            /**
             * @inheritDoc
             */

            function addPathNode($parentId, $text, $icon, $type = "list", $visibleForFlats = null) {
                if (!checkInt($parentId) || !checkStr($text)) {
                    return false;
                }

                $type = in_array($type, [ "list", "map" ]) ? $type : "list";

                $tree = $this->db->get("select house_path_tree from houses_paths where house_path_id = :parent_id", [
                    "parent_id" => (int)$parentId,
                ], [
                    "house_path_tree" => "tree",
                ], [
                    "fieldlify",
                ]);

                if ($tree) {
                    $visibleForFlats = trim((string)$visibleForFlats) ?: null;

                    return $this->db->insert("insert into houses_paths (house_path_tree, house_path_parent, house_path_name, house_path_icon, house_path_type, house_path_visible_for_flats) values (:house_path_tree, :house_path_parent, :house_path_name, :house_path_icon, :house_path_type, :house_path_visible_for_flats)", [
                        "house_path_tree" => $tree,
                        "house_path_parent" => $parentId,
                        "house_path_name" => $text,
                        "house_path_icon" => $icon,
                        "house_path_type" => $type,
                        "house_path_visible_for_flats" => $visibleForFlats,
                    ]);
                } else {
                    return false;
                }
            }

            /**
             * @inheritDoc
             */

            function modifyPathNode($nodeId, $text, $icon, $type = null, $visibleForFlats = false) {
                if (!checkInt($nodeId) || !checkStr($text)) {
                    return false;
                }

                $type = in_array($type, [ "list", "map" ]) ? $type : null;

                if ($visibleForFlats === false) {
                    return $this->db->modify("update houses_paths set house_path_name = :house_path_name, house_path_icon = :house_path_icon, house_path_type = coalesce(:house_path_type, house_path_type, 'list') where house_path_id = :house_path_id", [
                        "house_path_id" => $nodeId,
                        "house_path_name" => $text,
                        "house_path_icon" => $icon,
                        "house_path_type" => $type,
                    ]);
                }

                $visibleForFlats = trim((string)$visibleForFlats) ?: null;
                return $this->db->modify("update houses_paths set house_path_name = :house_path_name, house_path_icon = :house_path_icon, house_path_type = coalesce(:house_path_type, house_path_type, 'list'), house_path_visible_for_flats = :house_path_visible_for_flats where house_path_id = :house_path_id", [
                    "house_path_id" => $nodeId,
                    "house_path_name" => $text,
                    "house_path_icon" => $icon,
                    "house_path_type" => $type,
                    "house_path_visible_for_flats" => $visibleForFlats,
                ]);
            }

            /**
             * @inheritDoc
             */

            function getPathVisibleForFlats($nodeId) {
                if (!checkInt($nodeId)) {
                    return false;
                }

                $nodeId = (int)$nodeId;

                while ($nodeId) {
                    $node = $this->db->get("select coalesce(house_path_parent, 0) house_path_parent, house_path_visible_for_flats from houses_paths where house_path_id = :house_path_id", [
                        "house_path_id" => $nodeId,
                    ], [
                        "house_path_parent" => "parentId",
                        "house_path_visible_for_flats" => "visibleForFlats",
                    ], [
                        "singlify"
                    ]);

                    if (!$node) {
                        return false;
                    }

                    $visibleForFlats = trim((string)($node["visibleForFlats"] ?? ""));

                    if ($visibleForFlats !== "") {
                        return $visibleForFlats;
                    }

                    $nodeId = (int)$node["parentId"];
                }

                return null;
            }

            /**
             * @inheritDoc
             */

            function deletePathNode($nodeId) {
                // Move subtree cameras to the surviving parent and delete the groups atomically.
                return $this->db->modify("
                    with recursive selected_path as (
                        select house_path_id, house_path_parent
                        from houses_paths where house_path_id = :house_path_id
                    ), deleted_paths as (
                        select house_path_id from selected_path
                        union
                        select p.house_path_id
                        from houses_paths p
                        join deleted_paths d on p.house_path_parent = d.house_path_id
                    ), surviving_parent as (
                        select p.house_path_id::text as path
                        from houses_paths p
                        join selected_path s on s.house_path_parent = p.house_path_id
                        where p.house_path_id not in (select house_path_id from deleted_paths)
                    ), reset_house_cameras as (
                        update houses_cameras_houses
                        set path = (select path from surviving_parent), path_order = null
                        where path in (select house_path_id::text from deleted_paths)
                    ), reset_flat_cameras as (
                        update houses_cameras_flats
                        set path = (select path from surviving_parent), path_order = null
                        where path in (select house_path_id::text from deleted_paths)
                    )
                    delete from houses_paths
                    where house_path_id in (select house_path_id from deleted_paths)
                ", [
                    "house_path_id" => $nodeId,
                ]);
            }

            /**
             * @inheritDoc
             */

            function dedupDevices($deviceToken, $pushToken) {
                return $this->db->modify("delete from houses_subscribers_devices where push_token = :push_token and device_token <> :device_token", [
                    "push_token" => $pushToken,
                    "device_token" => $deviceToken,
                ]);
            }

            /**
             * @inheritDoc
             */

            function paranoidEvent(...$args) {
                if ((@$this->config['mobile']['events_tracking'] ?: false) === false) {
                    return false;
                }

                // TODO: paranoidEvent (pushes)

                // [minimal (?) delay]
                // rfId (rfId) from event (internal/actions/openDoor)
                // app (mobile) from mobile (mobile/addresses/openDoor)
                // face (flatId) from frs (internal/frs/callback)
                // code (code) from event (internal/actions/openDoor)

                // or (better?) [2-3 min delay]
                // all from backends/plog/processEvents

                $recognition = null;
                if (count($args) === 3 || count($args) === 4) {
                    [$entranceId, $by, $detail] = $args;
                    $recognition = $args[3] ?? null;
                    $entrance = $this->getEntrance($entranceId);
                } elseif (count($args) === 5) {
                    [$ip, $subId, $output, $by, $detail] = $args;
                    $entrance = $this->getEntrances("domophone", compact("ip", "subId", "output"))[0] ?? null;
                } else {
                    return false;
                }

                $addresses = loadBackend("addresses");
                $isdn = loadBackend("isdn");

                if (!$entrance || !$addresses || !$isdn) {
                    return false;
                }

                $paranoids = false;

                $map_event_type = [
                    "rfId" => [
                        "event_type" => "3",
                        "title" => "mobile.paranoidTitleRf",
                        "message" => "mobile.paranoidMsgRf",
                    ],
                    "app" => [
                        "event_type" => "4",
                        "title" => "mobile.paranoidTitleApp",
                        "message" => "mobile.paranoidMsgApp",
                    ],
                    "code" => [
                        "event_type" => "6",
                        "title" => "mobile.paranoidTitleCode",
                        "message" => "mobile.paranoidMsgCode",
                    ],
                    "lp" => [
                        "event_type" => "9",
                        "title" => "mobile.paranoidTitleLP",
                        "message" => "mobile.paranoidMsgLP",
                    ],
                    "face" => [
                        "event_type" => "5",
                        "title" => "mobile.paranoidTitleFace",
                        "message" => "mobile.paranoidMsgFace",
                    ],
                    "ble" => [
                        "event_type" => "10",
                        "title" => "mobile.paranoidTitleBle",
                        "message" => "mobile.paranoidMsgBle",
                    ],
                ];

                switch ($by) {
                    case "rfId":
                    case "app":
                    case "lp":
                    case "ble":
                        $paranoids = $this->db->get("
                            select * from (
                                select
                                    houses_flats.address_house_id,
                                    houses_subscribers_devices.platform,
                                    houses_subscribers_devices.push_token,
                                    houses_subscribers_devices.push_token_type,
                                    houses_subscribers_devices.ua,
                                    coalesce(houses_watchers.comments, '') comments
                                from
                                    houses_watchers
                                left join
                                    houses_flats on houses_flats.house_flat_id = houses_watchers.house_flat_id
                                left join
                                    houses_subscribers_devices on houses_subscribers_devices.subscriber_device_id = houses_watchers.subscriber_device_id
                                where
                                    event_type = :event_type and
                                    (event_detail = :detail or coalesce(event_detail, '') = '') and
                                    houses_watchers.house_flat_id in (
                                        select house_flat_id from houses_entrances_flats where house_entrance_id = :house_entrance_id
                                    )
                            ) as t
                            group by
                                address_house_id, platform, push_token, push_token_type, ua, comments
                        ", [
                            "event_type" => $map_event_type[$by]["event_type"],
                            "detail" => $detail,
                            "house_entrance_id" => $entrance["entranceId"]
                        ], [
                            "address_house_id" => "houseId",
                            "platform" => "platform",
                            "push_token" => "pushToken",
                            "push_token_type" => "tokenType",
                            "ua" => "ua",
                            "comments" => "comments",
                        ]);

                        break;

                    case "code":
                        if (!is_string($detail) && !is_int($detail)) {
                            return false;
                        }

                        $paranoids = $this->db->get("
                            with entrance_pins as (
                                select f.house_flat_id, f.address_house_id,
                                    substring(f.open_code from '^[[:space:]]*[+]?(?:[0-9]+[.]?[0-9]*|[.][0-9]+)(?:[eE][+-]?[0-9]+)?') as stored_code,
                                    substring(:detail from '^0*([1-9][0-9]*)$') as pin
                                from houses_entrances_flats ef
                                join houses_flats f using (house_flat_id)
                                where ef.house_entrance_id = :house_entrance_id
                            )
                            select distinct on (d.subscriber_device_id)
                                p.address_house_id, d.platform, d.push_token, d.push_token_type, d.ua, w.comments
                            from entrance_pins p
                            join houses_watchers w using (house_flat_id)
                            join houses_subscribers_devices d using (subscriber_device_id)
                            join houses_flats_subscribers fs on fs.house_flat_id = p.house_flat_id
                                and fs.house_subscriber_id = d.house_subscriber_id
                            where w.event_type = :event_type and d.push_token <> ''
                              and case when jsonb_path_exists(to_jsonb(p.stored_code), '$.double()', '{}', true)
                                  then trunc(p.stored_code::double precision)::text end = p.pin
                              and (coalesce(w.event_detail, '') = '' or ltrim(w.event_detail, '0') = p.pin)
                            order by d.subscriber_device_id, (coalesce(w.event_detail, '') <> '') desc, w.house_watcher_id
                        ", [
                            "event_type" => $map_event_type[$by]["event_type"],
                            "detail" => $detail,
                            "house_entrance_id" => $entrance["entranceId"],
                        ], [
                            "address_house_id" => "houseId",
                            "platform" => "platform",
                            "push_token" => "pushToken",
                            "push_token_type" => "tokenType",
                            "ua" => "ua",
                            "comments" => "comments",
                        ]);
                        break;

                    case "face":
                        $paranoids = $this->db->get("
                            select * from (
                              select
                                f.address_house_id,
                                sd.platform,
                                sd.push_token,
                                sd.push_token_type,
                                sd.ua,
                                sg.subscriber_group_name
                              from
                                link_face_subscriber_group lfsg
                                inner join subscriber_groups sg
                                  on sg.subscriber_group_id = lfsg.subscriber_group_id
                                inner join houses_subscribers_devices sd
                                  on sd.house_subscriber_id = sg.house_subscriber_id
                                inner join houses_watchers w
                                  on w.subscriber_device_id = sd.subscriber_device_id
                                  and w.event_detail = cast(lfsg.subscriber_group_id as varchar)
                                  and w.house_flat_id = sg.flat_id
                                  and w.event_type = :event_type
                                inner join houses_entrances_flats ef
                                  on ef.house_flat_id = w.house_flat_id
                                inner join houses_flats f
                                  on f.house_flat_id = sg.flat_id
                              where
                                lfsg.face_id = :face_id
                                and ef.house_entrance_id = :house_entrance_id
                            ) as t
                            group by
                              address_house_id, platform, push_token, push_token_type, ua, subscriber_group_name
                        ", [
                            "event_type" => $map_event_type[$by]["event_type"],
                            "face_id" => $detail,
                            "house_entrance_id" => $entrance["entranceId"]
                        ], [
                            "address_house_id" => "houseId",
                            "platform" => "platform",
                            "push_token" => "pushToken",
                            "push_token_type" => "tokenType",
                            "ua" => "ua",
                            "subscriber_group_name" => "comments",
                        ]);

                        break;
                }

                if ($paranoids) {
                    $liveCameraId = $entrance['cameraId'];
                    $camera = $this->getCameras("id", $recognition['cameraId'] ?? $liveCameraId)[0] ?? null;
                    $snapshot = $camera ? $this->notificationSnapshot($camera, $recognition['eventId'] ?? null, $by === 'app') : null;
                    $memfs = $snapshot ? loadBackend("memfs") : false;

                    foreach ($paranoids as $paranoid) {
                        $house = $addresses->getHouse($paranoid["houseId"]);

                        $ua = $paranoid["ua"];
                        $l = explode(",", $ua);
                        if ($l && count($l) > 1) {
                            $l = $l[0];
                        } else {
                            $l = false;
                        }

                        $hash = md5(GUIDv4());
                        if ($snapshot) {
                            if ($memfs) {
                                $memfs->putFile($hash, $snapshot);
                            } else {
                                $this->redis->setex("shot_" . $hash, 15 * 60, $snapshot);
                            }
                        }
                        if ($camera && $liveCameraId) {
                            $this->redis->setex("live_" . $hash, 3 * 60, $liveCameraId);
                        }

                        $messageDetail = $paranoid["comments"] ?: $detail;
                        if ($by === "ble") {
                            // Keep vendor-specific BLE key formats out of user-facing messages
                            $messageDetail = $paranoid["comments"] ? " (" . $paranoid["comments"] . ")" : "";
                        }

                        if (!$isdn->push([
                            "token" => $paranoid["pushToken"],
                            "type" => ((int)$paranoid["platform"] === 1) ? 0 : $paranoid["tokenType"], // force FCM for Apple for text messages
                            "timestamp" => time(),
                            "ttl" => 90,
                            "platform" => [ "android", "ios", "web" ][(int)$paranoid["platform"]],
                            "title" => i18nL($l, $map_event_type[$by]["title"]),
                            "msg" => i18nL($l, $map_event_type[$by]["message"], $house["houseFull"], $entrance["callerId"], $messageDetail),
                            "houseId" => $paranoid["houseId"],
                            "hash" => $hash,
                            "sound" => "default",
                            "pushAction" => @$this->config["backends"]["households"]["event_push_action"] ?: "paranoid",
                        ])) {
                            setLastError("pushCantBeSent");
                            return false;
                        }
                    }
                }
            }

            private function notificationSnapshot(array $camera, ?int $eventId, bool $isQr): ?string {
                if ($eventId !== null) {
                    try {
                        $frs = loadBackend('frs');
                        $frame = $frs ? $frs->getSnapshotFrs($camera, $eventId, $isQr) : null;
                        if ($frame) {
                            return $frame['image'];
                        }
                    } catch (\Throwable) {
                        error_log("Failed to fetch recognition frame for event $eventId");
                    }
                }
                return loadBackend('cameras')->getSnapshot($camera['cameraId']);
            }

            /**
             * @inheritDoc
             */

            function watch($deviceId, $flatId, $eventType, $eventDetail, $comments) {
                if (!checkInt($deviceId) || !checkInt($flatId) || !checkStr($eventType)) {
                    setLastError("invalidParams");
                    return false;
                }

                if (!trim($eventDetail)) {
                    $eventDetail = "";
                }

                if (!trim($comments)) {
                    $comments = null;
                }

                // TODO: need (?) settings for watching owner\non owner
                // TODO: can non owner watch for other subscribers or only owner can watch and set watchers?

                $flats = $this->getFlats("deviceId", $deviceId);

                foreach ($flats as $flat) {
                    if ($flat["flatId"] == $flatId) {
                        return $this->db->insert("insert into houses_watchers (subscriber_device_id, house_flat_id, event_type, event_detail, comments) values (:subscriber_device_id, :house_flat_id, :event_type, :event_detail, :comments)", [
                            "subscriber_device_id" => $deviceId,
                            "house_flat_id" => $flatId,
                            "event_type" => $eventType,
                            "event_detail" => $eventDetail,
                            "comments" => $comments,
                        ]);
                    }
                }

                return false;
            }

            /**
             * @inheritDoc
             */

            function unwatch() {
                if (func_num_args() == 1) {
                    // this variant only for webadmin or service part, not for mobile ip
                    return $this->db->modify("delete from houses_watchers where house_watcher_id = :house_watcher_id", [
                        "house_watcher_id" => (int)func_get_arg(0),
                    ]);
                } else
                if (func_num_args() == 2) {
                    return $this->db->modify("delete from houses_watchers where house_watcher_id = :house_watcher_id and subscriber_device_id = :subscriber_device_id", [
                        "house_watcher_id" => (int)func_get_arg(0),
                        "subscriber_device_id" => (int)func_get_arg(1),
                    ]);
                }
            }

            /**
             * @inheritDoc
             */

            function watchers($deviceId, $flatId = false) {
                if (!(int)$deviceId && (int)$flatId) {
                    // this variant only for webadmin or service part, not for mobile ip
                    return $this->db->get("select * from houses_watchers where house_flat_id = :house_flat_id", [
                        "house_flat_id" => $flatId,
                    ], [
                        "house_watcher_id" => "houseWatcherId",
                        "subscriber_device_id" => "deviceId",
                        "house_flat_id" => "flatId",
                        "event_type" => "eventType",
                        "event_detail" => "eventDetail",
                        "comments" => "comments",
                    ]);
                }

                if ((int)$deviceId && !(int)$flatId) {
                    return $this->db->get("select * from houses_watchers where subscriber_device_id = :subscriber_device_id", [
                        "subscriber_device_id" => $deviceId,
                    ], [
                        "house_watcher_id" => "houseWatcherId",
                        "subscriber_device_id" => "deviceId",
                        "house_flat_id" => "flatId",
                        "event_type" => "eventType",
                        "event_detail" => "eventDetail",
                        "comments" => "comments",
                    ]);
                }

                if ((int)$deviceId && (int)$flatId) {
                    return $this->db->get("select * from houses_watchers where subscriber_device_id = :subscriber_device_id and house_flat_id = :house_flat_id", [
                        "subscriber_device_id" => $deviceId,
                        "house_flat_id" => $flatId,
                    ], [
                        "house_watcher_id" => "houseWatcherId",
                        "subscriber_device_id" => "deviceId",
                        "house_flat_id" => "flatId",
                        "event_type" => "eventType",
                        "event_detail" => "eventDetail",
                        "comments" => "comments",
                    ]);
                }

                return false;
            }

            /**
             * @inheritDoc
             */

            public function broadcast($by, $query, $title, $msg, $action = "inbox") {
                if ($by == "houseId") {
                    $by = "houseIds";
                    $query = [ $query ];
                }

                $subscribers = $this->getSubscribers($by, $query, [ "noDetail" ]);

                foreach ($subscribers as $subscriber) {
                    $this->db->insert("insert into houses_subscribers_messages (house_subscriber_id, title, msg, action) values (:house_subscriber_id, :title, :msg, :action)", [
                        "house_subscriber_id" => $subscriber["subscriberId"],
                        "title" => $title,
                        "msg" => $msg,
                        "action" => $action,
                    ], [
                        "silent"
                    ]);
                }

                return true;
            }

            /**
             * Resolve an explicit address scope without loading subscriber lists into PHP.
             * The alternative parent links also cover cities directly under regions,
             * settlements directly under areas, and houses without a street.
             */

            private function addressBroadcastRecipients($by, $query) {
                $scopes = [
                    "regionId" => [ "regions", "region", "r" ],
                    "areaId" => [ "areas", "area", "a" ],
                    "cityId" => [ "cities", "city", "c" ],
                    "settlementId" => [ "settlements", "settlement", "s" ],
                    "streetId" => [ "streets", "street", "st" ],
                    "houseId" => [ "houses", "house", "h" ],
                ];
                $params = [];
                $where = "";

                if ($by === "all") {
                    if (!in_array($query, [ null, 0, "0" ], true)) {
                        setLastError("invalidParams");
                        return false;
                    }
                } else {
                    if (!is_string($by) || !isset($scopes[$by]) ||
                        (!is_int($query) && !is_string($query)) ||
                        !preg_match('/^[1-9][0-9]*$/D', (string)$query) ||
                        filter_var($query, FILTER_VALIDATE_INT, [ "options" => [ "min_range" => 1, "max_range" => 2147483647 ] ]) === false) {
                        setLastError("invalidParams");
                        return false;
                    }

                    [ $table, $object, $alias ] = $scopes[$by];
                    $params["address_id"] = (int)$query;
                    $node = $this->db->get("select address_{$object}_id from addresses_{$table} where address_{$object}_id = :address_id", $params);
                    if ($node === false) {
                        return false;
                    }
                    if (!$node) {
                        setLastError("invalidParams");
                        return false;
                    }
                    $where = "where {$alias}.address_{$object}_id = :address_id";
                }

                $sql = "
                    select distinct mobile.house_subscriber_id
                    from houses_subscribers_mobile mobile
                    join houses_flats_subscribers fs on fs.house_subscriber_id = mobile.house_subscriber_id
                    join houses_flats f on f.house_flat_id = fs.house_flat_id
                    join addresses_houses h on h.address_house_id = f.address_house_id
                ";

                if ($by !== "all" && $by !== "houseId") {
                    $joins = [
                        "streetId" => "left join addresses_streets st on st.address_street_id = h.address_street_id",
                        "settlementId" => "left join addresses_settlements s on s.address_settlement_id = h.address_settlement_id or s.address_settlement_id = st.address_settlement_id",
                        "cityId" => "left join addresses_cities c on c.address_city_id = st.address_city_id or c.address_city_id = s.address_city_id",
                        "areaId" => "left join addresses_areas a on a.address_area_id = c.address_area_id or a.address_area_id = s.address_area_id",
                        "regionId" => "left join addresses_regions r on r.address_region_id = c.address_region_id or r.address_region_id = a.address_region_id",
                    ];
                    foreach ($joins as $scope => $join) {
                        $sql .= $join . "\n";
                        if ($scope === $by) {
                            break;
                        }
                    }
                }

                return [ $sql . $where, $params ];
            }

            /**
             * @inheritDoc
             */

            public function getAddressBroadcastRecipientCount($by, $query) {
                $recipients = $this->addressBroadcastRecipients($by, $query);
                if ($recipients === false) {
                    return false;
                }

                [ $sql, $params ] = $recipients;
                $result = $this->db->get("select count(*) as recipients from ($sql) audience", $params);
                return $result === false ? false : (int)$result[0]["recipients"];
            }

            /**
             * @inheritDoc
             */

            public function queueAddressBroadcast($by, $query, $title, $msg, $action = "inbox") {
                if (!is_string($title) || trim($title) === "" || !is_string($msg) || trim($msg) === "" ||
                    !in_array($action, [ "inbox", "money" ], true)) {
                    setLastError("invalidParams");
                    return false;
                }

                $recipients = $this->addressBroadcastRecipients($by, $query);
                if ($recipients === false) {
                    return false;
                }

                [ $sql, $params ] = $recipients;
                $params["title"] = $title;
                $params["msg"] = $msg;
                $params["action"] = $action;

                return $this->db->modify("
                    insert into houses_subscribers_messages (house_subscriber_id, title, msg, action)
                    select audience.house_subscriber_id, :title, :msg, :action
                    from ($sql) audience
                    order by audience.house_subscriber_id
                    on conflict (house_subscriber_id, title, msg, action) do nothing
                ", $params);
            }

            /**
             * @inheritDoc
             */

            public function addLeaf($parent, $newName) {
                if (!checkStr($newName)) {
                    setLastError("invalidParams");
                    return false;
                }

                $tree = $this->db->get("select * from houses_devices_tree");

                $depth = count(explode(".", $parent));

                $newLeaf = 0;

                $f = false;

                if ($parent) {
                    foreach ($tree as $leaf) {
                        if (substr($leaf["tree"], 0, strlen($parent)) == $parent) {
                            $f = true;
                            break;
                        }
                    }
                } else {
                    $f = true;
                }

                if (!$f) {
                    setLastError("parentNotFound");
                    return false;
                }

                foreach ($tree as $leaf) {
                    $name = $leaf["name"];
                    $leaf = $leaf["tree"];
                    $ct = explode(".", $leaf);
                    if (count($ct) == $depth + 1) {
                        if ($name == $newName) {
                            return false;
                        }
                        if ($newLeaf < $ct[count($ct) - 2]) {
                            $newLeaf = $ct[count($ct) - 2];
                        }
                    }
                }

                $newLeaf++;

                $tree = $parent . $newLeaf . '.';

                $this->db->modify("insert into houses_devices_tree (tree, name) values (:tree, :name)", [
                    "tree" => $tree,
                    "name" => $newName,
                ]);

                return $tree;
            }

            /**
             * @inheritDoc
             */

            public function modifyLeaf($tree, $name) {
                if (!checkStr($tree) || !checkStr($name)) {
                    setLastError("invalidParams");
                    return false;
                }

                return $this->db->modify("update houses_devices_tree set name = :name where tree = :tree", [
                    "tree" => $tree,
                    "name" => $name,
                ]);
            }

            /**
             * @inheritDoc
             */

            public function deleteTree($tree) {
                if (!checkStr($tree)) {
                    setLastError("invalidParams");
                    return false;
                }

                $leafs = $this->db->get("select * from houses_devices_tree");

                $c = 0;

                foreach ($leafs as $leaf) {
                    if (substr($leaf["tree"], 0, strlen($tree)) == $tree) {
                        $c += $this->db->modify("delete from houses_devices_tree where tree = :tree", [
                            "tree" => $leaf["tree"],
                        ]);
                    }
                }

                return $c;
            }

            /**
             * @inheritDoc
             */

            public function getTree() {
                return $this->db->get("select * from houses_devices_tree");
            }

            public function addSubscriberGroup($subscriberId, $flatId, $groupName): int
            {
                $id = 0;
                try {
                    $query = "
                        insert into subscriber_groups(house_subscriber_id, flat_id, subscriber_group_name)
                        values(:subscriber_id, :flat_id, :group_name)
                        on conflict (house_subscriber_id, flat_id, subscriber_group_name)
                        do update set subscriber_group_name = excluded.subscriber_group_name
                        returning subscriber_group_id";
                    $r = $this->db->get($query, [
                        "subscriber_id" => $subscriberId,
                        "flat_id" => $flatId,
                        "group_name" => $groupName,
                    ], [], ["singlify"]);
                    if ($r !== false) {
                        $id = $r['subscriber_group_id'];
                    }
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return $id;
            }

            public function updateSubscriberGroup($subscriberId, $subscriberGroupId, $flatId, $groupName): bool
            {
                $r = false;
                try {
                    $query = "
                        update subscriber_groups
                        set subscriber_group_name = :group_name
                        where house_subscriber_id = :subscriber_id
                        and subscriber_group_id = :subscriber_group_id
                        and flat_id = :flat_id";
                    $r = $this->db->modify($query, [
                        "group_name" => $groupName,
                        "subscriber_id" => $subscriberId,
                        "subscriber_group_id" => $subscriberGroupId,
                        "flat_id" => $flatId,
                    ]);
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return $r;
            }

            public function deleteSubscriberGroup($subscriberId, $subscriberGroupId, $flatId): bool
            {
                $r = false;
                try {
                    $query = "
                        delete from subscriber_groups
                        where house_subscriber_id = :subscriber_id
                        and subscriber_group_id = :subscriber_group_id
                        and flat_id = :flat_id";
                    $r = $this->db->modify($query, [
                        "subscriber_id" => $subscriberId,
                        "subscriber_group_id" => $subscriberGroupId,
                        "flat_id" => $flatId,
                    ]);
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return $r;
            }

            public function getSubscriberGroups($subscriberId, $flatId): array
            {
                $group_data = [];
                $query = "
                    select
                        sg.subscriber_group_id,
                        sg.subscriber_group_name,
                        w.house_watcher_id
                    from
                        subscriber_groups sg
                        left join houses_watchers w
                            on w.house_flat_id = sg.flat_id
                            and w.event_type = '5'
                            and w.event_detail = cast(sg.subscriber_group_id as varchar)
                    where
                        sg.house_subscriber_id = :subscriber_id
                        and sg.flat_id = :flat_id
                    order by
                        subscriber_group_name
                ";
                $r = $this->db->get($query, [
                    "subscriber_id" => $subscriberId,
                    "flat_id" => $flatId,
                ]);
                if ($r) {
                    foreach ($r as $row) {
                        $item = ['groupId' => $row['subscriber_group_id'], 'groupName' => $row['subscriber_group_name']];
                        if (isset($row['house_watcher_id'])) {
                            $item['watcherId'] = $row['house_watcher_id'];
                        }
                        $group_data[] = $item;
                    }
                }

                return $group_data;
            }

            function getSubscriberGroupById($subscriberGroupId): ?string
            {
                $query = "
                    select
                        subscriber_group_name
                    from
                        subscriber_groups
                    where
                        subscriber_group_id = :subscriber_group_id
                ";
                $r = $this->db->get($query, [
                    "subscriber_group_id" => $subscriberGroupId,
                ], [], ["singlify"]);

                return $r["subscriber_group_name"] ?? null;
            }

            public function groupBelongsToSubscriber($subscriberGroupId, $subscriberId): bool
            {
                $query = "select true result from subscriber_groups where house_subscriber_id = :subscriber_id and subscriber_group_id = :subscriber_group_id";
                $r = $this->db->get($query, [
                    "subscriber_id" => $subscriberId,
                    "subscriber_group_id" => $subscriberGroupId,
                ], [], ["singlify"]);

                return $r && $r['result'] === true;
            }

            /**
             * @inheritDoc
             */
            public function getFlatIdBySubscriberGroupId($subscriberGroupId): ?int
            {
                $query = "select flat_id from subscriber_groups where subscriber_group_id = :subscriber_group_id";
                $r = $this->db->get($query, [
                    "subscriber_group_id" => $subscriberGroupId,
                ], [], ["singlify"]);

                return $r && isset($r['flat_id']) ? (int)$r['flat_id'] : null;
            }

            /**
             * @inheritDoc
             */
            function getFlatPlateNumbers($flatId) {
                if (!checkInt($flatId)) {
                    return false;
                }

                $rows = $this->db->get("
                    select
                        lpn.lp_number
                    from
                        license_plate_numbers lpn
                        join link_lp_flat llf on lpn.lp_id = llf.lp_id
                    where
                        llf.flat_id = $flatId
                    order by
                        lpn.lp_id asc
                ");

                $numbers = [];
                if ($rows && is_array($rows)) {
                    foreach ($rows as $row) {
                        if (isset($row['lp_number']) && trim((string)$row['lp_number']) !== '') {
                            $numbers[] = $row['lp_number'];
                        }
                    }
                }

                return $numbers;
            }

            /**
             * @inheritDoc
             */
            function getFlatPlateNumbersV2($flatId) {
                if (!checkInt($flatId)) {
                    return false;
                }

                $rows = $this->db->get("
                    select
                        lpn.lp_number,
                        lpn.country_code,
                        to_char(valid_from at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') valid_from,
                        to_char(valid_to at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') as valid_to,
                        w.house_watcher_id
                    from
                        license_plate_numbers lpn
                        join link_lp_flat llf on lpn.lp_id = llf.lp_id
                        left join houses_watchers w
                            on w.house_flat_id = llf.flat_id
                            and w.event_type = '9'
                            and w.event_detail = lpn.lp_number
                    where
                        llf.flat_id = $flatId
                    order by
                        lpn.lp_id asc
                ", false, [
                    "lp_number" => "plateNumber",
                    "country_code" => "countryCode",
                    "valid_from" => "validFrom",
                    "valid_to" => "validTo",
                    "house_watcher_id" => "watcherId",
                ]);

                $result = [];
                if ($rows && is_array($rows)) {
                    foreach ($rows as $row) {
                        if (isset($row['plateNumber']) && trim((string)$row['plateNumber']) !== '') {
                            $item = [
                                'plateNumber' => $row['plateNumber'],
                                'countryCode' => isset($row['countryCode']) && trim((string)$row['countryCode']) !== '' ? trim((string)$row['countryCode']) : 'ru',
                            ];
                            if (isset($row['validFrom'])) {
                                $item['validFrom'] = $row['validFrom'];
                            }
                            if (isset($row['validTo'])) {
                                $item['validTo'] = $row['validTo'];
                            }
                            if (isset($row['watcherId'])) {
                                $item['watcherId'] = $row['watcherId'];
                            }
                            $result[] = $item;
                        }
                    }
                }

                return $result;
            }

            /**
             * @inheritDoc
             */
            function getFlatLicensePlates($flatId) {
                if (!checkInt($flatId)) {
                    return false;
                }

                $rows = $this->db->get("
                    select
                        lpn.lp_id,
                        lpn.country_code,
                        lpn.lp_number,
                        llf.valid_from,
                        llf.valid_to
                    from
                        license_plate_numbers lpn
                        join link_lp_flat llf on lpn.lp_id = llf.lp_id
                    where
                        llf.flat_id = $flatId
                    order by
                        lpn.lp_id asc
                ", false, [
                    "lp_id" => "lpId",
                    "country_code" => "countryCode",
                    "lp_number" => "number",
                    "valid_from" => "validFrom",
                    "valid_to" => "validTo",
                ]);

                if (!$rows || !is_array($rows)) {
                    return [];
                }

                return $rows;
            }

            /**
             * @inheritDoc
             */
            function addFlatPlateNumber($flatId, $number, $validFrom = null, $validTo = null, $countryCode = 'ru') {
                if (!checkInt($flatId) || !trim((string)$number)) {
                    return false;
                }

                $number = strtoupper(trim((string)$number));
                $countryCode = trim((string)$countryCode) ?: 'ru';

                if ($validTo === null || trim((string)$validTo) === '') {
                    $validToValue = null;
                } else {
                    $validToValue = trim((string)$validTo);
                }

                if ($validFrom === null || trim((string)$validFrom) === '') {
                    $validFromValue = null;
                } else {
                    $validFromValue = trim((string)$validFrom);
                }

                $existing = $this->db->get("
                    select
                        lp_id
                    from
                        license_plate_numbers
                    where
                        lp_number = :lp_number
                        and country_code = :country_code
                ", [
                    "lp_number" => $number,
                    "country_code" => $countryCode,
                ], [
                    "lp_id" => "lpId",
                ], [
                    "singlify",
                ]);

                if ($existing && isset($existing["lpId"])) {
                    $lpId = (int)$existing["lpId"];
                } else {
                    $lpId = $this->db->insert("
                        insert into license_plate_numbers (country_code, lp_number)
                        values (:country_code, :lp_number)
                    ", [
                        ":country_code" => $countryCode,
                        ":lp_number" => $number,
                    ]);
                }

                if (!$lpId) {
                    return false;
                }

                $linkExists = $this->db->get("
                    select 1 from link_lp_flat
                    where lp_id = :lp_id and flat_id = :flat_id
                ", [
                    "lp_id" => $lpId,
                    "flat_id" => $flatId,
                ]);

                if ($linkExists) {
                    $this->db->modify("
                        update link_lp_flat
                        set valid_to = :valid_to,
                            valid_from = :valid_from
                        where lp_id = :lp_id and flat_id = :flat_id
                    ", [
                        ":valid_to" => $validToValue,
                        ":valid_from" => $validFromValue,
                        ":lp_id" => $lpId,
                        ":flat_id" => $flatId,
                    ]);
                } else {
                    $this->db->modify("
                        insert into link_lp_flat (lp_id, flat_id, valid_to, valid_from)
                        values (:lp_id, :flat_id, :valid_to, :valid_from)
                    ", [
                        ":lp_id" => $lpId,
                        ":flat_id" => $flatId,
                        ":valid_to" => $validToValue,
                        ":valid_from" => $validFromValue,
                    ]);
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("flat", $flatId);
                }

                return true;
            }

            /**
             * @inheritDoc
             */
            function removeFlatPlateNumber($flatId, $number, $countryCode = 'ru') {
                if (!checkInt($flatId) || trim((string)$number) === '') {
                    return false;
                }

                $number = strtoupper(trim((string)$number));
                $countryCode = trim((string)$countryCode) ?: 'ru';

                $plate = $this->db->get("
                    select lp_id from license_plate_numbers
                    where lp_number = :lp_number and country_code = :country_code
                ", [
                    "lp_number" => $number,
                    "country_code" => $countryCode,
                ], [
                    "lp_id" => "lpId",
                ], [
                    "singlify",
                ]);

                if (!$plate || !isset($plate["lpId"])) {
                    return true;
                }

                $lpId = (int)$plate["lpId"];

                $this->db->modify("
                    delete from link_lp_flat
                    where lp_id = :lp_id and flat_id = :flat_id
                ", [
                    ":lp_id" => $lpId,
                    ":flat_id" => $flatId,
                ]);

                $otherLinks = $this->db->get("
                    select 1 from link_lp_flat
                    where lp_id = :lp_id
                    limit 1
                ", [
                    "lp_id" => $lpId,
                ]);

                if (!$otherLinks) {
                    $this->db->modify("
                        delete from license_plate_numbers
                        where lp_id = :lp_id
                    ", [
                        ":lp_id" => $lpId,
                    ]);
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("flat", $flatId);
                }

                return true;
            }

            /**
             * @inheritDoc
             */
            function modifyFlatPlateNumbers($flatId, $cars) {
                if (!checkInt($flatId)) {
                    return false;
                }

                $targetNumbers = [];
                if (is_string($cars)) {
                    $lines = explode("\n", $cars);
                    foreach ($lines as $line) {
                        $n = strtoupper(trim($line));
                        if ($n !== '') {
                            $targetNumbers[] = ["number" => $n, "validTo" => null, "countryCode" => 'ru', "validFrom" => null];
                        }
                    }
                } elseif (is_array($cars)) {
                    foreach ($cars as $item) {
                        if (is_string($item)) {
                            $n = strtoupper(trim($item));
                            if ($n !== '') {
                                $targetNumbers[] = ["number" => $n, "validTo" => null, "countryCode" => 'ru', "validFrom" => null];
                            }
                        } elseif (is_array($item)) {
                            $n = strtoupper(trim((string)($item["number"] ?? $item["lp_number"] ?? "")));
                            $vt = $item["validTo"] ?? $item["valid_to"] ?? null;
                            $vf = $item["validFrom"] ?? $item["valid_from"] ?? null;
                            $cc = $item["countryCode"] ?? $item["country_code"] ?? 'ru';
                            if ($n !== '') {
                                $targetNumbers[] = ["number" => $n, "validTo" => $vt, "countryCode" => $cc, "validFrom" => $vf];
                            }
                        }
                    }
                }

                $uniqueTargets = [];
                $targetKeys = [];
                foreach ($targetNumbers as $tn) {
                    $key = $tn["countryCode"] . ":" . $tn["number"];
                    if (!isset($targetKeys[$key])) {
                        $targetKeys[$key] = true;
                        $uniqueTargets[] = $tn;
                    }
                }

                $targetLpIds = [];
                foreach ($uniqueTargets as $target) {
                    $this->addFlatPlateNumber($flatId, $target["number"], $target["validFrom"], $target["validTo"], $target["countryCode"]);
                    $p = $this->db->get("
                        select lp_id from license_plate_numbers
                        where lp_number = :lp_number and country_code = :country_code
                    ", [
                        "lp_number" => $target["number"],
                        "country_code" => $target["countryCode"],
                    ], [
                        "lp_id" => "lpId",
                    ], [
                        "singlify",
                    ]);
                    if ($p && isset($p["lpId"])) {
                        $targetLpIds[] = (int)$p["lpId"];
                    }
                }

                $currentLinks = $this->db->get("
                    select lp_id from link_lp_flat where flat_id = $flatId
                ");

                if ($currentLinks && is_array($currentLinks)) {
                    foreach ($currentLinks as $link) {
                        $lpId = (int)$link["lp_id"];
                        if (!in_array($lpId, $targetLpIds, true)) {
                            $this->db->modify("
                                delete from link_lp_flat
                                where flat_id = $flatId and lp_id = $lpId
                            ");
                            $other = $this->db->get("
                                select 1 from link_lp_flat
                                where lp_id = $lpId limit 1
                            ");
                            if (!$other) {
                                $this->db->modify("
                                    delete from license_plate_numbers
                                    where lp_id = $lpId
                                ");
                            }
                        }
                    }
                }

                $queue = loadBackend("queue");
                if ($queue) {
                    $queue->changed("flat", $flatId);
                }

                return true;
            }

            /**
             * @inheritDoc
             */
            function updatePlateValidFrom($number, $validFrom = null, $countryCode = 'ru') {
                if (!trim((string)$number)) {
                    return false;
                }
                $number = strtoupper(trim((string)$number));
                $countryCode = trim((string)$countryCode) ?: 'ru';

                if ($validFrom === null || trim((string)$validFrom) === '') {
                    $validFromValue = null;
                } else {
                    $validFromValue = trim((string)$validFrom);
                }

                $plate = $this->db->get("
                    select lp_id from license_plate_numbers
                    where lp_number = :lp_number and country_code = :country_code
                ", [
                    "lp_number" => $number,
                    "country_code" => $countryCode,
                ], [
                    "lp_id" => "lpId",
                ], [
                    "singlify",
                ]);

                if (!$plate || !isset($plate["lpId"])) {
                    return false;
                }

                $lpId = (int)$plate["lpId"];

                return $this->db->modify("
                    update link_lp_flat
                    set valid_from = :valid_from
                    where lp_id = :lp_id
                ", [
                    ":valid_from" => $validFromValue,
                    ":lp_id" => $lpId,
                ]) !== false;
            }

            /**
             * @inheritDoc
             */
            function updateFlatPlateValidFrom($flatId, $number, $validFrom = null, $countryCode = 'ru') {
                if (!checkInt($flatId) || !trim((string)$number)) {
                    return false;
                }
                $number = strtoupper(trim((string)$number));
                $countryCode = trim((string)$countryCode) ?: 'ru';

                if ($validFrom === null || trim((string)$validFrom) === '') {
                    $validFromValue = null;
                } else {
                    $validFromValue = trim((string)$validFrom);
                }

                $plate = $this->db->get("
                    select lp_id from license_plate_numbers
                    where lp_number = :lp_number and country_code = :country_code
                ", [
                    "lp_number" => $number,
                    "country_code" => $countryCode,
                ], [
                    "lp_id" => "lpId",
                ], [
                    "singlify",
                ]);

                if (!$plate || !isset($plate["lpId"])) {
                    return false;
                }

                $lpId = (int)$plate["lpId"];

                return $this->db->modify("
                    update link_lp_flat
                    set valid_from = :valid_from
                    where lp_id = :lp_id and flat_id = :flat_id
                ", [
                    ":valid_from" => $validFromValue,
                    ":lp_id" => $lpId,
                    ":flat_id" => $flatId,
                ]) !== false;
            }

            /**
             * @inheritDoc
             */
            function updatePlateValidTo($number, $validTo = null, $countryCode = 'ru') {
                if (!trim((string)$number)) {
                    return false;
                }
                $number = strtoupper(trim((string)$number));
                $countryCode = trim((string)$countryCode) ?: 'ru';

                if ($validTo === null || trim((string)$validTo) === '') {
                    $validToValue = null;
                } else {
                    $validToValue = trim((string)$validTo);
                }

                $plate = $this->db->get("
                    select lp_id from license_plate_numbers
                    where lp_number = :lp_number and country_code = :country_code
                ", [
                    "lp_number" => $number,
                    "country_code" => $countryCode,
                ], [
                    "lp_id" => "lpId",
                ], [
                    "singlify",
                ]);

                if (!$plate || !isset($plate["lpId"])) {
                    return false;
                }

                $lpId = (int)$plate["lpId"];

                return $this->db->modify("
                    update link_lp_flat
                    set valid_to = :valid_to
                    where lp_id = :lp_id
                ", [
                    ":valid_to" => $validToValue,
                    ":lp_id" => $lpId,
                ]) !== false;
            }

            /**
             * @inheritDoc
             */
            function updateFlatPlateValidTo($flatId, $number, $validTo = null, $countryCode = 'ru') {
                if (!checkInt($flatId) || !trim((string)$number)) {
                    return false;
                }
                $number = strtoupper(trim((string)$number));
                $countryCode = trim((string)$countryCode) ?: 'ru';

                if ($validTo === null || trim((string)$validTo) === '') {
                    $validToValue = null;
                } else {
                    $validToValue = trim((string)$validTo);
                }

                $plate = $this->db->get("
                    select lp_id from license_plate_numbers
                    where lp_number = :lp_number and country_code = :country_code
                ", [
                    "lp_number" => $number,
                    "country_code" => $countryCode,
                ], [
                    "lp_id" => "lpId",
                ], [
                    "singlify",
                ]);

                if (!$plate || !isset($plate["lpId"])) {
                    return false;
                }

                $lpId = (int)$plate["lpId"];

                return $this->db->modify("
                    update link_lp_flat
                    set valid_to = :valid_to
                    where lp_id = :lp_id and flat_id = :flat_id
                ", [
                    ":valid_to" => $validToValue,
                    ":lp_id" => $lpId,
                    ":flat_id" => $flatId,
                ]) !== false;
            }

            /**
             * @inheritDoc
             */
            function getHouseServices($houseId): ?array
            {
                $result = null;
                global $RBTServices;
                $default_services = @$this->config["mobile"]["default_services"];
                if (!isset($default_services)) {
                    $default_services = $RBTServices;
                }
                foreach ($default_services as $service => $data) {
                    $default_services[$service] = array_merge(
                        $RBTServices[$service],
                        $data
                    );
                }

                $has_custom_services = false;
                $services = [];

                $customFields = loadBackend("customFields");
                if ($customFields) {
                    $values = $customFields->getValues("house", $houseId);

                    if (is_array($values)) {
                        if (isset($values["services"])) {
                            $has_custom_services = true;
                            $servicesValue = trim((string)@$values["services"]);
                            foreach (explode(",", $servicesValue) as $service) {
                                $service = trim(mb_strtolower($service));

                                if (isset($default_services[$service])) {
                                    $services[] = $service;
                                }
                            }
                        }
                    }
                }

                if (!$has_custom_services) {
                    $services = array_keys($default_services);
                }

                foreach ($services as $service) {
                    $s = $default_services[$service];
                    $result[] = $s;
                }

                return $result;
            }

            /**
             * @inheritDoc
             */
            function getFlatServices($flatId): ?array
            {
                $result = null;

                global $RBTServices;
                $default_services = @$this->config["mobile"]["default_services"];
                if (!isset($default_services)) {
                    $default_services = $RBTServices;
                }
                foreach ($default_services as $service => $data) {
                    $default_services[$service] = array_merge(
                        $RBTServices[$service],
                        $data
                    );
                }

                $customFields = loadBackend("customFields");
                if ($customFields) {
                    $values = $customFields->getValues("flat", $flatId);

                    if (is_array($values)) {
                        $servicesValue = trim((string)@$values["services"]);

                        foreach (explode(",", $servicesValue) as $service) {
                            $service = trim(mb_strtolower($service));

                            if (isset($default_services[$service])) {
                                $result[] = $service;
                            }
                        }
                    }
                }

                return $result;
            }
        }
    }
