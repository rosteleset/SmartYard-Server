<?php

    /**
     * backends frs namespace
     */

    namespace backends\frs {

        use Exception;

        class internal extends frs {
            const KEY_SYNCING = 'frs_syncing';
            const KEY_FACES = 'frs_ignore_faces';
            const KEY_FACE_UUIDS = 'frs_ignore_face_uuids';

            //private methods

            private function camshotUrl($cam): string {
                return $this->config["api"]["internal"] . "/frs/camshot/" . $cam[self::CAMERA_ID];
            }

            /**
             * @inheritDoc
             */

            public function servers() {
                return $this->config["backends"]["frs"]["servers"];
            }

            /**
             * @inheritDoc
             */

            public function getServerByUrl($base_url) {
                foreach ($this->servers() as $server) {
                    if ($server[self::FRS_BASE_URL] === $base_url) {
                        return $server;
                    }
                }

                return null;
            }

            public function frsServers() {
                $frs_servers = array_filter($this->servers(), function ($item) {
                    return ($item[self::API_TYPE] ?? null) === self::API_FRS || !isset($item[self::API_TYPE]);
                });

                return array_values($frs_servers);
            }

            public function lprsServers() {
                $lprs_servers = array_filter($this->servers(), function ($item) {
                    return ($item[self::API_TYPE] ?? null) === self::API_LPRS;
                });

                return array_values($lprs_servers);
            }

            private function getAuthToken($base_url) {
                $base_url = rtrim($base_url, "/");
                foreach ($this->servers() as $server) {
                    if (rtrim($server[self::FRS_BASE_URL], "/") === $base_url && isset($server[self::P_AUTH_TOKEN])) {
                        return $server[self::P_AUTH_TOKEN];
                    }
                }

                return null;
            }

            //FRS API methods calls

            /**
             * @inheritDoc
             */

            public function apiCallFrs($base_url, $method, $params) {
                $l = strlen($base_url);
                if ($l <= 1)
                    return false;

                if ($base_url[$l - 1] !== "/")
                    $base_url .= "/";
                $l = strlen($method);
                if ($l > 0 && $method[0] === "/")
                    $method = substr($method, 1);

                $path = parse_url($base_url, PHP_URL_PATH);
                $api_url = $base_url . (!isset($path) || ($path === "/") ? "api/" : "") . $method;
                $curl = curl_init();
                if ($params)
                    $data = json_encode($params);
                else
                    $data = "";
                $headers = ['Expect:', 'Accept: application/json', 'Content-Type: application/json'];

                // X-Balancer-Data header
                if ($method === self::M_MOTION_DETECTION && isset($params[self::P_STREAM_ID])) {
                    $headers[] = 'X-Balancer-Data: ' . $params[self::P_STREAM_ID];
                }

                $auth_token = $this->getAuthToken($base_url);
                if (isset($auth_token)) {
                    $headers[] = 'Authorization: Bearer ' . $auth_token;
                }
                $options = [
                    CURLOPT_URL => $api_url,
                    CURLOPT_POST => 1,
                    CURLOPT_POSTFIELDS=> $data,
                    CURLOPT_RETURNTRANSFER => 1,
                    CURLOPT_HTTPHEADER => $headers,
                    CURLOPT_TIMEOUT => @$this->config['backends']['frs']['http_timeout'] ?? 3
                ];
                curl_setopt_array($curl, $options);
                $response = curl_exec($curl);
                $response_code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                curl_close($curl);
                if ($response_code == 0 || $response_code >= 204) {
                    return [self::P_CODE => $response_code > 0 ? $response_code : 500];
                } else {
                    return json_decode($response, true);
                }
            }

            private function callbackFrs($cam): string {
                return $this->config["api"]["internal"] . "/frs/callback?stream_id=" . $cam[self::CAMERA_ID];
            }

            private function addFaceFrs($data, $event_uuid) {
                $query = "select face_id from frs_faces where face_id = :face_id";
                $r = $this->db->get($query, [":face_id" => $data[self::P_FACE_ID]], [], [self::PDO_SINGLIFY]);
                if ($r)
                    return $data[self::P_FACE_ID];

                $content_type = "image/jpeg";
                $image_data = file_get_contents($data[self::P_FACE_IMAGE]);
                if (str_starts_with($data[self::P_FACE_IMAGE], "data:")) {
                    if (preg_match_all("/^data:(.*);/i", $image_data, $matches)) {
                        $content_type = end($matches[1]);
                    }
                } else {
                    $headers = implode("\n", $http_response_header);
                    if (preg_match_all("/^content-type\s*:\s*(.*)$/mi", $headers, $matches)) {
                        $content_type = end($matches[1]);
                    }
                }
                $files = loadBackend('files');
                $face_uuid = $files->toGUIDv4($files->addFile(
                    "face_image",
                    $files->contentsToStream($image_data),
                    [
                        "contentType" => $content_type,
                        "faceId" => $data[self::P_FACE_ID],
                    ]
                ));
                $query = "insert into frs_faces(face_id, face_uuid, event_uuid) values(:face_id, :face_uuid, :event_uuid)";
                $this->db->insert($query, [
                    ":face_id" => $data[self::P_FACE_ID],
                    ":face_uuid" => $face_uuid,
                    ":event_uuid" => $event_uuid,
                ]);

                $this->ignoreSyncingFaceId($data[self::P_FACE_ID]);
                $this->ignoreSyncingFaceUuid($face_uuid);

                return $data[self::P_FACE_ID];
            }

            /**
             * @inheritDoc
             */

            public function addStreamFrs($cam, array $faces = [], array $params = []) {
                $method_params = [
                    self::P_STREAM_ID => $cam[self::CAMERA_ID],
                    self::P_URL => $this->camshotUrl($cam),
                    self::P_CALLBACK_URL => $this->callbackFrs($cam)
                ];
                if ($faces)
                    $method_params[self::P_FACE_IDS] = $faces;
                if ($params)
                    $method_params[self::P_PARAMS] = $params;

                return $this->apiCallFrs($cam[self::CAMERA_FRS], self::M_ADD_STREAM, $method_params);
            }

            /**
             * @inheritDoc
             */

            public function bestQualityByDateFrs($cam, $date, $event_uuid = "") {
                $dt = date('Y-m-d H:i:s', $date);
                $frs_server = $this->getServerByUrl($cam[self::CAMERA_FRS]);
                $api_type = $frs_server[frs::API_TYPE] ?? null;
                if ($api_type === frs::API_FRS) {
                    $dt = date('Y-m-d\TH:i:sO', $date);
                }
                $method_params = [
                    self::P_STREAM_ID => $cam[self::CAMERA_ID],
                    self::P_DATE => $dt
                ];
                if ($event_uuid)
                    $method_params[self::P_EVENT_UUID] = $event_uuid;

                return $this->apiCallFrs($cam[self::CAMERA_FRS], self::M_BEST_QUALITY, $method_params);
            }

            /**
             * @inheritDoc
             */

            public function bestQualityByEventIdFrs($cam, $event_id, $event_uuid = "") {
                $method_params = [
                    self::P_STREAM_ID => $cam[self::CAMERA_ID],
                    self::P_EVENT_ID => $event_id
                ];
                if ($event_uuid)
                    $method_params[self::P_EVENT_UUID] = $event_uuid;

                return $this->apiCallFrs($cam[self::CAMERA_FRS], self::M_BEST_QUALITY, $method_params);
            }

            /**
             * @inheritDoc
             */

            public function registerFaceFrs($cam, $event_uuid, $left = 0, $top = 0, $width = 0, $height = 0) {
                $plog = loadBackend("plog");
                if (!$plog)
                    return false;

                $event_data = $plog->getEventDetails($event_uuid);
                if (!$event_data)
                    return false;

                $image_url =$this->config["api"]["mobile"] . "/address/plogCamshot/" . $event_data['image_uuid'];
                $method_params = [
                    self::P_STREAM_ID => $cam[self::CAMERA_ID],
                    self::P_URL => $image_url
                ];
                if ($width > 0 && $height > 0) {
                    $method_params[self::P_FACE_LEFT] = intval($left);
                    $method_params[self::P_FACE_TOP] = intval($top);
                    $method_params[self::P_FACE_WIDTH] = intval($width);
                    $method_params[self::P_FACE_HEIGHT] = intval($height);
                }

                $response = $this->apiCallFrs($cam[self::CAMERA_FRS], self::M_REGISTER_FACE, $method_params);
                if ($response && $response[self::P_CODE] == self::R_CODE_OK && $response[self::P_DATA]) {
                    return [
                        self::P_FACE_ID => $this->addFaceFrs($response[self::P_DATA], $event_uuid)
                    ];
                }

                return $response;
            }

            /**
             * @inheritDoc
             */

            public function removeFacesFrs($cam, array $faces) {
                $method_params = [
                    self::P_STREAM_ID => $cam[self::CAMERA_ID],
                    self::P_FACE_IDS => $faces
                ];

                return $this->apiCallFrs($cam[self::CAMERA_FRS], self::M_REMOVE_FACES, $method_params);
            }

            /**
             * @inheritDoc
             */

            public function motionDetectionFrs($cam, bool $is_start) {
                $method_params = [
                    self::P_STREAM_ID => $cam[self::CAMERA_ID],
                    self::P_START => $is_start ? "t" : "f"
                ];

                return $this->apiCallFrs($cam[self::CAMERA_FRS], self::M_MOTION_DETECTION, $method_params);
            }

            //RBT methods

            /**
             * @inheritDoc
             */

            public function cron($part): bool {
                $result = true;
                if ($part === @$this->config['backends']['frs']['cron_sync_data_scheduler']) {
                    if (!$this->startSyncing())
                        return false;
                    try {
                        $result = $this->syncData();
                    } catch (Exception $e) {
                        error_log(print_r($e, true));
                        $result = false;
                    }
                    if (!$this->stopSyncing())
                        return false;
                }

                $period = $this->config['backends']['frs']['cron_clear_expired_license_plate_numbers'] ?? "5min";
                if ($part === $period) {
                    $result = $this->removeExpiredLicensePlateNumbers() && $result;
                }

                return $result;
            }

            private function deleteFaceId($face_id): void {
                $query = "delete from frs_links_faces where face_id = :face_id";
                $this->db->modify($query, [":face_id" => $face_id]);

                $query = "select face_uuid from frs_faces where face_id = :face_id";
                $r = $this->db->get($query, [":face_id" => $face_id], [], [self::PDO_SINGLIFY]);
                if ($r) {
                    $files = loadBackend("files");
                    $files->deleteFile($files->fromGUIDv4($r["face_uuid"]));
                    $this->ignoreSyncingFaceUuid($r["face_uuid"]);
                }

                $query = "delete from frs_faces where face_id = :face_id";
                if ($this->db->modify($query, [":face_id" => $face_id]) !== false) {
                    $this->ignoreSyncingFaceId($face_id);
                }
            }

            private function startSyncing(): bool {
                try {
                    $this->redis->sAdd(self::KEY_SYNCING, 1);
                    return true;
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return false;
            }

            private function stopSyncing(): bool {
                try {
                    $this->redis->del(self::KEY_SYNCING);
                    $this->redis->del(self::KEY_FACES);
                    $this->redis->del(self::KEY_FACE_UUIDS);
                    return true;
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return false;
            }

            private function isSyncing(): bool {
                try {
                    return ($this->redis->exists(self::KEY_SYNCING) === 1);
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return false;
            }

            private function ignoreSyncingFaceId($face_id): void {
                if ($this->isSyncing()) {
                    try {
                        $this->redis->sAdd(self::KEY_FACES, $face_id);
                    } catch (Exception $e) {
                        error_log(print_r($e, true));
                    }
                }
            }

            private function ignoreSyncingFaceUuid($face_uuid): void {
                if ($this->isSyncing()) {
                    try {
                        $this->redis->sAdd(self::KEY_FACE_UUIDS, $face_uuid);
                    } catch (Exception $e) {
                        error_log(print_r($e, true));
                    }
                }
            }

            private function checkIgnoredSyncingFace($face_id): bool {
                $result = false;
                try {
                    $result = $this->redis->sIsMember(self::KEY_FACES, $face_id);
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return $result;
            }

            private function getIgnoredSyncingFaces() {
                $result = [];
                try {
                    $result = $this->redis->sMembers(self::KEY_FACES);
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return $result;
            }

            private function getIgnoredSyncingFaceUuids() {
                $result = [];
                try {
                    $result = $this->redis->sMembers(self::KEY_FACE_UUIDS);
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return $result;
            }

            private function syncDataFrs(): bool {
                // we need only FRS API servers
                $frs_servers = $this->frsServers() ?? [];

                //syncing all faces
                $frs_all_faces = [];

                $frs_urls = [];
                $rbt_all_data = [];
                foreach ($frs_servers as $frs_server) {
                    $frs_urls[] = $frs_server[self::FRS_BASE_URL];
                    $rbt_all_data[$frs_server[self::FRS_BASE_URL]] = [];
                    $all_faces = $this->apiCallFrs($frs_server[self::FRS_BASE_URL], self::M_LIST_ALL_FACES, null);
                    if ($all_faces[self::P_CODE] > 204) {
                        echo("Call to API method " . self::M_LIST_ALL_FACES . " failed with result: " . $all_faces[self::P_CODE] . PHP_EOL);
                        return false;
                    }
                    if ($all_faces && array_key_exists(self::P_DATA, $all_faces)) {
                        $frs_all_faces = array_merge($frs_all_faces, $all_faces[self::P_DATA]);
                        sort($frs_all_faces, SORT_NUMERIC);
                    }
                }

                $query = "select face_id, face_uuid from frs_faces order by 1";
                $result = $this->db->get($query, [], []);
                if ($result === false) {
                    echo("Query failed: " . print_r($query, true) . PHP_EOL);
                    return false;
                }

                $rbt_all_faces = [];
                $rbt_all_face_uuids = [];
                foreach ($result as $row) {
                    $rbt_all_faces[] = $row["face_id"];
                    $rbt_all_face_uuids[] = $row["face_uuid"];
                }

                //delete face photos from files backend if they don't exist in frs backend
                $files = loadBackend("files");
                if ($files) {
                    $face_uuids = array_map(function ($item) use($files) {
                        return $files->toGUIDv4($item['id']);
                    }, $files->searchFiles(["filename" => "face_image"]));
                    $diff_faces_photo = array_diff($face_uuids, $rbt_all_face_uuids, $this->getIgnoredSyncingFaceUuids());
                    foreach ($diff_faces_photo as $face_uuid) {
                        $files->deleteFile($files->fromGUIDv4($face_uuid));
                    }
                }

                //delete unmatched faces in RBT
                $diff_faces = array_values(array_diff($rbt_all_faces, $frs_all_faces, $this->getIgnoredSyncingFaces()));
                if ($diff_faces) {
                    $query = "delete from frs_links_faces where face_id in (" . implode(",", $diff_faces) . ")";
                    if ($this->db->modify($query) === false) {
                        echo("Query failed: " . print_r($query, true) . PHP_EOL);
                        return false;
                    }

                    foreach ($diff_faces as $f_id) {
                        $query = "select face_uuid from frs_faces where face_id = :face_id";
                        $r = $this->db->get($query, [":face_id" => $f_id], [], [self::PDO_SINGLIFY]);
                        if ($r && $files) {
                            $files->deleteFile($files->fromGUIDv4($r["face_uuid"]));
                        }
                    }

                    $query = "delete from frs_faces where face_id in (" . implode(",", $diff_faces) . ")";
                    if ($this->db->modify($query) === false) {
                        echo("Query failed: " . print_r($query, true) . PHP_EOL);
                        return false;
                    }
                }

                //delete unmatched faces in FRS
                $diff_faces = array_values(array_diff($frs_all_faces, $rbt_all_faces, $this->getIgnoredSyncingFaces()));
                if ($diff_faces) {
                    foreach ($frs_servers as $frs_server) {
                        $this->apiCallFrs($frs_server[self::FRS_BASE_URL], self::M_DELETE_FACES, [self::P_FACE_IDS => $diff_faces]);
                    }
                }

                $frs_all_data = [];
                foreach ($frs_servers as $frs_server) {
                    $api_type = $frs_server[frs::API_TYPE] ?? null;
                    $frs_all_data[$frs_server[self::FRS_BASE_URL]] = [];
                    $streams = $this->apiCallFrs($frs_server[self::FRS_BASE_URL], self::M_LIST_STREAMS, null);
                    if ($streams[self::P_CODE] > 204) {
                        echo("Call to API method " . self::M_LIST_STREAMS . " failed with result: " . $streams[self::P_CODE] . PHP_EOL);
                        return false;
                    }
                    if ($streams && isset($streams[self::P_DATA]) && is_array($streams[self::P_DATA]))
                        foreach ($streams[self::P_DATA] as $item)
                        {
                            if (array_key_exists(self::P_FACE_IDS, $item)) {
                                sort($item[self::P_FACE_IDS], SORT_NUMERIC);
                                $frs_all_data[$frs_server[self::FRS_BASE_URL]][$item[self::P_STREAM_ID]][self::P_FACE_IDS] = $item[self::P_FACE_IDS];
                            } else {
                                $frs_all_data[$frs_server[self::FRS_BASE_URL]][$item[self::P_STREAM_ID]][self::P_FACE_IDS] = [];
                            }

                            if ($api_type === frs::API_FRS) {
                                if (array_key_exists(self::P_URL, $item)) {
                                    $frs_all_data[$frs_server[self::FRS_BASE_URL]][$item[self::P_STREAM_ID]][self::P_URL] = $item[self::P_URL];
                                }
                                if (array_key_exists(self::P_CALLBACK_URL, $item)) {
                                    $frs_all_data[$frs_server[self::FRS_BASE_URL]][$item[self::P_STREAM_ID]][self::P_CALLBACK_URL] = $item[self::P_CALLBACK_URL];
                                }
                                if (array_key_exists(self::P_CONFIG, $item)) {
                                    $frs_all_data[$frs_server[self::FRS_BASE_URL]][$item[self::P_STREAM_ID]][self::P_CONFIG] = $item[self::P_CONFIG];
                                }
                            }
                        }
                }

                $query = "
                    select
                        c.frs,
                        c.camera_id,
                        c.rc_area,
                        c.ext
                    from
                        cameras c
                    where
                        length(c.frs) > 1
                    order by
                        1, 2
                ";

                $rbt_data = $this->db->get($query);
                if ($rbt_data === false) {
                    echo("Query failed: " . print_r($query, true) . PHP_EOL);
                    return false;
                }

                if (is_array($rbt_data))
                    foreach ($rbt_data as $item) {
                        $frs_base_url = $item['frs'];

                        if (!in_array($frs_base_url, $frs_urls))
                            continue;

                        $stream_id = $item['camera_id'];
                        $rbt_all_data[$frs_base_url][$stream_id][self::P_FACE_IDS] = [];

                        $frs_server = $this->getServerByUrl($frs_base_url);
                        $api_type = $frs_server[frs::API_TYPE] ?? null;
                        $rbt_all_data[$frs_base_url][$stream_id][self::P_URL] = $this->config["api"]["internal"] . "/frs/camshot/" . $stream_id;
                        $rbt_all_data[$frs_base_url][$stream_id][self::P_CALLBACK_URL] = $this->config["api"]["internal"] . "/frs/callback?stream_id=" . $stream_id;
                        if ($api_type === frs::API_FRS) {
                            $config = null;
                            if (isset($item['rc_area']) && $item['rc_area'] !== "null") {
                                $area = json_decode($item['rc_area'], true);
                                if (is_array($area) && count($area) > 0) {
                                    $x_min = 100;
                                    $y_min = 100;
                                    $x_max = 0;
                                    $y_max = 0;
                                    foreach ($area as $it) {
                                        if ($it['x'] < $x_min) {
                                            $x_min = $it['x'];
                                        }
                                        if ($it['x'] > $x_max) {
                                            $x_max = $it['x'];
                                        }
                                        if ($it['y'] < $y_min) {
                                            $y_min = $it['y'];
                                        }
                                        if ($it['y'] > $y_max) {
                                            $y_max = $it['y'];
                                        }
                                    }
                                    $work_area = [$x_min, $y_min, $x_max - $x_min, $y_max - $y_min];
                                    $config[self::C_WORK_AREA] = $work_area;
                                }
                            }
                            if (isset($item['ext']) && $item['ext'] !== "null") {
                                $ext = json_decode($item['ext'], true);
                                if (is_array($ext)) {
                                    foreach ($ext as $k => $v) {
                                        $config[$k] = $v;
                                    }
                                }
                            }
                            if (isset($config)) {
                                $rbt_all_data[$frs_base_url][$stream_id][self::P_CONFIG] = $config;
                            }
                        }
                    }

                $query = "
                    select distinct
                        c.frs,
                        c.camera_id,
                        flf.face_id,
                        ff.face_uuid
                    from
                        frs_links_faces flf
                        left join frs_faces ff
                            on flf.face_id = ff.face_id
                        inner join houses_entrances_flats hef
                            on hef.house_flat_id = flf.flat_id
                        inner join houses_entrances he
                            on hef.house_entrance_id = he.house_entrance_id
                        inner join cameras c
                            on he.camera_id = c.camera_id
                    where
                        length(c.frs) > 1
                    order by
                        1, 2, 3
                ";

                $rbt_data = $this->db->get($query);
                if ($rbt_data === false) {
                    echo("Query failed: " . print_r($query, true) . PHP_EOL);
                    return false;
                }

                if (is_array($rbt_data))
                    foreach ($rbt_data as $item) {
                        $face_id = $item['face_id'];
                        if ($this->checkIgnoredSyncingFace($face_id))
                            continue;

                        $frs_base_url = $item['frs'];

                        if (!in_array($frs_base_url, $frs_urls))
                            continue;

                        $stream_id = $item['camera_id'];
                        $face_uuid = $item['face_uuid'];

                        if ($face_uuid === null) {
                            //face image doesn't exist in RBT, so delete it everywhere
                            $this->deleteFaceId($face_id);
                            $this->apiCallFrs($frs_base_url, self::M_DELETE_FACES, [self::P_FACE_IDS => [$face_id]]);
                        } else {
                            $rbt_all_data[$frs_base_url][$stream_id][self::P_FACE_IDS][] = $face_id;
                        }
                    }

                foreach ($rbt_all_data as $base_url => $data) {
                    //syncing video streams
                    $diff_streams = array_replace_recursive(
                        array_diff_assoc_recursive($data, $frs_all_data[$base_url], false),
                        array_diff_assoc_recursive($frs_all_data[$base_url], $data, false),
                    );
                    foreach ($diff_streams as $stream_id => $stream_data) {
                        if (array_key_exists($stream_id, $data)) {
                            $method_params = [
                                self::P_STREAM_ID => $stream_id,
                            ];
                            if (isset($data[$stream_id][self::P_URL])) {
                                $method_params[self::P_URL] = $data[$stream_id][self::P_URL];
                            }
                            if (isset($data[$stream_id][self::P_CALLBACK_URL])) {
                                $method_params[self::P_CALLBACK_URL] = $data[$stream_id][self::P_CALLBACK_URL];
                            }
                            $faces = $data[$stream_id][self::P_FACE_IDS] ?? null;
                            if (isset($faces)) {
                                $method_params[self::P_FACE_IDS] = $faces;
                            }
                            if (isset($data[$stream_id][self::P_CONFIG])) {
                                $method_params[self::P_CONFIG] = $data[$stream_id][self::P_CONFIG];
                            }

                            $this->apiCallFrs($base_url, self::M_ADD_STREAM, $method_params);
                        }
                    }

                    $diff_streams = array_diff_key($frs_all_data[$base_url], $data);
                    foreach (array_keys($diff_streams) as $stream_id) {
                        $this->apiCallFrs($base_url, self::M_REMOVE_STREAM, [self::P_STREAM_ID => $stream_id]);
                    }

                    //syncing faces by video streams
                    $common_streams = array_intersect_key($data, $frs_all_data[$base_url]);
                    foreach ($common_streams as $stream_id => $stream_data) {
                        $rbt_faces = $stream_data[self::P_FACE_IDS];
                        $diff_faces = array_values(array_diff($rbt_faces, $frs_all_data[$base_url][$stream_id][self::P_FACE_IDS], $this->getIgnoredSyncingFaces()));
                        if ($diff_faces) {
                            $this->apiCallFrs($base_url, self::M_ADD_FACES, [self::P_STREAM_ID => $stream_id, self::P_FACE_IDS => $diff_faces]);
                        }

                        $diff_faces = array_values(array_diff($frs_all_data[$base_url][$stream_id][self::P_FACE_IDS], $rbt_faces, $this->getIgnoredSyncingFaces()));
                        if ($diff_faces)
                            $this->apiCallFrs($base_url, self::M_REMOVE_FACES, [self::P_STREAM_ID => $stream_id, self::P_FACE_IDS => $diff_faces]);
                    }
                }

                //delete all unattached faces in RBT
                $query = "select f.face_id from frs_faces f where f.face_id not in (select fl.face_id from frs_links_faces fl)";
                $result = $this->db->get($query, [], []);
                if ($result === false) {
                    echo("Query failed: " . print_r($query, true) . PHP_EOL);
                    return false;
                }

                foreach ($result as $row) {
                    $face_id = $row["face_id"];
                    if ($this->checkIgnoredSyncingFace($face_id))
                        continue;

                    $this->deleteFaceId($face_id);
                }

                return true;
            }

            private function syncDataLprs(): bool {
                // we need only LPRS API servers
                $lprs_servers = $this->lprsServers();

                $rbt_all_data = [];
                $lprs_streams = [];
                $lprs_urls = [];
                foreach ($lprs_servers as $lprs_server) {
                    $lprs_urls[] = $lprs_server[self::FRS_BASE_URL];
                    $rbt_all_data[$lprs_server[self::FRS_BASE_URL]] = [];
                    $lprs_streams[$lprs_server[self::FRS_BASE_URL]] = [];
                    $streams = $this->apiCallLprs($lprs_server[self::FRS_BASE_URL], self::M_LIST_STREAMS, null);
                    if ($streams[self::P_CODE] > 204)
                    {
                        echo("Call to API method " . self::M_LIST_STREAMS . " failed with result: " . $streams[self::P_CODE] . PHP_EOL);
                        return false;
                    }

                    if ($streams && isset($streams[self::P_DATA]) && is_array($streams[self::P_DATA])) {
                        foreach ($streams[self::P_DATA] as $item) {
                            $lprs_streams[$lprs_server[self::FRS_BASE_URL]][$item[self::P_STREAM_ID]] = $item[self::P_CONFIG];
                        }
                    }
                }

                $query = "
                    select
                        c.frs,
                        c.camera_id,
                        c.rc_area,
                        c.ext
                    from
                        cameras c
                    where
                        length(c.frs) > 1
                    order by
                        1, 2
                ";

                $rbt_data = $this->db->get($query);
                if ($rbt_data === false) {
                    echo("Query failed: " . print_r($query, true) . PHP_EOL);
                    return false;
                }

                if (is_array($rbt_data))
                    foreach ($rbt_data as $item) {
                        $lprs_base_url = $item['frs'];

                        if (!in_array($lprs_base_url, $lprs_urls))
                            continue;

                        $stream_id = strval($item['camera_id']);
                        $config = [
                            self::C_SCREENSHOT_URL => $this->config["api"]["internal"] . "/frs/camshot/" . $stream_id,
                            self::C_CALLBACK_URL => $this->config["api"]["internal"] . "/lprs/callback?stream_id=" . $stream_id
                        ];
                        if (isset($item['rc_area']) && $item['rc_area'] !== "null") {
                            $area = json_decode($item['rc_area'], true);
                            if (is_array($area) && count($area) > 0) {
                                $work_area = [[]];
                                foreach ($area as $it) {
                                    $work_area[0][] = [$it['x'], $it['y']];
                                }
                                $config[self::C_WORK_AREA] = $work_area;
                            }
                        }
                        if (isset($item['ext']) && $item['ext'] !== "null") {
                            $ext = json_decode($item['ext'], true);
                            if (is_array($ext)) {
                                foreach ($ext as $k => $v) {
                                    $config[$k] = $v;
                                }
                            }
                        }
                        $rbt_all_data[$lprs_base_url][$stream_id] = $config;
                    }

                foreach ($rbt_all_data as $k => $v) {
                    $diff = array_replace_recursive(
                        array_diff_assoc_recursive($rbt_all_data[$k], $lprs_streams[$k]),
                        array_diff_assoc_recursive($lprs_streams[$k], $rbt_all_data[$k]),
                    );
                    $keys = array_keys($diff);
                    foreach ($keys as $stream_id) {
                        if (array_key_exists($stream_id, $rbt_all_data[$k])) {
                            $stream_id = strval($stream_id);
                            $params = [self::P_STREAM_ID => $stream_id, self::P_CONFIG => $rbt_all_data[$k][$stream_id]];
                            $this->apiCallLprs($k, self::M_ADD_STREAM, $params);
                        }
                    }
                }

                foreach ($lprs_streams as $k => $v) {
                    $diff = array_diff_key($lprs_streams[$k], $rbt_all_data[$k]);
                    $keys = array_keys($diff);
                    foreach ($keys as $stream_id) {
                        $stream_id = strval($stream_id);
                        $params = [self::P_STREAM_ID => $stream_id];
                        $this->apiCallLprs($k, self::M_REMOVE_STREAM, $params);
                    }
                }

                return true;
            }

            private function syncData(): bool {
                $servers = $this->servers();
                if (!is_array($servers)) {
                    echo("frs section is incorrect." . PHP_EOL);
                    return false;
                }

                $defaultsOk = true;
                foreach ($servers as $index => $server) {
                    $api = $server[self::API_TYPE] ?? null;
                    $config = $server[self::FRS_DEFAULT_CONFIG] ?? [];
                    if ($config === [] || !in_array($api, [self::API_FRS, self::API_LPRS], true)) {
                        continue;
                    }
                    if (!is_array($config) || array_is_list($config)) {
                        error_log("backends.frs.servers[$index].defaultConfig must be a JSON object");
                        $defaultsOk = false;
                        continue;
                    }

                    $url = $server[self::FRS_BASE_URL];
                    $response = $api === self::API_FRS
                        ? $this->apiCallFrs($url, self::M_SET_STREAM_DEFAULT_CONFIG, $config)
                        : $this->apiCallLprs($url, self::M_SET_STREAM_DEFAULT_CONFIG, $config);
                    $code = $response[self::P_CODE] ?? 500;
                    if ($code != 204) {
                        error_log(self::M_SET_STREAM_DEFAULT_CONFIG . " failed for backends.frs.servers[$index] ($api), code $code");
                        $defaultsOk = false;
                    }
                }

                $r1 = $this->syncDataFrs();
                $r2 = $this->syncDataLprs();

                return $defaultsOk && $r1 && $r2;
            }

            private function removeExpiredLicensePlateNumbers(): bool {
                debugMsg("Start of removing expired license plate numbers.");
                $query = "
                    delete from
                        link_lp_flat
                    where
                        valid_to is not null
                        and valid_to < now()
                ";
                try {
                    $this->db->exec($query);
                    debugMsg("End of removing expired license plate numbers.");
                    return true;
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }
                return false;
            }

            /**
             * @inheritDoc
             */

            public function attachFaceIdFrs($face_id, $flat_id, $house_subscriber_id): bool {
                $query = "
                    select
                        face_id
                    from
                        frs_links_faces
                    where
                        flat_id = :flat_id
                        and house_subscriber_id = :house_subscriber_id
                        and face_id = :face_id";
                $r = $this->db->get($query, [
                    ":flat_id" => $flat_id,
                    ":house_subscriber_id" => $house_subscriber_id,
                    ":face_id" => $face_id,
                ], [], [self::PDO_SINGLIFY]);
                if ($r)
                    return true;

                $query = "
                    insert into frs_links_faces(face_id, flat_id, house_subscriber_id)
                    values(:face_id, :flat_id, :house_subscriber_id)";
                $r = $this->db->insert($query, [
                    ":face_id" => $face_id,
                    ":house_subscriber_id" => $house_subscriber_id,
                    ":flat_id" => $flat_id,
                ]);

                if ($r !== false) {
                    $this->ignoreSyncingFaceId($face_id);
                }

                if ($r === false)
                    return false;

                return true;
            }

            /**
             * @inheritDoc
             */

            public function detachFaceIdFrs($face_id, $house_subscriber_id): bool {
                $query = "select flat_id from frs_links_faces where face_id = :face_id and house_subscriber_id = :house_subscriber_id";
                $r = $this->db->get($query, [
                    ":face_id" => $face_id,
                    ":house_subscriber_id" => $house_subscriber_id],
                    [], [self::PDO_SINGLIFY]);
                if (!$r) {
                    return false;
                }

                $query = "delete from frs_links_faces where face_id = :face_id and house_subscriber_id = :house_subscriber_id";
                $r =  $this->db->modify($query, [
                    ":face_id" => $face_id,
                    ":house_subscriber_id" => $house_subscriber_id,
                ]);

                if ($r !== false) {
                    $this->ignoreSyncingFaceId($face_id);
                }

                if ($r === false)
                    return false;

                return true;
            }

            /**
             * @inheritDoc
             */

            public function detachFaceIdFromFlatFrs($face_id, $flat_id): bool {
                $query = "delete from frs_links_faces where face_id = :face_id and flat_id = :flat_id";
                $r = $this->db->modify($query, [
                    ":face_id" => $face_id,
                    ":flat_id" => $flat_id,
                ]);

                if ($r !== false) {
                    $this->ignoreSyncingFaceId($face_id);
                }

                if ($r === false)
                    return false;

                return true;
            }

            /**
             * @inheritDoc
             */

            public function getFlatsByFaceIdFrs($face_id, $entrance_id): array {
                // TODO: perhaps some of this data should be retrieved from households backend
                $query = "
                    select
                        flf.flat_id
                    from
                        houses_entrances_flats hef
                        inner join frs_links_faces flf
                            on hef.house_flat_id = flf.flat_id
                    where
                        hef.house_entrance_id = :entrance_id
                        and flf.face_id = :face_id";
                $r = $this->db->get($query, [
                    ":entrance_id" => $entrance_id,
                    ":face_id" => $face_id,
                ], [
                    "flat_id" => "flatId",
                ]);

                $result = [];
                if ($r) {
                    foreach ($r as $row) {
                        $result[] = $row["flatId"];
                    }
                }

                return $result;
            }

            /**
             * @inheritDoc
             */

            public function isLikedFlagFrs($flat_id, $subscriber_id, $face_id, $event_uuid, $is_owner): array {
                $registered_face_id = null;
                $is_liked1 = false;
                if ($event_uuid !== null) {
                    $query = "select face_id from frs_faces where event_uuid = :event_uuid";
                    $r = $this->db->get($query, [":event_uuid" => $event_uuid], [], [self::PDO_SINGLIFY]);
                    if ($r) {
                        $registered_face_id = $r["face_id"];
                        $query = "select face_id from frs_links_faces where flat_id = ". $flat_id . " and face_id = ". $registered_face_id;
                        if (!$is_owner) {
                            $query .= " and house_subscriber_id = " . $subscriber_id;
                        }
                        $is_liked1 = count($this->db->get($query)) > 0;
                        if (!$is_liked1) {
                            $registered_face_id = null;
                        }
                    }
                }
                $is_liked2 = false;
                if ($face_id !== null) {
                    $query = "select face_id from frs_links_faces where flat_id = ". $flat_id . " and face_id = ". $face_id;
                    if (!$is_owner) {
                        $query .= " and house_subscriber_id = " . $subscriber_id;
                    }
                    $is_liked2 = count($this->db->get($query)) > 0;
                    if ($is_liked2) {
                        $registered_face_id = $face_id;
                    }
                }

                return [$is_liked1 || $is_liked2, $registered_face_id];
            }

            /**
             * @inheritDoc
             */

            public function faceIdBelongsToFlatIdFrs($face_id, $flat_id): bool
            {
                $query = "
                    select
                        true result
                    where
                      exists(
                        select
                          1
                        from
                            frs_links_faces lf
                        where
                            lf.face_id = :face_id
                            and lf.flat_id = :flat_id
                      )
                ";
                $r = $this->db->get($query, [":face_id" => $face_id, ":flat_id" => $flat_id], [], [self::PDO_SINGLIFY]);

                return $r && $r['result'] === true;
            }

            /**
             * @inheritDoc
             */

            public function listFacesFrs($flat_id, $subscriber_id, $is_owner = false): array {
                $query1 = "
                    select distinct
                        ff.face_id,
                        ff.face_uuid,
                        lfsg.subscriber_group_id group_id
                    from
                        frs_links_faces lf
                        inner join frs_faces ff
                            on lf.face_id = ff.face_id
                        left join link_face_subscriber_group lfsg
                            on lf.face_id = lfsg.face_id
                            and exists(select 1 from subscriber_groups sg where sg.subscriber_group_id = lfsg.subscriber_group_id and sg.house_subscriber_id = :subscriber_id)
                    where
                        lf.flat_id = :flat_id
                    order by
                        ff.face_id
                ";

                $query2 = "
                    select distinct
                        ff.face_id,
                        ff.face_uuid,
                        lfsg.subscriber_group_id group_id
                    from
                        frs_links_faces lf
                        inner join frs_faces ff
                            on lf.face_id = ff.face_id
                        left join link_face_subscriber_group lfsg
                            on lf.face_id = lfsg.face_id
                            and exists(select 1 from subscriber_groups sg where sg.subscriber_group_id = lfsg.subscriber_group_id and sg.house_subscriber_id = :subscriber_id)
                    where
                        lf.flat_id = :flat_id
                        and lf.house_subscriber_id = :subscriber_id
                    order by
                        ff.face_id
                ";

                if ($is_owner) {
                    $query = $query1;
                } else {
                    $query = $query2;
                }
                $r = $this->db->get($query, [":flat_id" => $flat_id, ":subscriber_id" => $subscriber_id], []);

                $list_faces = [];
                foreach ($r as $row) {
                    $list_faces[] = [self::P_FACE_ID => $row['face_id'], self::P_FACE_IMAGE => $row['face_uuid'], self::P_GROUP_ID => $row['group_id']];
                }

                return $list_faces;
            }

            /**
             * @inheritDoc
             */

            public function getRegisteredFaceIdFrs($event_uuid) {
                $query = "select face_id from frs_faces where event_uuid = :event_uuid";
                $r = $this->db->get($query, [":event_uuid" => $event_uuid], [], [self::PDO_SINGLIFY]);
                if ($r)
                    return $r["face_id"];

                return false;
            }

            public function faceBelongsToSubscriberFrs(int $face_id, int $subscriber_id): bool
            {
                $query = "
                    select
                        true result
                    where
                      exists(
                        select
                          1
                        from
                            frs_links_faces lf
                        where
                            lf.face_id = :face_id
                            and lf.house_subscriber_id = :subscriber_id
                      )
                ";
                $r = $this->db->get($query, [":face_id" => $face_id, ":subscriber_id" => $subscriber_id], [], [self::PDO_SINGLIFY]);

                return $r && $r['result'] === true;
            }

            /**
             * @inheritDoc
             */

            public function attachFaceToGroupFrs(int $face_id, int $group_id, int $subscriber_id): bool
            {
                $r = false;
                try {
                    $query = "
                        delete from
                            link_face_subscriber_group lfsg
                        where
                            lfsg.face_id = :face_id
                            and exists(select 1 from subscriber_groups sg where sg.subscriber_group_id = lfsg.subscriber_group_id and sg.house_subscriber_id = :subscriber_id);
                    ";
                    $this->db->modify($query, [
                        "face_id" => $face_id,
                        "subscriber_id" => $subscriber_id,
                    ]);

                    $query = "
                        insert into link_face_subscriber_group(face_id, subscriber_group_id)
                        values(:face_id, :group_id)
                    ";
                    $r = $this->db->modify($query, [
                        "face_id" => $face_id,
                        "group_id" => $group_id,
                    ]);
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return $r;
            }

            /**
             * @inheritDoc
             */

            public function detachFaceFromGroupFrs(int $face_id, int $group_id): bool
            {
                $query = "
                    delete from
                        link_face_subscriber_group
                    where
                        face_id = :face_id
                        and subscriber_group_id = :group_id
                ";

                return $this->db->modify($query, [
                    "face_id" => $face_id,
                    "group_id" => $group_id,
                ]) !== false;
            }

            /**
             * @inheritDoc
             */

            public function getFaceGroupIdFrs(int $flat_id, int $subscriber_id, int $face_id): ?int
            {
                $r = null;
                try {
                    $query = "
                        select
                            sg.subscriber_group_id
                        from
                            subscriber_groups sg
                            inner join link_face_subscriber_group lfsg
                              on sg.subscriber_group_id = lfsg.subscriber_group_id
                        where
                            sg.flat_id = :flat_id
                            and sg.house_subscriber_id = :subscriber_id
                            and lfsg.face_id = :face_id
                    ";
                    $qr = $this->db->get($query, [":flat_id" => $flat_id, ":face_id" => $face_id, ":subscriber_id" => $subscriber_id], [], [self::PDO_SINGLIFY]);
                    if ($qr && is_array($qr)) {
                        $r = $qr["subscriber_group_id"] ?? null;
                    }
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }

                return $r;
            }

            /**
             * @inheritDoc
             */
            public function getFacesFromGroupIdFrs(int $group_id): array
            {
                $r = [];
                try {
                    $query = "
                        select
                            lfsg.face_id
                        from
                            link_face_subscriber_group lfsg
                        where
                            lfsg.subscriber_group_id = :group_id
                    ";
                    $qr = $this->db->get($query, [":group_id" => $group_id], []);
                    foreach ($qr as $row) {
                        $r[] = $row['face_id'];
                    }
                } catch (Exception $e) {
                    error_log(print_r($e, true));
                }
                return $r;
            }

            /**
             * @inheritDoc
             */

            public function clusterFacesBySimilarityFrs(string $prefix_name, int $subscriber_id, int $flat_id, bool $is_owner = false): bool
            {
                $frs_servers = $this->frsServers() ?? [];
                if (is_array($frs_servers) && count($frs_servers) > 0) {
                    $frs_server = $frs_servers[0];
                } else {
                    return false;
                }

                // select all subscriber faces (flat owner gets faces of all flat subscribers)
                $params = [":flat_id" => $flat_id];
                $subscriber_filter = "";
                if (!$is_owner) {
                    $subscriber_filter = "and lf.house_subscriber_id = :subscriber_id";
                    $params[":subscriber_id"] = $subscriber_id;
                }
                $query = "
                    select distinct
                      lf.face_id
                    from
                      frs_links_faces lf
                    where
                      lf.flat_id = :flat_id
                      $subscriber_filter
                    order by
                      1
                ";
                $r = $this->db->get($query, $params, []);
                $faces_all = [];
                foreach ($r as $row) {
                    $faces_all[] = $row['face_id'];
                }

                if (count($faces_all) == 0)
                    return true;

                // select faces already in subscriber groups, including faces of other flat subscribers
                $query = "
                    select
                      lfsg.face_id,
                      lfsg.subscriber_group_id
                    from
                      link_face_subscriber_group lfsg
                      inner join subscriber_groups sg
                        on sg.subscriber_group_id = lfsg.subscriber_group_id
                    where
                      sg.flat_id = :flat_id
                      and sg.house_subscriber_id = :subscriber_id
                    order by
                      1
                ";
                $r = $this->db->get($query, [":flat_id" => $flat_id, ":subscriber_id" => $subscriber_id], []);
                $face_to_group = [];
                foreach ($r as $row) {
                    $face_to_group[$row['face_id']] = $row['subscriber_group_id'];
                }

                $similarity = $this->config["backends"]["frs"]["face_clustering_similarity_threshold"] ?? 0.5;
                $method_params = [
                    self::P_FACE_IDS => $faces_all,
                    self::P_SIMILARITY => $similarity,
                ];

                $response = $this->apiCallFrs($frs_server[self::FRS_BASE_URL], self::M_CLUSTER_FACES_BY_SIMILARITY, $method_params);
                if ($response === false) {
                    return false;
                }

                $is_ok = true;
                if ($response[frs::P_CODE] == frs::R_CODE_OK && $response[frs::P_DATA]) {
                    $households = loadBackend("households");
                    $frs = loadBackend("frs");
                    $clustered_faces = $response[frs::P_DATA];

                    $new_face_to_group = [];
                    $new_clustered_faces = [];

                    foreach ($clustered_faces as $cluster) {
                        $group_id = null;

                        // Find the first face in the cluster
                        // that is already assigned to a user group.
                        foreach ($cluster as $face_id) {
                            if (isset($face_to_group[$face_id])) {
                                $group_id = $face_to_group[$face_id];
                                break;
                            }
                        }

                        $new_cluster = [];

                        foreach ($cluster as $face_id) {
                            // The face is already assigned to a group.
                            if (isset($face_to_group[$face_id])) {
                                continue;
                            }

                            // A face with an existing group was found in the cluster,
                            // so assign the new face to that group.
                            if ($group_id !== null) {
                                $new_face_to_group[$face_id] = $group_id;
                            } else {
                                // The face remains unassigned to any group.
                                $new_cluster[] = $face_id;
                            }
                        }

                        if (!empty($new_cluster)) {
                            $new_clustered_faces[] = $new_cluster;
                        }
                    }

                    foreach ($new_face_to_group as $face_id => $group_id) {
                        $r = $frs->attachFaceToGroupFrs($face_id, $group_id, $subscriber_id);
                        $is_ok = $is_ok && ($r === true);
                    }

                    foreach ($new_clustered_faces as $i => $cluster) {
                        $group_id = $households->addSubscriberGroup($subscriber_id, $flat_id, $prefix_name . ' ' . $i + 1);
                        if ($group_id > 0) {
                            foreach ($cluster as $face_id) {
                                $r = $frs->attachFaceToGroupFrs($face_id, $group_id, $subscriber_id);
                                $is_ok = $is_ok && ($r === true);
                            }
                        } else {
                            $is_ok = false;
                        }
                    }
                } elseif ($response[frs::P_CODE] != 204) {
                    $is_ok = false;
                }

                return $is_ok;
            }

            /**
             * @inheritDoc
             */
            public function getAdditionalFeaturesFrs(): array {
                $frs_servers = $this->frsServers() ?? [];
                if (is_array($frs_servers) && count($frs_servers) > 0) {
                    $frs_server = $frs_servers[0];
                } else {
                    return [];
                }

                $response = $this->apiCallFrs($frs_server[self::FRS_BASE_URL], self::M_ADDITIONAL_FEATURES, null);
                if ($response && $response[self::P_CODE] == self::R_CODE_OK && $response[self::P_DATA]) {
                    return $response[self::P_DATA];
                }

                return [];
            }

            /**
             * @inheritDoc
             */
            public function apiCallLprs($base_url, $method, $params) {
                $l = strlen($base_url);
                if ($l <= 1)
                    return false;

                if ($base_url[$l - 1] !== "/")
                    $base_url .= "/";

                $api_url = $base_url . $method;
                $curl = curl_init();
                if ($params)
                    $data = json_encode($params);
                else
                    $data = "";
                $headers = ['Expect:', 'Accept: application/json', 'Content-Type: application/json'];

                // X-Balancer-Data header
                if (($method === self::M_START_WORKFLOW || $method === self::M_STOP_WORKFLOW)
                    && isset($params[self::P_STREAM_ID])) {
                    $headers[] = 'X-Balancer-Data: ' . $params[self::P_STREAM_ID];
                }

                $auth_token = $this->getAuthToken($base_url);
                if (isset($auth_token)) {
                    $headers[] = 'Authorization: Bearer ' . $auth_token;
                }
                $options = [
                    CURLOPT_URL => $api_url,
                    CURLOPT_POST => 1,
                    CURLOPT_POSTFIELDS=> $data,
                    CURLOPT_RETURNTRANSFER => 1,
                    CURLOPT_HTTPHEADER => $headers,
                    CURLOPT_TIMEOUT => @$this->config['backends']['frs']['http_timeout'] ?? 3
                ];
                curl_setopt_array($curl, $options);
                $response = curl_exec($curl);
                $response_code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                curl_close($curl);
                if ($response_code == 0 || $response_code >= 204) {
                    return [self::P_CODE => $response_code > 0 ? $response_code : 500];
                } else {
                    return json_decode($response, true);
                }
            }

            /**
             * @inheritDoc
             */
            public function getSupportedPlateNumberFormats(): array {
                $default_data = [
                    ["countryCode" => "ru", "regex" => "^[ABCEHKMOPTXY][0-9]{3}[ABCEHKMOPTXY]{2}[0-9]{2,3}$"]
                ];

                $lprs_servers = $this->lprsServers() ?? [];
                if (is_array($lprs_servers) && count($lprs_servers) > 0) {
                    $lprs_server = $lprs_servers[0];
                } else {
                    return $default_data;
                }

                $response = $this->apiCallLprs($lprs_server[self::FRS_BASE_URL], self::M_GET_SUPPORTED_PLATE_NUMBER_FORMATS, null);
                if ($response && $response[self::P_CODE] == self::R_CODE_OK && $response[self::P_DATA]) {
                    return $response[self::P_DATA];
                }

                return $default_data;
            }
        }
    }
