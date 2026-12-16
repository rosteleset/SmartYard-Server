<?php

    function mobile_finish_login($households, $phone, $deviceToken, $platform) {
        global $config;

        $subscribers = $households->getSubscribers("mobile", $phone, ["noDetail"]);
        if ($subscribers === false) {
            response(500);
        }
        if ($subscribers) {
            $subscriber = $subscribers[0];
            $subscriberId = $subscriber["subscriberId"];
            $devices = $households->getDevices("subscriber", $subscriberId);
            if ($devices === false) {
                response(500);
            }
            $names = ["name" => $subscriber["subscriberName"], "patronymic" => $subscriber["subscriberPatronymic"], "last" => $subscriber["subscriberLast"]];
        } else {
            if (!($config["backends"]["households"]["self_registering"] ?? true)) {
                response(403, ["error" => i18n("mobile.contactProviderForAdding")]);
            }
            $subscriberId = $households->addSubscriber($phone);
            $devices = [];
            $names = ["name" => "", "patronymic" => "", "last" => ""];
        }

        if ($subscriberId <= 0) {
            response(401);
        }

        $token = GUIDv4();
        $deviceId = null;
        foreach ($devices as $device) {
            if ($device["deviceToken"] === $deviceToken) {
                $deviceId = (int)$device["deviceId"];
                if ($deviceId <= 0 || !$households->modifyDevice($deviceId, ["authToken" => $token])) {
                    response(500);
                }
                break;
            }
        }

        if ($deviceId === null) {
            $deviceId = (int)$households->addDevice($subscriberId, $deviceToken, $platform, $token);
            if ($deviceId <= 0) {
                response(403, ["error" => i18n("mobile.overLimit")]);
            }
        }

        response(200, ["accessToken" => $token, "deviceId" => $deviceId, "names" => $names]);
    }
