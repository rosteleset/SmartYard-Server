<?php

    /**
     * @api {post} /mobile/ext/options получение конфига поставщика услуг для приложения
     * @apiVersion 1.0.0
     * @apiDescription **метод в разработке**
     *
     * @apiGroup Ext
     *
     * @apiHeader {String} authorization токен авторизации
     *
     * @apiSuccess {String="t","f"} [cityCams="f"] городские камеры
     * @apiSuccess {String="t","f"} [issues="f"] заявки
     * @apiSuccess {String="t","f"} [payments="f"] вкладка оплата
     * @apiSuccess {String} [paymentsUrl] URL платёжной системы (версия web-расширений 2). Если отсутствует, то будет нативная поддержка платежей через /user/getPaymentsList
     * @apiSuccess {String="t","f"} [chat="f"] вкладка чат
     * @apiSuccess {String} [chatUrl] URL страницы чата (версия web-расширений 2). Если отсутствует, то будет нативная поддержка meTalk с chatOptions
     * @apiSuccess {Object} [chatOptions] Опции для meTalk
     * @apiSuccess {String} chatOptions.id id чата meTalk
     * @apiSuccess {String} chatOptions.domain domain чата meTalk
     * @apiSuccess {String} chatOptions.token token чата meTalk
     * @apiSuccess {String} [supportPhone] номер телефона техподдержки
     * @apiSuccess {String} [privacyPolicy] Registration consent text with HTML link support. Omitted when empty.
     * @apiSuccess {String} [timeZone = "Europe/Moscow"] Time Zone identifier
     * @apiSuccess {String="turnOnOnly","turnOnAndOff"} [guestAccess = "turnOnOnly"] Тип гостевого доступа.
     * @apiSuccess {Number} [version] Версия API
     * @apiSuccess {String="list","tree","userDefined"} [cctvView="list"] How to show cameras in the mobile app. list(default) - cameras are shown on the map; tree - cameras are shown as a tree structure; userDefined - user has a switch in the common settings
     * @apiSuccess {String="list","preview"} [entrancesView="list"] How to show entrances on the main screen. list(default) - entrances are shown as a list; preview - entrances are shown with previews
     * @apiSuccess {String="addresses", "notifications", "chat", "pay", "menu"} [activeTab="addresses"] Active app's tab at start.
     * @apiSuccess {String} [validationNamePattern=""] Regex validation pattern for a name
     * @apiSuccess {String} [validationPatronymicPattern=""] Regex validation pattern for a patronymic
     * @apiSuccess {String} [validationLastPattern=""] Regex validation pattern for a surname
     * @apiSuccess {String="t","f"} [addressVerificationTabLayoutVisible="t"] Address Verification UI: visibility of the tab layout
     * @apiSuccess {String="t","f"} [addressVerificationTab1Visible="t"] Address Verification UI: visibility of the tab 1
     * @apiSuccess {String="t","f"} [addressVerificationTab2Visible="t"] Address Verification UI: visibility of the tab 2
     * @apiSuccess {String="t","f"} [eventsTracking="f"] Events Tracking flag
     * @apiSuccess {String="t","f"} [stories="f"] Stories flag
     * @apiSuccess {String="t","f"} [faceGroups="f"] Face groups flag
     * @apiSuccess {String="t","f"} [faceClustering="f"] Face clustering flag
     * @apiSuccess {String="t","f"} [ble="f"] Mobile BLE access is available on at least one of the subscriber's intercoms
     * @apiSuccess {String="1","2","none"} [issuesVersion=1] Version of the built-in task tracker system
     * @apiSuccess {String="1","2"} [lprsVersion=1] LPRS mobile API version
     * @apiSuccess {Object[]} [supportedPlateNumberFormats] Array of LPRS-supported plate number formats
     * @apiSuccess {String} [supportedPlateNumberFormats[].countryCode] Two-letter country code in lowercase
     * @apiSuccess {String} [supportedPlateNumberFormats[].format] Regular expression describing the supported plate number format
     *
     * @apiErrorExample Ошибки
     * 403 требуется авторизация
     * 422 неверный формат данных
     * 404 пользователь не найден
     * 410 авторизация отозвана
     * 424 неверный токен
     */

    use backends\frs\frs;

    auth();

    // отвечает за отображение раздела оплаты и городских камер

    $response = [
        "cityCams" => @$config["mobile"]["city_cams"] ? "t" : "f",
        "payments" => @$config["mobile"]["payments"] ? "t" : "f",
        "chat" => @$config["mobile"]["chat"] ? "t" : "f"
    ];

    if (@$config["mobile"]["support_phone"]) {
        $response["supportPhone"] = $config["mobile"]["support_phone"];
    }

    $privacyPolicy = $config["mobile"]["privacy_policy"] ?? "";
    if (is_string($privacyPolicy) && trim($privacyPolicy) !== "") {
        $response["privacyPolicy"] = $privacyPolicy;
    }

    if (@$config["mobile"]["payments_url"]) {
        $response["paymentsUrl"] = $config["mobile"]["payments_url"];
    }

    if (@$config["mobile"]["chat_url"]) {
        $response["chatUrl"] = $config["mobile"]["chat_url"];
    } else {
        if (@$config["mobile"]["talk_me_id"] && @$config["mobile"]["talk_me_domain"] && @$config["mobile"]["talk_me_token"]) {
            $response["chat"] = "t";
            $response["chatOptions"] = [
                "id" => $config["mobile"]["talk_me_id"],
                "domain" => $config["mobile"]["talk_me_domain"],
                "token" => $config["mobile"]["talk_me_token"]
            ];
        } else {
            $response["chat"] = "f";
        }
    }

    if (@$config["mobile"]["time_zone"]) {
        $response["timeZone"] = $config["mobile"]["time_zone"];
    }

    if (@$config["mobile"]["guest_access"]) {
        $response["guestAccess"] = $config["mobile"]["guest_access"];
    }

    $response["version"] = @$config["mobile"]["version"] ?: 0;

    if (@$config["mobile"]["cctv_view"]) {
        $response["cctvView"] = $config["mobile"]["cctv_view"];
    }

    $entrancesView = @$config["mobile"]["entrances_view"] ?: "list";
    $response["entrancesView"] = in_array($entrancesView, [ "list", "preview" ]) ? $entrancesView : "list";

    if (@$config["mobile"]["active_tab"]) {
        $response["activeTab"] = $config["mobile"]["active_tab"];
    }

    if (@$config["mobile"]["issues_version"]) {
        $response["issuesVersion"] = $config["mobile"]["issues_version"];
    }

    // Regex validation patterns
    if (@$config["mobile"]["validation_name_pattern"]) {
        $response["validationNamePattern"] = $config["mobile"]["validation_name_pattern"];
    }

    if (@$config["mobile"]["validation_patronymic_pattern"]) {
        $response["validationPatronymicPattern"] = $config["mobile"]["validation_patronymic_pattern"];
    }

    if (@$config["mobile"]["validation_last_pattern"]) {
        $response["validationLastPattern"] = $config["mobile"]["validation_last_pattern"];
    }

    // Address Verification UI
    $response["addressVerificationTabLayoutVisible"] = ($config["mobile"]["address_verification_tab_layout_visible"] ?? true) ? "t" : "f";
    $response["addressVerificationTab1Visible"] = ($config["mobile"]["address_verification_tab_1_visible"] ?? true) ? "t" : "f";
    $response["addressVerificationTab2Visible"] = ($config["mobile"]["address_verification_tab_2_visible"] ?? true) ? "t" : "f";

    // Events Tracking
    $response["eventsTracking"] = ($config["mobile"]["events_tracking"] ?? false) ? "t" : "f";

    // Stories
    $response["stories"] = ($config["mobile"]["stories"] ?? false) ? "t" : "f";

    // Face Groups
    $response["faceGroups"] = ($config["mobile"]["face_groups"] ?? false) ? "t" : "f";

    // Face Clustering
    $frs = loadBackend("frs");
    if ($frs) {
        $response["faceClustering"] = ($config["mobile"]["face_clustering"] ?? false) && in_array(frs::FEAT_FACE_CLUSTERING, $frs->getAdditionalFeaturesFrs()) ? "t" : "f";
        $response["supportedPlateNumberFormats"] = $frs->getSupportedPlateNumberFormats();
    }

    // LPRS mobile API Version
    $response["lprsVersion"] = $config["mobile"]["lprs_api_version"] ?? "1";

    // BLE
    $response["ble"] = "f";
    $ble = loadBackend("ble");
    if ($ble) {
        $households = loadBackend("households");
        foreach ($households->getDomophones("subscriber", $subscriber["subscriberId"]) as $intercom) {
            if ($ble->allowsMobileAccess($intercom)) {
                $response["ble"] = "t";
                break;
            }
        }
    }

    mobileCustomize('ext.options.response', $response, [
        'subscriber' => $subscriber,
        'config' => $config,
    ]);

    response(200, $response);
