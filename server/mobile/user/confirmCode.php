<?php

    /**
     * @api {post} /mobile/user/confirmCode подтвердить телефон
     * @apiVersion 1.0.0
     * @apiDescription **метод готов**
     *
     * @apiGroup User
     *
     * @apiBody {String{11}} userPhone номер телефона
     * @apiBody {String} deviceToken токен устройства
     * @apiBody {Number=0,1,2} platform тип клиента 0 - android, 1 - ios, 2 - web
     * @apiBody {String{4}} smsCode код подтверждения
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

    $user_phone = @$postdata['userPhone'];

    if ($user_phone[0] == '8') {
        $user_phone[0] = '7';
    }

    $headers = apache_request_headers();

    if (@$postdata['deviceToken']) {
        $device_token = "*" . $postdata['deviceToken'];
    } else
    if (@$headers['Accept-Language'] && @$headers['X-System-Info']) {
        $device_token = md5($headers['Accept-Language'] . $headers['X-System-Info']);
    } else {
        $device_token = 'default';
    }

    $platform = @$postdata['platform'];
    $pin = @$postdata['smsCode'];
    $isdn = loadBackend("isdn");
    $inbox = loadBackend("inbox");
    $households = loadBackend("households");
    $confirmMethod = @$config["backends"]["isdn"]["confirm_method"] ?: "outgoingCall";

    if (strlen($pin) == 4) {
        $pinreq = $redis->get("USERPIN:" . $user_phone);

        $redis->setex("USERPIN:ATTEMPTS:" . $user_phone, 3600, (int)$redis->get("USERPIN:ATTEMPTS:" . $user_phone) + 1);

        if (!$pinreq) {
            response(404);
        } else {
            if ($pinreq != $pin) {
                $attempts = $redis->get("USERPIN:ATTEMPTS:" . $user_phone);
                if ($attempts > 5) {
                    $redis->del("USERPIN:" . $user_phone);
                    $redis->del("USERPIN:ATTEMPTS:" . $user_phone);
                    response(403, false, i18n("mobile.maxAttempts"), i18n("mobile.maxAttempts"));
                } else {
                    response(403, false, i18n("mobile.pinError"), i18n("mobile.pinError"));
                }
            } else {
                $redis->del("USERPIN:" . $user_phone);
                $redis->del("USERPIN:ATTEMPTS:" . $user_phone);
                require_once __DIR__ . "/../helpers/finishLogin.php";
                mobile_finish_login($households, $user_phone, $device_token, $platform);
            }
        }
    } else {
        response(422);
    }
