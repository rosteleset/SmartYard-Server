# 🚀 SmartYard-Server 1.4.0

[English](README.md) | [Русский](README.ru.md)

SmartYard now detects free parking spaces from camera snapshots and shows them in the mobile app.
RFID access events from Rubetek RACS-1101 controllers appear in the event log, and Zabbix can monitor controller
availability. The release also adds personal tokens for access to live camera streams and recordings, and rate
limits for SMS and Flash Call verification in the mobile app.

## ✨ Features

- Added a parking occupancy service that calculates parking capacity and uses
  [FALPRS](https://github.com/rosteleset/falprs) to find free spaces in camera snapshots. Results are available in
  the web interface and the mobile app.
- Added MQTT event handling, RFID access logging and Zabbix monitoring for the Rubetek RACS-1101 controller.
- Added support for [SesamePortal](https://github.com/rosteleset/SesamePortal) to verify video access in Sesame DVR
  and Flussonic. SmartYard issues each subscriber a token scoped to a specific video stream.
- Added a setting to allow or deny door opening with personal codes for blocked flats.
- Added configurable registration consent text with HTML link support to the mobile API.
- During billing synchronization, SmartYard automatically creates separate `services` fields for houses and flats.
  Active flat services are sent as an array of strings.
  See the [billing synchronization documentation](../../doc/server/api/billing/subscriptions.md).

## 🛠️ Improvements

- Active table filters are easier to spot thanks to highlighting and a count of matching rows.
- The inbox page now follows the mobile app's light or dark theme.
- During initial setup of Sokol intercoms through the legacy driver, SmartYard now uses AAC instead of PCMA for
  audio in the video stream.

## 🐛 Bug Fixes

- If the list of flats and offices is enabled in the virtual intercom settings, it is shown by default instead
  of the keypad.
- Flat owners can now group faces from all subscribers in their flat, manually or automatically. Groups remain
  personal, and other subscribers can still group only the faces they saved themselves.
- Cameras no longer disappear from the app's camera list when their group is deleted. They move to the parent group,
  or appear ungrouped in the main list if there is no parent group.
- Fixed a PHP-FPM hang when a Beward intercom did not respond to a save-settings command at the end of a request.
- Fixed the bulk messaging form layout, which could break because of a long hint.
- Fixed several typos and localization errors in the Russian and English versions.
- Personal door-code notifications are sent only to recipients linked to the flat that has the code.
- The API now rejects flat updates that include an empty flat number.
- GET requests to missing mobile API endpoints now return `404` instead of `500`.
- Users can no longer register themselves in the mobile app when self-registration is disabled.

## 🔒 Security

- Added rate limits for SMS and Flash Call verification, with a cooldown per phone number
  and shared quotas per installation.
- Parameterized database queries for event details, task journals and intercom lookups.

## 🔌 Compatibility

- The event details endpoint for external integrations moved from `GET /mobile/address/plogInfo/{eventUuid}` to
  `GET /internal/frs/plogInfo/{eventUuid}`. The server core and standard mobile apps are unaffected.
- The custom `frs` and `households` backend contracts were extended for flat-owner face group management.
- PostgreSQL migrations `v101–v104` run automatically during an upgrade. They update the trigger that cleans up
  face group links, clear camera assignments to deleted groups, add parking tables, and change the unique index on
  `custom_fields` from `field` to `(apply_to, field)`. Integrations that access the database directly should review
  queries against the affected tables, including those that use `ON CONFLICT (field)`.

## ⚠️ Upgrade Notes

### Phone verification rate limits

The default limits apply after upgrading. Sends to the same number must be at least 60 seconds apart.
Each installation allows 10 sends per rolling minute and 200 per rolling 24 hours. SMS and Flash Call
share the quotas. Calls made by the subscriber to the verification number are excluded.

Configure `phone_cooldown`, `per_minute` and `per_24h` under `backends.isdn.send_code_limits`.
When a limit is reached, `POST /mobile/user/requestCode` returns `429` with a `Retry-After` header.
See the [sample configuration](../../server/config/config.sample.json5).

### Parking

The separate `rbt_parking.service` regularly analyzes camera snapshots to determine how many spaces are free and
where they are. Results are available in the web interface and the mobile app. Snapshot analysis requires FALPRS
1.2.0 or later. See the [installation and configuration guide](../../install/16.parking.md).

### Rubetek RACS-1101

To receive controller events over MQTT:

1. Update the event service dependencies:

   ```bash
   cd /opt/rbt/server/services/event && npm install
   ```

2. Add `hw.racs1101` to `/opt/rbt/server/services/event/config.json` and `syslog_servers.racs1101` to
   `/opt/rbt/server/config/config.json`. Use
   the [event service configuration example](../../server/services/event/config.sample.json)
   and the [SmartYard configuration example](../../server/config/config.sample.json5). Use the same MQTT credentials
   in both files. For the MQTT password, we recommend up to 16 characters using Latin letters, digits, `_` and `-`.
   Replace `127.0.0.1` with a server address reachable by the controllers. Allow connections to TCP port `45462`
   only from the controller network or via VPN.

3. Install and start the service:

   ```bash
   ln -sf /opt/rbt/install/systemd/event/event_racs1101.service /etc/systemd/system/event_racs1101.service
   systemctl daemon-reload
   systemctl enable --now event_racs1101.service
   ```

4. Run autoconfiguration on each RACS-1101 to apply its MQTT connection settings.

To monitor ICMP and API TCP port availability, add `Controller_RUBETEK` to
`backends.monitoring.zbx_data_collection.intercom_template_names` in `/opt/rbt/server/config/config.json` and
import the templates for your version of Zabbix. See the [Zabbix setup guide](../../install/97.zabbix.md).

```bash
php /opt/rbt/server/cli.php --init-monitoring-config
```

### Video access checks through SesamePortal

To enable the new mode for Sesame DVR or Flussonic, configure `authbackend` in the relevant
`backends.dvr.servers[]` entry and set up token validation in Portal and on the media server.
See the [configuration guide in Russian](../../doc/rbt-authbackend.ru.md).

### Custom backends

Backends that directly extend the abstract `frs` backend must implement `faceIdBelongsToFlatIdFrs()`.
Overrides of `clusterFacesBySimilarityFrs()` must accept the new optional `$is_owner` argument.

```php
faceIdBelongsToFlatIdFrs($face_id, $flat_id): bool
clusterFacesBySimilarityFrs(string $prefix_name, int $subscriber_id, int $flat_id, bool $is_owner = false): bool
```

Backends that directly extend the abstract `households` backend must implement the new method.

```php
getFlatIdBySubscriberGroupId($subscriberGroupId): ?int
```

Custom backends based on `frs/internal` and `households/internal` get implementations of the new methods automatically.
