<?php

    /**
    * backends households namespace
    */

    namespace backends\households {

        use backends\backend;

        /**
         * base addresses class
         */

        abstract class households extends backend {

            /**
             * @param $houseId
             * @param $entranceType
             * @param $entrance
             * @param $lat
             * @param $lon
             * @param $shared
             * @param $plog
             * @param $prefix
             * @param $callerId
             * @param $domophoneId
             * @param $domophoneOutput
             * @param $cms
             * @param $cmsType
             * @param $cameraId
             * @param $altCameraIds
             * @param $cmsLevels
             * @param $path
             *
             * @return boolean|integer
             */

            abstract function createEntrance($houseId, $entranceType, $entrance, $lat, $lon, $shared, $plog, $prefix, $callerId, $domophoneId, $domophoneOutput, $cms, $cmsType, $cameraId, $altCameraIds, $cmsLevels, $path);

            /**
             * @param $entranceId
             *
             * @return false|array
             */

            abstract function getEntrance($entranceId);

            /**
             * @param $by
             * @param $query
             *
             * @return false|array
             */

            abstract function getEntrances($by, $query);

            /**
             * @param $houseId
             * @param $entranceId
             * @param $prefix
             *
             * @return boolean
             */

            abstract function addEntrance($houseId, $entranceId, $prefix);

            /**
             * @param $entranceId
             * @param $houseId
             * @param $entranceType
             * @param $entrance
             * @param $lat
             * @param $lon
             * @param $shared
             * @param $plog
             * @param $prefix
             * @param $callerId
             * @param $domophoneId
             * @param $domophoneOutput
             * @param $cms
             * @param $cmsType
             * @param $cameraId
             * @param $altCameraIds
             * @param $cmsLevels
             * @param $path
             *
             * @return boolean
             */

            abstract function modifyEntrance($entranceId, $houseId, $entranceType, $entrance, $lat, $lon, $shared, $plog, $prefix, $callerId, $domophoneId, $domophoneOutput, $cms, $cmsType, $cameraId, $altCameraIds, $cmsLevels, $path);

            /**
             * @param $entranceId
             * @param $houseId
             *
             * @return boolean
             */

            abstract function deleteEntrance($entranceId, $houseId);

            /**
             * @param $entranceId
             *
             * @return boolean
             */

            abstract function destroyEntrance($entranceId);

            /**
             * @param $flatId
             *
             * @return boolean|array
             */

            abstract function getFlat($flatId);

            /**
             * @param $by
             * @param $params
             *
             * @return boolean|array
             */

            abstract function getFlats($by, $params);

            /**
             * @param $houseId
             * @param $floor
             * @param $flat
             * @param $code
             * @param $entrances
             * @param $apartmentsAndLevels
             * @param $manualBlock
             * @param $adminBlock
             * @param $openCode
             * @param $plog
             * @param $autoOpen
             * @param $whiteRabbit
             * @param $sipEnabled
             * @param $sipPassword
             * @param $sipAlt
             *
             * @return boolean|integer
             */

            abstract function addFlat($houseId, $floor, $flat, $code, $entrances, $apartmentsAndLevels, $manualBlock, $adminBlock, $openCode, $plog, $autoOpen, $whiteRabbit, $sipEnabled, $sipPassword, $sipAlt);

            /**
             * @param $flatId
             * @param $params
             *
             * @return boolean
             */

            abstract function modifyFlat($flatId, $params);

            /**
             * @param $flatId
             *
             * @return boolean
             */

            abstract function deleteFlat($flatId);

            /**
             * @param $flatId
             *
             * @return array|false
             */

            abstract function getFlatPlateNumbers($flatId);

            /**
             * @param $flatId
             *
             * @return array|false
             */

            abstract function getFlatPlateNumbersV2($flatId);

            /**
             * @param $flatId
             *
             * @return array|false
             */

            abstract function getFlatLicensePlates($flatId);

            /**
             * @param $flatId
             * @param $number
             * @param $validFrom
             * @param $validTo
             * @param $countryCode
             *
             * @return boolean
             */

            abstract function addFlatPlateNumber($flatId, $number, $validFrom = null, $validTo = null, $countryCode = 'ru');

            /**
             * @param $flatId
             * @param $number
             * @param $countryCode
             *
             * @return boolean
             */

            abstract function removeFlatPlateNumber($flatId, $number, $countryCode = 'ru');

            /**
             * @param $flatId
             * @param $cars
             *
             * @return boolean
             */

            abstract function modifyFlatPlateNumbers($flatId, $cars);

            /**
             * @param $number
             * @param $validFrom
             * @param $countryCode
             *
             * @return boolean
             */

            abstract function updatePlateValidFrom($number, $validFrom = null, $countryCode = 'ru');

            /**
             * @param $flatId
             * @param $number
             * @param $validFrom
             * @param $countryCode
             *
             * @return boolean
             */

            abstract function updateFlatPlateValidFrom($flatId, $number, $validFrom = null, $countryCode = 'ru');

            /**
             * @param $number
             * @param $validTo
             * @param $countryCode
             *
             * @return boolean
             */

            abstract function updatePlateValidTo($number, $validTo = null, $countryCode = 'ru');

            /**
             * @param $flatId
             * @param $number
             * @param $validTo
             * @param $countryCode
             *
             * @return boolean
             */

            abstract function updateFlatPlateValidTo($flatId, $number, $validTo = null, $countryCode = 'ru');

            /**
             * @param $flatId
             *
             * @return boolean
             */

            abstract function doorOpened($flatId);

            /**
             * @param $houseId
             * @return false|array
             */

            abstract function getSharedEntrances($houseId = false);

            /**
             * @param $entranceId
             *
             * @return false|array
             */

            abstract public function getCms($entranceId);

            /**
             * @param $entranceId
             * @param $cms
             *
             * @return boolean
             */

            abstract public function setCms($entranceId, $cms);

            /**
             * @param $by
             * @param $query
             *
             * @return mixed
             */

            abstract public function getDomophones($by = "all", $query = -1);

            /**
             * @param $enabled
             * @param $model
             * @param $server
             * @param $url
             * @param $credentials
             * @param $dtmf
             * @param $nat
             * @param $comments
             * @param $name
             * @param $display
             * @param $video
             * @param $monitoring
             * @param $bleEnabled
             * @param $ext
             * @param $concierge
             * @param $sos
             * @param $tree
             * @param $bleConfig
             *
             * @return false|integer
             */

            abstract public function addDomophone($enabled, $model, $server, $url, $credentials, $dtmf, $nat, $comments, $name, $display, $video, $monitoring, $bleEnabled, $ext, $concierge, $sos, $tree = '', $bleConfig = null);

            /**
             * @param $domophoneId
             * @param $enabled
             * @param $model
             * @param $server
             * @param $url
             * @param $credentials
             * @param $dtmf
             * @param $firstTime
             * @param $nat
             * @param $locksAreOpen
             * @param $comments
             * @param $name
             * @param $display
             * @param $video
             * @param $monitoring
             * @param $bleEnabled
             * @param $ext
             * @param $concierge
             * @param $sos
             * @param $tree
             * @param $bleConfig
             *
             * @return boolean
             */

            abstract public function modifyDomophone($domophoneId, $enabled, $model, $server, $url, $credentials, $dtmf, $firstTime, $nat, $locksAreOpen, $comments, $name, $display, $video, $monitoring, $bleEnabled, $ext, $concierge, $sos, $tree = '', $bleConfig = null);

            /**
             * @param $domophoneId
             * @param $firstTime
             *
             * @return boolean
             */

            abstract public function autoconfigureDomophone($domophoneId, $firstTime);

            /**
             * @param $domophoneId
             */

            abstract public function autoconfigDone($domophoneId);

            /**
             * @param $domophoneId
             *
             * @return boolean
             */

            abstract public function deleteDomophone($domophoneId);

            /**
             * @param $domophoneId
             *
             * @return false|array
             */

            abstract public function getDomophone($domophoneId);

            /**
             * @param $by - "id", "mobile", "flat", "...?"
             * @param $query
             * @param $options
             *
             * @return false|array
             */

            abstract public function getSubscribers($by, $query, $options = []);

            /**
             * @param $mobile
             * @param $name
             * @param $patronymic
             * @param $last
             * @param bool $flatId
             * @param null $message
             *
             * @return boolean|integer
             */

            abstract public function addSubscriber($mobile, $name = '', $patronymic = '', $last = '', $flatId = false, $message = false, $owner = false);

            /**
             * @param $subscriberId
             * @param $params
             *
             * @return boolean
             */

            abstract public function modifySubscriber($subscriberId, $params = []);

            /**
             * @param $subscriberId
             *
             * @return boolean
             */

            abstract public function deleteSubscriber($subscriberId);

            /**
             * @param $flatId
             * @param $subscriberId
             *
             * @return mixed
             */

            abstract public function removeSubscriberFromFlat($flatId, $subscriberId);

            /**
             * @param $subscriberId
             * @param $flats
             * @param $limitCheck
             *
             * @return boolean
             */

            abstract public function setSubscriberFlats($subscriberId, $flats, $limitCheck = false);

            /**
             * @param $by
             * @param $query
             *
             * @return mixed
             */

            abstract public function getKeys($by, $query);

            /**
             * @param $rfId
             * @param $accessType
             * @param $accessTo
             * @param $comments
             *
             * @return false|integer
             */

            abstract public function addKey($rfId, $accessType, $accessTo, $comments);

            /**
             * @param $rfIds
             * @param $accessType
             * @param $accessTo
             * @param $comments
             *
             * @return false|array
             */

            abstract public function addKeys($rfIds, $accessType, $accessTo, $comments);

            /**
             * Add RFID keys to flats within a house.
             *
             * @param $assignments
             * @param $houseId
             * @param $comments
             *
             * @return false|array
             */

            public function addKeysToFlats($assignments, $houseId, $comments) {
                if (
                    !is_array($assignments) ||
                    !count($assignments) ||
                    (!is_int($houseId) && !is_string($houseId)) ||
                    !checkInt($houseId) ||
                    $houseId <= 0 ||
                    !is_string($comments) ||
                    !checkStr($comments, [ "maxLength" => 128 ])
                ) {
                    setLastError("invalidParams");
                    return false;
                }

                $flats = $this->getFlats("houseId", $houseId);
                if ($flats === false) {
                    return false;
                }

                $houseFlats = [];
                foreach ($flats as $flat) {
                    $houseFlats[(string)$flat["flatId"]] = $flat["flat"];
                }

                $unique = [];
                foreach ($assignments as $assignment) {
                    $flatId = is_array($assignment) ? ($assignment["flatId"] ?? null) : null;
                    $rfId = is_array($assignment) ? ($assignment["rfId"] ?? "") : "";
                    $rfId = is_scalar($rfId) ? trim((string)$rfId) : "";
                    $flatKey = (is_int($flatId) || is_string($flatId)) ? (string)$flatId : "";
                    $key = $flatKey . "\0" . $rfId;

                    if (!array_key_exists($key, $unique)) {
                        $unique[$key] = [
                            "flatId" => $flatId,
                            "rfId" => $rfId,
                        ];
                    }
                }

                $result = [
                    "total" => count($unique),
                    "added" => [],
                    "failed" => [],
                ];

                foreach ($unique as $assignment) {
                    $flatId = $assignment["flatId"];
                    $rfId = $assignment["rfId"];

                    if ((!is_int($flatId) && !is_string($flatId)) || !checkInt($flatId) || !array_key_exists((string)$flatId, $houseFlats)) {
                        $result["failed"][] = [
                            "flatId" => $flatId,
                            "rfId" => $rfId,
                            "error" => "flatNotFound",
                        ];
                        continue;
                    }

                    $keyId = $this->addKey($rfId, 2, $flatId, $comments);
                    $item = [
                        "flatId" => $flatId,
                        "flat" => $houseFlats[(string)$flatId],
                        "rfId" => $rfId,
                    ];

                    if ($keyId !== false) {
                        $item["keyId"] = $keyId;
                        $result["added"][] = $item;
                    } else {
                        $item["error"] = getLastError() ?: "unknown";
                        $result["failed"][] = $item;
                    }
                }

                return $result;
            }

            /**
             * @param $keyId
             * @param $comments
             *
             * @return boolean
             */

            abstract public function modifyKey($keyId, $comments);

            /**
             * @param $keyId
             *
             * @return boolean
             */

            abstract public function deleteKey($keyId);

            /**
             * @param $rfId
             *
             * @return boolean
             */

            abstract public function lastSeenKey($rfId);

            /**
             * @param $token
             *
             * @return boolean
             */

            abstract public function dismissToken($token);

            /**
             * @param $by
             * @param $params
             *
             * @return array|false
             */

            abstract public function getCameras($by, $params);

            /**
             * @param $to
             * @param $id
             * @param $cameraId
             *
             * @return mixed
             */

            abstract public function addCamera($to, $id, $cameraId);

            /**
             * @param $from
             * @param $id
             * @param $cameraId
             *
             * @return mixed
             */

            abstract public function unlinkCamera($from, $id, $cameraId);

            /**
             * @param $from
             * @param $id
             * @param $cameraId
             * @param $path
             *
             * @return mixed
             */

            abstract public function modifyCamera($from, $id, $cameraId, $path, $pathOrder = null);

            /**
             * @param $by - "id", "subscriber", "flat", "authToken"
             * @param $query
             *
             * @return false|array
             */

            abstract public function getDevices($by, $query);

            /**
             * @param $subscriber
             * @param $deviceToken
             * @param $platformauthToken
             * @param $authToken
             *
             * @return boolean|integer
             */

            abstract public function addDevice($subscriber, $deviceToken, $platform, $authToken);

            /**
             * @param $deviceId
             * @param $params
             *
             * @return boolean
             */

            abstract public function modifyDevice($deviceId, $params = []);

            /**
             * @param $deviceId
             *
             * @return boolean
             */

            abstract public function deleteDevice($deviceId);

            /**
             * @param integer $deviceId
             * @param integer $flatId
             * @param integer $voipEnabled
             *
             * @return boolean
             */

            abstract public function setDeviceFlat($deviceId, $flatId, $voipEnabled);

            /**
             * @param string search
             *
             * @return mixed
             */

            abstract function searchSubscriber($search);

            /**
             * @param string search
             *
             * @return mixed
             */

            abstract function searchFlat($search);

            /**
             * @param string search
             *
             * @return mixed
             */

            abstract function searchRf($search);

            /**
             * @param array $paths
             *
             * @return mixed
             */

            function mergePaths($paths) {
                $nodes = [];

                foreach ($paths as $p) {
                    $f = false;
                    foreach ($nodes as &$n) {
                        if ($p["id"] == $n["id"]) {
                            $f = true;
                            if (is_array($n["children"]) && is_array($p["children"])) {
                                $n["children"] = array_merge($n["children"], $p["children"]);
                            }
                            if (!is_array($n["children"]) && is_array($p["children"])) {
                                $n["children"] = $p["children"];
                            }
                        }
                    }
                    if (!$f) {
                        $nodes[] = $p;
                    } else {
                        foreach ($nodes as &$n) {
                            if (is_array($n["children"])) {
                                $n["children"] = $this->mergePaths($n["children"]);
                            }
                        }
                    }
                }

                return $nodes;
            }

            /**
             * @param string tree
             * @param string search
             *
             * @return mixed
             */

            abstract function searchPath($tree, $search);

            /**
             * @param mixed treeOrFrom
             *
             * @return mixed
             */

            abstract function getPath($treeOrFrom, $withParents = false);

            /**
             * @param string tree
             * @param string text
             * @param string icon
             *
             * @return mixed
             */

            abstract function addRootPathNode($tree, $text, $icon, $type = "list", $visibleForFlats = null);

            /**
             * @param string parentId
             * @param string text
             * @param string icon
             *
             * @return mixed
             */

            abstract function addPathNode($parentId, $text, $icon, $type = "list", $visibleForFlats = null);

            /**
             * @param string nodeId
             * @param string text
             * @param string icon
             *
             * @return mixed
             */

            abstract function modifyPathNode($nodeId, $text, $icon, $type = null, $visibleForFlats = false);

            /**
             * @param string nodeId
             *
             * @return string|null|false Restriction, null for unrestricted paths, false on lookup failure.
             */

            abstract function getPathVisibleForFlats($nodeId);

            /**
             * @param string deviceToken
             * @param string pushToken
             *
             * @return mixed
             */

            abstract function dedupDevices($deviceToken, $pushToken);

            /**
             * @param string nodeId
             * @param string name
             * @param string icon
             *
             * @return mixed
             */

            abstract function deletePathNode($nodeId);

            /**
             * @param string domophoneIp
             * @param string subId
             * @param string output
             * @param string by
             * @param mixed detail
             *
             * or
             *
             * @param integer entranceId
             * @param string by
             * @param mixed detail
             * @param array{cameraId: int, eventId: ?int} $recognition Optional recognition event for face or QR notifications.
             *
             * @return boolean
             */

            abstract function paranoidEvent();

            /**
             * @param $deviceId
             * @param $flatId
             * @param $eventType
             * @param $eventDetail
             * @param $comments
             *
             * @return boolean
             */

            abstract function watch($deviceId, $flatId, $eventType, $eventDetail, $comments);

            /**
             * @param $houseWatcherId
             * @param $deviceId
             *
             * or
             *
             * @param $houseWatcherId
             *
             * @return boolean
             */

            abstract function unwatch();

            /**
             * @param integer $deviceId
             * @param integer $flatId
             *
             * @return mixed
             */

            abstract function watchers($deviceId, $flatId = false);

            /**
             * @param string by [ flat, entrance, house, houses ]
             * @param mixed query [ id(s) ]
             */

            abstract public function broadcast($by, $query, $title, $msg, $action = "inbox");

            /**
             * Count distinct mobile subscribers linked to flats below an address node.
             *
             * @param string $by regionId, areaId, cityId, settlementId, streetId, houseId, or all
             * @param integer|null $query Address ID; null or zero for all addresses
             * @return integer|false
             */

            abstract public function getAddressBroadcastRecipientCount($by, $query);

            /**
             * Queue one message per subscriber below an address node.
             * Existing identical pending messages are not queued again.
             *
             * @return integer|false Number of newly queued messages, or false on failure
             */

            abstract public function queueAddressBroadcast($by, $query, $title, $msg, $action = "inbox");

            /**
             * @param $parent
             * @param $name
             *
             * @return boolean
             */

            abstract public function addLeaf($parent, $name);

            /**
             * @param $tree
             * @param $name
             *
             * @return boolean
             */

            abstract public function modifyLeaf($tree, $name);

            /**
             * @param $tree
             *
             * @return boolean
             */

            abstract public function deleteTree($tree);

            /**
             * @return mixed
             */

            abstract public function getTree();

            /**
             * @param $subscriberId
             * @param $flatId
             * @param $name
             *
             * @return int
             */
            abstract public function addSubscriberGroup($subscriberId, $flatId, $groupName): int;

            /**
             * @param $subscriberId
             * @param $subscriberGroupId
             * @param $flatId
             * @param $newName
             *
             * @return bool
             */
            abstract public function updateSubscriberGroup($subscriberId, $subscriberGroupId, $flatId, $groupName): bool;

            /**
             * @param $subscriberId
             * @param $subscriberGroupId
             * @param $flatId
             *
             * @return bool
             */
            abstract public function deleteSubscriberGroup($subscriberId, $subscriberGroupId, $flatId): bool;

            /**
             * @param $subscriberId
             * @param $flatId
             *
             * @return array
             */
            abstract public function getSubscriberGroups($subscriberId, $flatId): array;

            /**
             * @param $subscriberGroupId
             * @return ?string
             */
            abstract function getSubscriberGroupById($subscriberGroupId): ?string;

            /**
             * @param $subscriberGroupId
             * @param $subscriberId
             * @return bool
             */
            abstract public function groupBelongsToSubscriber($subscriberGroupId, $subscriberId): bool;

            /**
             * @param $subscriberGroupId
             * @return ?int
             */
            abstract public function getFlatIdBySubscriberGroupId($subscriberGroupId): ?int;

            /**
             * @param $houseId
             * @return ?array
             */
            abstract public function getHouseServices($houseId): ?array;

            /**
             * @param $flatId
             * @return ?array
             */
            abstract public function getFlatServices($flatId): ?array;
        }
    }
