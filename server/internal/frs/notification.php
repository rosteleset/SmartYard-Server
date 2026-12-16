<?php

namespace internal\frs;

use Throwable;

function notifyAfterRecognition(int $entranceId, string $by, int|string $detail, int $cameraId, ?int $eventId): void
{
    // Finish all door commands and release the FALPRS callback before requesting its frame.
    register_shutdown_function(static function () use ($entranceId, $by, $detail, $cameraId, $eventId) {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            loadBackend('households')->paranoidEvent($entranceId, $by, $detail, [
                'cameraId' => $cameraId,
                'eventId' => $eventId,
            ]);
        } catch (Throwable) {
            error_log("Failed to send recognition notification for entrance $entranceId");
        }
    });
}
