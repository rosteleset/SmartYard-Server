# `frs` backend

## Purpose

Face/event recognition service integration; see `M_*` / `P_*` constants in the base class.

## Code

- **Base class**: `server/backends/frs/frs.php`.
- **Variants**: `internal`.

## Configuration

Key in `server/config/config.json`: `backends.frs`.

### Offline door QR

Set `"api": "frs"` in the FALPRS server entry under `backends.frs.servers` for face and QR streams. Omitting `api` selects legacy FRS, which does not support QR recognition. RBT skips registration and synchronization of `callbackBarcodes` for legacy FRS.

For FALPRS, RBT registers `api.internal` + `/frs/callback_qr` as `callbackBarcodes` alongside the face callback. Stream synchronization repairs a missing or outdated URL. FALPRS controls scanning through `flag-process-barcodes`. Camera overrides in `ext` take precedence over group defaults. RBT registers the URL regardless of the flag.

Keep the internal endpoint network-restricted. It trusts the camera ID in the POST body. RBT processes distinct `QR Code` texts in `barcodes` order and checks the current device token and subscriber access. It finishes all permitted outputs for the first successful code, records one app opening and leaves later codes unused. A failed command consumes the code. A camera with no permitted entrance does not.

For QR openings, RBT queues `<phone>|qr|<streamId>|<eventId>`. The log worker selects the FALPRS server for the camera that detected the QR, calls `getBarcodeEvent` with the numeric `eventId`, and downloads `data.screenshot`. The log omits decoded barcode data. The full image may show other QR codes that are still valid.

If the event ID or snapshot is unavailable, RBT falls back to the same camera's DVR. Older `<phone>|qr` entries use the entrance's primary camera for DVR fallback. When both sources fail, the event remains in the log without a preview. QR openings never call `bestQuality`.

For push notifications, RBT uses the callback's `eventId` to request the frame via `getBarcodeEvent` for QR or `bestQuality` for faces. If the frame is unavailable, RBT takes a current snapshot from the camera that detected the QR or face, including a secondary camera. Live view still uses the entrance's primary camera.

Under PHP-FPM, RBT responds to the callback before fetching the snapshot. It fetches one image for all notification recipients and gives each a separate `/mobile/call/camshot/{hash}` link. It skips this fetch when there are no recipients.

**Known intercom driver limitation.** RBT counts a command as successful when `openLock()` returns without throwing an exception. Some drivers return normally even when transmission fails or the intercom rejects the command. RBT may then log an opening and send a notification while the door remains closed. The current QR stays consumed. RBT skips later codes in the frame without consuming them.

Use the same Redis, synchronized clocks and identical settings across instances. `door_qr_ttl` defaults to 600 seconds from issue and `door_qr_clock_skew` allows the phone to be up to 60 seconds ahead. Early loss of a Redis key can allow replay. See the [protocol and operating notes in Russian](README.ru.md#открытие-двери-по-офлайн-qr) and [test vector](../../../../tests/offline-door-qr/vector.json).

## Main API (contract)

Large API surface for streams, faces, callbacks.

## Callers

`plog`, video analytics.

See also the [backends index](../README.md) and [`loader.php`](../../utils/loader.md).

