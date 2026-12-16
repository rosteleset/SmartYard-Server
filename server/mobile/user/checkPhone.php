<?php

    /**
     * @api {post} /mobile/user/checkPhone подтвердить телефон по исходящему звонку из приложения
     * @apiVersion 1.0.0
     * @apiDescription **метод готов**
     *
     * @apiGroup User
     *
     * @apiBody {String{11}} userPhone номер телефона с кодом страны без "+"
     * @apiBody {String} deviceToken токен устройства
     * @apiBody {Number=0,1,2} platform тип клиента 0 - android, 1 - ios, 2 - web
     *
     * @apiErrorExample Ошибки
     * 401 неверный код подтверждения
     * 404 запрос не найден
     * 422 неверный формат данных
     * 500 не удалось обновить токен устройства
     *
     * @apiSuccess {String} accessToken токен авторизации
     * @apiSuccess {Number} deviceId положительный идентификатор устройства (data.deviceId)
     * @apiSuccess {Object[]} names фамилия, имя, отчество
     * @apiSuccess {String} names.last фамилия
     * @apiSuccess {String} names.name имя
     * @apiSuccess {String} names.patronymic отчество
     */

    $headers = apache_request_headers();

    if (@$postdata['deviceToken']) {
        $device_token = "*" . $postdata['deviceToken'];
    } else
    if (@$headers['Accept-Language'] && @$headers['X-System-Info']) {
        $device_token = md5($headers['Accept-Language'] . $headers['X-System-Info']);
    } else {
        $device_token = 'default';
    }

    $user_phone = @$postdata['userPhone'];
    $platform = @$postdata['platform'] ?: '0';

    $households = loadBackend("households");
    $isdn = loadBackend("isdn");
    $inbox = loadBackend("inbox");

    $result = $isdn->checkIncoming('+' . $user_phone);

    if (strlen($user_phone) == 11 && $user_phone[0] == '7') {
        $result = $result || $isdn->checkIncoming($user_phone);
        $result = $result || $isdn->checkIncoming('8' . substr($user_phone, 1));
    }

    if ($result || in_array($user_phone, @$config["backends"]["households"]["test_numbers"] ?: [])) {
        require_once __DIR__ . "/../helpers/finishLogin.php";
        mobile_finish_login($households, $user_phone, $device_token, $platform);
    } else {
        response(401);
    }
