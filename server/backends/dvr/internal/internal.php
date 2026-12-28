<?php

    /**
     * backends dvr namespace
     */

    namespace backends\dvr {

        use InvalidArgumentException;

        require_once __DIR__ . '/RbtAuthBackend.php';

        class internal extends dvr {

            private $rbtAuthBackend;

            private function authBackendTokens() {
                if (!$this->rbtAuthBackend) {
                    $this->rbtAuthBackend = new RbtAuthBackend($this->redis);
                }
                return $this->rbtAuthBackend;
            }

            public function cron($part) {
                if ($part !== 'minutely') {
                    return true;
                }
                $ok = true;
                foreach ($this->getDVRServers() ?: [] as $server) {
                    if (!RbtAuthBackend::enabled($server)) {
                        continue;
                    }
                    try {
                        $this->authBackendTokens()->rotate($server);
                    } catch (\Throwable $error) {
                        // Do not pass config/exception traces (which can contain secrets) to logs.
                        error_log('RBT authbackend rotation failed: ' . $error->getMessage());
                        $ok = false;
                    }
                }
                return $ok;
            }

            private function getForpostTokenParams($dvr) {
                if (!@$dvr['token']) {
                    return [];
                }

                parse_str($dvr['token'], $params);
                return is_array($params) ? $params : [];
            }

            private function getForpostAuthParams($dvr) {
                if (@$dvr['login'] && @$dvr['password']) {
                    return [
                        "AdminLogin" => $dvr['login'],
                        "AdminPassword" => $dvr['password'],
                    ];
                }

                $token_params = $this->getForpostTokenParams($dvr);
                if (@$token_params['AdminLogin'] && @$token_params['AdminPassword']) {
                    return [
                        "AdminLogin" => $token_params['AdminLogin'],
                        "AdminPassword" => $token_params['AdminPassword'],
                    ];
                }

                return [];
            }

            private function getForpostCamParams($cam) {
                $parsed_url = parse_url($cam['dvrStream']);
                $params = [];

                if (isset($parsed_url['query'])) {
                    parse_str($parsed_url['query'], $params);
                }

                return $params;
            }

            private function getForpostApiUrl($dvr, $path) {
                $parsed_url = parse_url($dvr['url']);
                $scheme = isset($parsed_url['scheme']) ? $parsed_url['scheme'] . '://' : '';
                $host = $parsed_url['host'] ?? '';
                $port = isset($parsed_url['port']) ? ':' . $parsed_url['port'] : '';

                return "$scheme$host$port$path";
            }

            private function forpostSystemApi($cam, $dvr, $path, $params = []) {
                $request_params = array_merge(
                    $this->getForpostTokenParams($dvr),
                    $this->getForpostAuthParams($dvr),
                    $this->getForpostCamParams($cam),
                    $params
                );

                $curl = curl_init();
                curl_setopt($curl, CURLOPT_POST, 1);
                curl_setopt($curl, CURLOPT_URL, $this->getForpostApiUrl($dvr, $path));
                curl_setopt($curl, CURLOPT_POSTFIELDS, $request_params);
                curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
                $response = json_decode(curl_exec($curl), true);
                curl_close($curl);

                return $response;
            }

            function getRangesForNimble($host, $port, $stream, $token) {

                $salt= rand(0, 1000000);
                $str2hash = $salt . "/". $token;
                $md5raw = md5($str2hash, true);
                $base64hash = base64_encode($md5raw);
                $request_url = "http://$host:$port/manage/dvr_status/$stream?timeline=true&salt=$salt&hash=$base64hash";

                $data = json_decode(file_get_contents($request_url), true);

                $result = [
                    [
                    "stream" => $stream,
                    "ranges" => []
                    ]
                ];

                foreach( $data[0]["timeline"] as $range) {
                    $result[0]["ranges"][] = ["from" => $range["start"], "duration" => $range["duration"]];
                }

                return $result;
            }

            /**
             * @inheritDoc
             */

            public function getDVRServerForCam($cam) {
                $dvr_servers = $this->getDVRServers();

                $dvrStream = $cam['dvrStream'] ?? '';
                $url = parse_url($dvrStream);
                $scheme = @$url["scheme"] ?: 'http';
                $port = @((int)$url["port"]) ?: false;

                if (!$port && $scheme == 'http') $port = 80;
                if (!$port && $scheme == 'https') $port = 443;

                $result = [ 'type' => 'flussonic' ]; // result by default if server not found in dvr_servers settings

                foreach ($dvr_servers as $server) {
                    $u = parse_url($server['url']);

                    if (RbtAuthBackend::enabled($server)) {
                        // Host/port distinguish local streamer settings and Redis keys.
                        try {
                            $cameraKey = RbtToken::streamerKey($dvrStream);
                        } catch (InvalidArgumentException) {
                            continue;
                        }

                        if (RbtToken::streamerKey($server['url']) === $cameraKey) {
                            return $server;
                        }
                        continue;
                    }

                    if (
                        ($u['scheme'] == $scheme) &&
                        (!@$u['user'] || @$u['user'] == @$url["user"]) &&
                        (!@$u['pass'] || @$u['pass'] == @$url["pass"]) &&
                        ($u['host'] == ($url["host"] ?? null)) &&
                        (!@$u['port'] || $u['port'] == $port)
                    ) {
                        $result = $server;
                        break;
                    }
                }

                return $result;
            }

            /**
             * @inheritDoc
             */

            public function getDVRTokenForCam($cam, $subscriberId) {
                $server = $this->getDVRServerForCam($cam);
                if (RbtAuthBackend::enabled($server)) {
                    return $this->authBackendTokens()->token($server, $cam, $subscriberId);
                }
                return $this->getDVRServiceTokenForCam($cam);
            }

            protected function getDVRServiceTokenForCam($cam) {
                // Implementation for a static token configured for the DVR server.

                $dvrServer = $this->getDVRServerForCam($cam);

                if ($dvrServer['type'] === 'manul') {
                    // The Manul IP backend still requires a non-empty playback token.
                    return 'public';
                }

                if (RbtAuthBackend::enabled($dvrServer)) {
                    return $this->authBackendTokens()->token($dvrServer, $cam, -1);
                }

                $result = '';

                if ($dvrServer) {
                    $result = strval(@$dvrServer['token'] ?: '');
                }

                if (@$dvrServer['type'] == 'forpost') {
                    // Клиентский token целиком (AdminLogin, UserLogin, Format=HLS и т.д.)
                    if (@$dvrServer['token']) {
                        return strval($dvrServer['token']);
                    }

                    $auth = $this->getForpostAuthParams($dvrServer);
                    if (@$auth['AdminLogin'] && @$auth['AdminPassword']) {
                        return 'AdminLogin=' . $auth['AdminLogin'] . '&AdminPassword=' . $auth['AdminPassword'];
                    }
                }

                // Если токен явно присутствует в DVR-URL Flussonic, то используем его.
                if ($dvrServer['type'] == 'flussonic' || $dvrServer['type'] == 'sesame') {

                    $parsed_url = parse_url($cam['dvrStream']);

                    $scheme   = isset($parsed_url['scheme']) ? $parsed_url['scheme'] . '://' : '';
                    $host     = isset($parsed_url['host']) ? $parsed_url['host'] : '';
                    $port     = isset($parsed_url['port']) ? ':' . $parsed_url['port'] : '';
                    $user     = isset($parsed_url['user']) ? $parsed_url['user'] : '';
                    $pass     = isset($parsed_url['pass']) ? ':' . $parsed_url['pass']  : '';
                    $pass     = ($user || $pass) ? "$pass@" : '';
                    $path     = isset($parsed_url['path']) ? $parsed_url['path'] : '';
                    $query    = isset($parsed_url['query']) ? '?' . $parsed_url['query'] : '';

                    $token = false;
                    if (isset($parsed_url['query'])) {
                        parse_str($parsed_url['query'], $parsed_query);
                        $token = isset($parsed_query['token']) ? $parsed_query['token'] : false;
                    }

                    // Если токен явно присутствует в URL, то возвращаем его.
                    if ($token) {
                        return $token;
                    }

                    // Если в конфигурации присутствует secure_token, используем его, генерируем токен
                    if (null !== $secureToken = $dvrServer['secure_token'] ?? null) {
                        $stream_name = strtok(ltrim($path, '/'), '/');

                        $start_time = time() - 300;
                        $end_time = $start_time + ($dvrServer['secure_token_ttl'] ?? 10800);

                        $salt = bin2hex(openssl_random_pseudo_bytes(16));
                        $hash = sha1($stream_name . 'no_check_ip' . $start_time . $end_time . $secureToken . $salt);

                        return implode('-', [$hash, $salt, $end_time, $start_time]);
                    }

                }
                // по умолчанию возвращаем токен, заданный для DVR сервера
                return $result;
            }

            /**
             * @inheritDoc
             */

            public function getDVRStreamURLForCam($cam) {
                $dvrStream = $cam['dvrStream'] ?? '';
                $dvrServer = $this->getDVRServerForCam($cam);

                // The player appends the HLS playlist and token to this base URL.
                if (in_array($dvrServer['type'], ['flussonic', 'sesame', 'manul'], true)) {
                    $parsed_url = parse_url($dvrStream);

                    $scheme   = isset($parsed_url['scheme']) ? $parsed_url['scheme'] . '://' : '';
                    $host     = isset($parsed_url['host']) ? $parsed_url['host'] : '';
                    $port     = isset($parsed_url['port']) ? ':' . $parsed_url['port'] : '';
                    $user     = isset($parsed_url['user']) ? $parsed_url['user'] : '';
                    $pass     = isset($parsed_url['pass']) ? ':' . $parsed_url['pass']  : '';
                    $pass     = ($user || $pass) ? "$pass@" : '';
                    $path     = isset($parsed_url['path']) ? $parsed_url['path'] : '';
                    $query    = isset($parsed_url['query']) ? '?' . $parsed_url['query'] : '';

                    if ($path && $path[0] == '/') {
                        $path = substr($path, 1);
                    }

                    $path = explode("/", $path);

                    $stream_name = $path[0];

                    $dvrStream = "$scheme$user$pass$host$port/$stream_name";

                }

                return $dvrStream;
            }

            /**
             * @inheritDoc
             */

            public function getDVRServers() {
                return @$this->config["backends"]["dvr"]["servers"];
            }

            /**
             * @inheritDoc
             */

            public function getUrlOfRecord($cam, $subscriberId, $start, $finish) {
                $dvr = $this->getDVRServerForCam($cam);
                $request_url = false;

                switch ($dvr['type']) {

                    case 'nimble':
                        // Nimble Server
                        $path = parse_url($cam['dvrStream'], PHP_URL_PATH);
                        if ( $path[0] == '/' ) $path = substr($path,1);
                        $stream = $path;
                        $token = $dvr['management_token'];
                        $host = $dvr['management_ip'];
                        $port = $dvr['management_port'];
                        $start = $start;
                        $end = $finish;

                        $salt= rand(0, 1000000);
                        $str2hash = $salt . "/". $token;
                        $md5raw = md5($str2hash, true);
                        $base64hash = base64_encode($md5raw);
                        $request_url = "http://$host:$port/manage/dvr/export_mp4/$stream?start=$start&end=$end&salt=$salt&hash=$base64hash";
                        break;

                    case 'macroscop':
                        // Example:
                        // http://127.0.0.1:8080/exportarchive?login=root&password=&channelid=e6f2848c-f361-44b9-bbec-1e54eae777c0&fromtime=02.06.2022 08:47:05&totime=02.06.2022 08:49:05

                        $parsed_url = parse_url($cam['dvrStream']);

                        $scheme   = isset($parsed_url['scheme']) ? $parsed_url['scheme'] . '://' : '';
                        $host     = isset($parsed_url['host']) ? $parsed_url['host'] : '';
                        $port     = isset($parsed_url['port']) ? ':' . $parsed_url['port'] : '';
                        $user     = isset($parsed_url['user']) ? $parsed_url['user'] : '';
                        $pass     = isset($parsed_url['pass']) ? ':' . $parsed_url['pass']  : '';
                        $pass     = ($user || $pass) ? "$pass@" : '';
                        // $path     = isset($parsed_url['path']) ? $parsed_url['path'] : '';
                        $query    = isset($parsed_url['query']) ? '?' . $parsed_url['query'] : '';

                        $token = $this->getDVRTokenForCam($cam, $subscriberId);
                        if ($token !== '') {
                            $query = $query . "&$token";
                        }

                        if (isset($parsed_url['query'])) {
                            parse_str($parsed_url['query'], $parsed_query);
                            $channel_id = isset($parsed_query['channelid']) ? $parsed_query['channelid'] : '';
                        }
                        $from_time = urlencode(gmdate("d.m.Y H:i:s", $start));
                        $to_time = urlencode(gmdate("d.m.Y H:i:s", $finish));

                        $request_url = "$scheme$user$pass$host$port/exportarchive$query&fromtime=$from_time&totime=$to_time";
                        break;

                    case 'trassir':
                        // Example:
                        // 1. Получить sid
                        // GET https://server:port/login?username={username}&password={password}
                        // {
                        //     "success": 1,
                        //     "sid": {sid} // Уникальный идентификатор сессии, используется для остальных запросов
                        // }
                        $parsed_url = parse_url($cam['dvrStream']);

                        $scheme   = isset($parsed_url['scheme']) ? $parsed_url['scheme'] . '://' : '';
                        $host     = isset($parsed_url['host']) ? $parsed_url['host'] : '';
                        $port     = isset($parsed_url['port']) ? ':' . $parsed_url['port'] : '';
                        $user     = isset($parsed_url['user']) ? $parsed_url['user'] : '';
                        $pass     = isset($parsed_url['pass']) ? ':' . $parsed_url['pass']  : '';
                        $pass     = ($user || $pass) ? "$pass@" : '';
                        // $path     = isset($parsed_url['path']) ? $parsed_url['path'] : '';
                        $query    = isset($parsed_url['query']) ? '?' . $parsed_url['query'] : '';

                        $token = $this->getDVRTokenForCam($cam, $subscriberId);
                        if ($token !== '') {
                            $query = $query . "&$token";
                        }

                        $guid = false;
                        if (isset($parsed_url['query'])) {
                            parse_str($parsed_url['query'], $parsed_query);
                            $guid = isset($parsed_query['channel']) ? $parsed_query['channel'] : '';
                        }
                        $from_time = urlencode(gmdate("d.m.Y H:i:s", $start));
                        $to_time = urlencode(gmdate("d.m.Y H:i:s", $finish));

                        $request_url = "$scheme$user$pass$host$port/login?$token";
                        $arrContextOptions=array(
                            "ssl"=>array(
                                "verify_peer"=>false,
                                "verify_peer_name"=>false,
                            ),
                        );
                        $sid_response = json_decode(file_get_contents($request_url, false, stream_context_create($arrContextOptions)), true);
                        $sid = @$sid_response["sid"] ?: false;
                        if (!$sid || !$guid) return false;

                        // 2. Запустить задачу на скачивание
                        // POST https://server:port/jit-export-create-task?sid={sid}
                        // {
                        //     "resource_guid": {guid}, // GUID Канала
                        //     "start_ts": 1596552540000000,
                        //     "end_ts": 1596552600000000,
                        //     "is_hardware": 0,
                        //     "prefer_substream": 0
                        // }
                        $url = "$scheme$user$pass$host$port/jit-export-create-task?sid=$sid";
                        $payload = [
                                "resource_guid" => $guid, // GUID Канала
                                "start_ts" => $start * 1000000,
                                "end_ts" => $finish * 1000000,
                                "is_hardware" => 0,
                                "prefer_substream" => 0
                        ];
                        $curl = curl_init();
                        curl_setopt($curl, CURLOPT_POST, 1);
                        if ($payload) {
                            curl_setopt($curl, CURLOPT_HTTPHEADER, array(
                                'Content-Type: appplication/json'
                            ));

                            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload));
                        }
                        curl_setopt($curl, CURLOPT_URL, $url);
                        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
                        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
                        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
                        $task_id_response = json_decode(curl_exec($curl), true);
                        curl_close($curl);
                        $success = @$task_id_response["success"] ?: false;
                        $task_id = @$task_id_response["task_id"] ?: false;
                        if ($success != 1 || !$task_id) return false;

                        // 3. проверяем готовность файла для скачивания
                        // POST https://server:port/jit-export-task-status?sid={sid}
                        // sid - Идентификатор сессии
                        // Тело запроса:
                        // {
                        //     "task_id": {task_id}
                        // }
                        // Корректный ответ от сервера:
                        // {
                        //     "success": 1,
                        //     "active" : true, // состояние задачи
                        //     "done" : false, // индикатор завершения задачи на сервере
                        //     "progress" : 3, // процент завершения задачи
                        //     "sended" : 30456, // количество байт видео, отосланных сервером
                        // }

                        $url = "$scheme$user$pass$host$port/jit-export-task-status?sid=$sid";

                        $payload = [
                                "task_id" => $task_id
                        ];

                        $active = false;
                        $attempts_count = 30;
                        while(!$active && $attempts_count > 0) {
                            $curl = curl_init();
                            curl_setopt($curl, CURLOPT_POST, 1);
                            if ($payload) {
                                curl_setopt($curl, CURLOPT_HTTPHEADER, array(
                                    'Content-Type: appplication/json'
                                ));

                                curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload));
                            }
                            curl_setopt($curl, CURLOPT_URL, $url);
                            curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
                            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
                            curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);

                            $task_id_response = json_decode(curl_exec($curl), true);
                            curl_close($curl);
                            $success = @$task_id_response["success"] ?: false;
                            $active = @$task_id_response["active"] ?: false;
                            if ($success == 1 || $active) break;
                            sleep(2);
                            $attempts_count = $attempts_count - 1;
                        }
                        if (!$active) return false;

                        // 4. получаем Url для загрузки файла
                        // GET https://server:port/jit-export-download?sid={sid}&task_id={task_id}

                        $request_url = "$scheme$user$pass$host$port/jit-export-download?sid=$sid&task_id=$task_id";
                        return $request_url;
                        break;

                    case "forpost":
                        $tz_string = @$this->config["mobile"]["time_zone"];
                        if (!isset($tz_string))
                            $tz_string = "UTC";
                        $tz = new \DateTimeZone($tz_string);
                        $tz_offset = $tz->getOffset(new \DateTime('now'));

                        $params = $this->getForpostCamParams($cam);
                        unset($params["Format"]);
                        $params["Container"] = "mp4";
                        $params["TS"] = $start;
                        $params["TZ"] = $tz_offset;
                        $params["Duration"] = ceil(($finish - $start) / 60);

                        $response = $this->forpostSystemApi($cam, $dvr, '/system-api/GetDownloadURL', $params);
                        $attempts_count = 300;
                        $file_url = @$response["URL"] ?? false;
                        while($attempts_count > 0) {
                            $urlHeaders = @get_headers($file_url);
                            if(strpos($urlHeaders[0], '200')) {
                                break;
                            } else {
                                sleep(2);
                                $attempts_count = $attempts_count - 1;
                            }
                        }
                        if(strpos($urlHeaders[0], '200')) {
                            return $file_url;
                        } else {
                            return false;
                        }

                        break;

                    default:
                        // Flussonic Server by default
                        $flussonic_token = $this->getDVRTokenForCam($cam, $subscriberId);
                        $from = $start;
                        $duration = (int)$finish - (int)$start;

                        $request_url = $this->getDVRStreamURLForCam($cam)."/archive-$from-$duration.mp4?token=$flussonic_token";
                }

                return $request_url;
            }

            /**
             * @inheritDoc
             */
            public function getUrlOfScreenshot($cam, $time = null) {
                $prefix = $this->getDVRStreamURLForCam($cam);
                if ($time === null)
                    $time = now();
                $dvr = $this->getDVRServerForCam($cam);
                $type = $dvr['type'];

                switch($type) {
                case 'nimble':
                    return "$prefix/dvr_thumbnail_$time.mp4";

                case 'macroscop':
                    $parsed_url = parse_url($cam['dvrStream']);

                    $scheme   = isset($parsed_url['scheme']) ? $parsed_url['scheme'] . '://' : '';
                    $host     = isset($parsed_url['host']) ? $parsed_url['host'] : '';
                    $port     = isset($parsed_url['port']) ? ':' . $parsed_url['port'] : '';
                    $user     = isset($parsed_url['user']) ? $parsed_url['user'] : '';
                    $pass     = isset($parsed_url['pass']) ? ':' . $parsed_url['pass']  : '';
                    $pass     = ($user || $pass) ? "$pass@" : '';
                    // $path     = isset($parsed_url['path']) ? $parsed_url['path'] : '';
                    $query    = isset($parsed_url['query']) ? '?' . $parsed_url['query'] : '';

                    if (isset($dvr['token'])) {
                        $token = $dvr['token'];
                        $query = $query . "&$token";
                    }

                    $start_time = urlencode(gmdate("d.m.Y H:i:s", $time));

                    $request_url = "$scheme$user$pass$host$port/site$query&withcontenttype=true&mode=archive&starttime=$start_time&resolutionx=480&resolutiony=270&streamtype=mainvideo";

                    return $request_url;

                case 'trassir':
                    // Example:
                    // 1. Получить sid
                    // GET https://server:port/login?username={username}&password={password}
                    // {
                    //     "success": 1,
                    //     "sid": {sid} // Уникальный идентификатор сессии, используется для остальных запросов
                    // }
                    $parsed_url = parse_url($cam['dvrStream']);

                    $scheme   = isset($parsed_url['scheme']) ? $parsed_url['scheme'] . '://' : '';
                    $host     = isset($parsed_url['host']) ? $parsed_url['host'] : '';
                    $port     = isset($parsed_url['port']) ? ':' . $parsed_url['port'] : '';
                    $user     = isset($parsed_url['user']) ? $parsed_url['user'] : '';
                    $pass     = isset($parsed_url['pass']) ? ':' . $parsed_url['pass']  : '';
                    $pass     = ($user || $pass) ? "$pass@" : '';
                    // $path     = isset($parsed_url['path']) ? $parsed_url['path'] : '';
                    $query    = isset($parsed_url['query']) ? '?' . $parsed_url['query'] : '';

                    $token = $this->getDVRTokenForCam($cam, $subscriberId);
                    if ($token !== '') {
                        $query = $query . "&$token";
                    }

                    $guid = false;
                    if (isset($parsed_url['query'])) {
                        parse_str($parsed_url['query'], $parsed_query);
                        $guid = isset($parsed_query['channel']) ? $parsed_query['channel'] : '';
                    }
                    $from_time = urlencode(gmdate("d.m.Y H:i:s", $start));
                    $to_time = urlencode(gmdate("d.m.Y H:i:s", $finish));

                    $request_url = "$scheme$user$pass$host$port/login?$token";
                    $arrContextOptions=array(
                        "ssl"=>array(
                            "verify_peer"=>false,
                            "verify_peer_name"=>false,
                        ),
                    );
                    $sid_response = json_decode(file_get_contents($request_url,false, stream_context_create($arrContextOptions)), true);
                    $sid = @$sid_response["sid"] ?: false;
                    if (!$sid || !$guid) break;

                    // 2. получение скриншота:
                    // GET https://server:port/screenshot/{guid}?timestamp={timestamp}&sid={sid}

                    // guid - GUID канала
                    // timestamp - Время формата YYYY-MM-DD HH:MM:SS / YYYY-MM-DDTHH:MM:SS / YYYYMMDD-HHMMSS / YYYYMMDDTHHMMSS
                    // sid - Идентификатор сессии

                    $timestamp = urlencode(date("Y-m-d H:i:s", $time));
                    $request_url = "$scheme$user$pass$host$port/screenshot/$guid?timestamp=$timestamp&sid=$sid";
                    return $request_url;
                    break;

                case "forpost":
                    $tz_string = @$this->config["mobile"]["time_zone"];
                    if (!isset($tz_string))
                        $tz_string = "UTC";
                    $tz = new \DateTimeZone($tz_string);
                    $tz_offset = $tz->getOffset(new \DateTime('now'));

                    $response = $this->forpostSystemApi($cam, $dvr, '/system-api/GetTranslationURL', [
                        "Format" => "JPG",
                        "TS" => $time,
                        "TZ" => $tz_offset,
                    ]);

                    return @$response["URL"] ?: false;

                default:
                    // Flussonic Server by default
                    $url = "$prefix/$time-preview.mp4";
                    $flussonic_token = $this->getDVRServiceTokenForCam($cam);
                    if ($flussonic_token !== '') {
                        $url .= "?token=" . $flussonic_token;
                    }
                    return $url;
                }
                return false;
            }

            private function getManulRanges($cam, $dvr) {
                $path = parse_url($this->getDVRStreamURLForCam($cam), PHP_URL_PATH);
                $stream = rawurldecode(ltrim((string)$path, '/'));
                $managementUrl = $dvr['management_url'] ?? $dvr['url'];
                $username = $dvr['management_username'] ?? '';
                $password = $dvr['management_password'] ?? '';
                if ($stream === '' || $username === '' || $password === '') {
                    return [];
                }

                $url = rtrim($managementUrl, '/') . '/api/ctrl/stream/' . rawurlencode($stream) . '/dvr/info';
                $curl = curl_init($url);
                if (!curl_setopt_array($curl, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT => 8,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
                    CURLOPT_USERNAME => $username,
                    CURLOPT_PASSWORD => $password,
                ])) {
                    curl_close($curl);
                    return [];
                }
                $body = curl_exec($curl);
                $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                curl_close($curl);
                if ($status !== 200 || $body === false) {
                    return [];
                }

                $response = json_decode($body, true);
                $intervals = $response['data']['ranges'] ?? null;
                if (($response['error_code'] ?? null) !== 0 || !is_array($intervals)) {
                    return [];
                }

                $ranges = [];
                foreach ($intervals as $interval) {
                    $from = $interval['from'] ?? null;
                    $duration = $interval['duration'] ?? null;
                    if (is_int($from) && $from >= 0 && is_int($duration) && $duration > 0) {
                        $ranges[] = ['from' => $from, 'duration' => $duration];
                    }
                }
                return [['stream' => $stream, 'ranges' => $ranges]];
            }

            /**
             * @inheritDoc
             */
            public function getRanges($cam, $subscriberId) {
                $dvr = $this->getDVRServerForCam($cam);
                if ($dvr['type'] === 'manul') {
                    return $this->getManulRanges($cam, $dvr);
                }
                if ($dvr['type'] == 'nimble') {
                    // Nimble Server
                    $path = parse_url($cam['dvrStream'], PHP_URL_PATH);
                    if ( $path[0] == '/' ) $path = substr($path,1);
                    $stream = $path;
                    $ranges = $this->getRangesForNimble( $dvr['management_ip'], $dvr['management_port'], $stream, $dvr['management_token'] );
                } elseif ($dvr['type'] == 'macroscop') {
                    // Macroscop Server
                    // $date = DateTime::createFromFormat("Y-m-d\TH:i:s.uP", "2018-02-23T11:29:16.434Z");
                    $parsed_url = parse_url($cam['dvrStream']);

                    $scheme   = isset($parsed_url['scheme']) ? $parsed_url['scheme'] . '://' : '';
                    $host     = isset($parsed_url['host']) ? $parsed_url['host'] : '';
                    $port     = isset($parsed_url['port']) ? ':' . $parsed_url['port'] : '';
                    $user     = isset($parsed_url['user']) ? $parsed_url['user'] : '';
                    $pass     = isset($parsed_url['pass']) ? ':' . $parsed_url['pass']  : '';
                    $pass     = ($user || $pass) ? "$pass@" : '';
                    // $path     = isset($parsed_url['path']) ? $parsed_url['path'] : '';
                    $query    = isset($parsed_url['query']) ? '?' . $parsed_url['query'] : '';

                    $token = $this->getDVRTokenForCam($cam, $subscriberId);
                    if ($token !== '') {
                        $query = $query . "&$token";
                    }

                    if (isset($parsed_url['query'])) {
                        parse_str($parsed_url['query'], $parsed_query);
                        $channel_id = isset($parsed_query['channelid']) ? $parsed_query['channelid'] : '';
                    }

                    $request_url = "$scheme$user$pass$host$port/archivefragments$query&fromtime=".urlencode("01.01.2022 00:00:00")."&totime=".urlencode("01.01.2222 23:59:59")."&responsetype=json";

                    $fragments = json_decode(file_get_contents($request_url), true)["Fragments"];
                    $ranges = [];

                    foreach ($fragments as $frag) {
                        $from = date_create_from_format("Y-m-d\TH:i:s.u?P", $frag["FromTime"]);
                        if (!$from) {
                            $from = date_create_from_format("Y-m-d\TH:i:s.uP", $frag["FromTime"]);
                        }
                        $to = date_create_from_format("Y-m-d\TH:i:s.u?P", $frag["ToTime"]);
                        if (!$to) {
                            $to = date_create_from_format("Y-m-d\TH:i:s.uP", $frag["ToTime"]);
                        }

                        $from = $from->getTimestamp();
                        $to = $to->getTimestamp();
                        $duration = $to - $from;
                        if ($duration > 0) {
                            $ranges[] = [ "from" => $from, "duration" => $duration ];
                        }
                    }

                    return [ [ "stream" => $channel_id, "ranges" => $ranges] ];
                } elseif ($dvr['type'] == 'trassir') {
                    // Trassir Server
                    // Not implemented yet.
                    // Client uses direct request for ranges
                    return [];
                } elseif ($dvr['type'] == 'forpost') {
                    $cam_params = $this->getForpostCamParams($cam);
                    $camera_id = @$cam_params["CameraID"] ?: false;
                    if (!$camera_id) {
                        return [];
                    }

                    $last_record_response = $this->forpostSystemApi($cam, $dvr, '/system-api/GetCameraLastRecordTime', [
                        "CameraID" => $camera_id,
                    ]);
                    $last_record_time = @$last_record_response["LastRecordTime"] ?: false;
                    if (!$last_record_time) {
                        return [];
                    }

                    $account_id = isset($dvr['accountid']) ? $dvr['accountid'] : 1;

                    $cameras_response = $this->forpostSystemApi($cam, $dvr, '/system-api/GetCameras', [
                        "AccountID" => $account_id,
                        "ID" => $camera_id,
                    ]);
                    $forpost_cam = is_array($cameras_response)
                        ? (isset($cameras_response["Quota"]) ? $cameras_response : ($cameras_response[0] ?? false))
                        : false;
                    $quota = @$forpost_cam["Quota"] ?: false;
                    if (!$quota) {
                        return [];
                    }

                    $from = $last_record_time - $quota;
                    if ($from < 0) {
                        $quota = $last_record_time;
                        $from = 0;
                    }

                    return [[
                        "stream" => strval($camera_id),
                        "ranges" => [[ "from" => $from, "duration" => $quota ]],
                    ]];
                } else {
                    // Flussonic Server by default
                    $flussonic_token = $this->getDVRTokenForCam($cam, $subscriberId);
                    $request_url = $this->getDVRStreamURLForCam($cam)."/recording_status.json?from=1525186456&token=$flussonic_token";
                    $ranges = json_decode(file_get_contents($request_url), true);
                }
                return $ranges;
            }
        }
    }
