# devel

## 2026-12-14

### Intercom backend contract

The `households::addDomophone()` and `households::modifyDomophone()` signatures have changed:

```php
addDomophone($enabled, $model, $server, $url, $credentials, $dtmf, $nat, $comments,
    $name, $display, $video, $monitoring, $bleEnabled, $ext, $concierge, $sos,
    $tree = '', $bleConfig = null)
```

```php
modifyDomophone($domophoneId, $enabled, $model, $server, $url, $credentials, $dtmf,
    $firstTime, $nat, $locksAreOpen, $comments, $name, $display, $video, $monitoring,
    $bleEnabled, $ext, $concierge, $sos, $tree = '', $bleConfig = null)
```

Custom backends that override these methods must update their signatures. Existing positional PHP calls
must use the new argument order: `$bleEnabled` now precedes `$ext`.

Backends that inherit the implementations from `households/internal` require no signature changes.

# v1.4.0

## 2026-11-24

### SesamePortal playback authorization

Optional for Sesame DVR and Flussonic. See the [setup guide](doc/rbt-authbackend.ru.md).

## 2026-11-13

### Parking occupancy service

A new feature lets users check parking space availability. See the [setup guide](install/16.parking.md) to enable it.

## 2026-11-02

### Rubetek RACS-1101 events

To enable MQTT event processing for RACS-1101 on an existing installation:

1. Install the updated event service dependencies:

   ```bash
   cd /opt/rbt/server/services/event && npm install
   ```

2. Add `hw.racs1101` to `/opt/rbt/server/services/event/config.json` and `syslog_servers.racs1101`
   to `/opt/rbt/server/config/config.json`, using the examples in
   [event/config.sample.json](server/services/event/config.sample.json) and
   [config.sample.json5](server/config/config.sample.json5).
   Use matching MQTT credentials in both files. Use a password of at most 16 characters containing
   only Latin letters, digits, `_` and `-`. Replace `127.0.0.1` with the server address reachable from
   controllers. Allow TCP port `45462` only from the device network or VPN.

3. Install and start the service:

   ```bash
   ln -sf /opt/rbt/install/systemd/event/event_racs1101.service /etc/systemd/system/event_racs1101.service
   systemctl daemon-reload
   systemctl enable --now event_racs1101.service
   ```

4. Run device autoconfiguration for each RACS-1101 to apply the MQTT connection settings.

### Rubetek RACS-1101 monitoring

To enable ICMP and API TCP port monitoring, add `Controller_RUBETEK` to
`backends.monitoring.zbx_data_collection.intercom_template_names` in `/opt/rbt/server/config/config.json`,
then import the templates for your Zabbix version:

```bash
php /opt/rbt/server/cli.php --init-monitoring-config
```

## 2026-10-28

### Face clustering backend contract

The `frs::clusterFacesBySimilarityFrs()` method now accepts an optional fourth `$is_owner` argument.
Custom backends that override this method must update their signature:

```php
clusterFacesBySimilarityFrs(string $prefix_name, int $subscriber_id, int $flat_id, bool $is_owner = false): bool
```

Backends that inherit the implementation from `frs/internal` require no changes.

## 2026-10-27

### Face management backend contracts

Custom backends that directly extend the abstract `frs` backend must implement:

```php
faceIdBelongsToFlatIdFrs($face_id, $flat_id): bool
```

Custom backends that directly extend the abstract `households` backend must implement:

```php
getFlatIdBySubscriberGroupId($subscriberGroupId): ?int
```

Backends that inherit the implementations from `frs/internal` and `households/internal` require no changes.

# v1.3.0

## 2026-10-13

### License plate backend contract

The `households::addFlatPlateNumber()` signature has changed:

```php
addFlatPlateNumber($flatId, $number, $validFrom = null, $validTo = null, $countryCode = 'ru')
```

Custom backends that override this method must update their signature. Existing positional PHP calls that supply
the expiration date or country code must use the new argument order: `validFrom` now precedes `validTo`.

Backend implementations that directly extend the abstract `households` backend must also implement these methods,
or they will fail to load:

```php
updatePlateValidFrom($number, $validFrom = null, $countryCode = 'ru')
updateFlatPlateValidFrom($flatId, $number, $validFrom = null, $countryCode = 'ru')
```

Backends that inherit these methods from `households/internal` require no changes.

### Push service

To apply the APNs, Huawei and RuStore transport-error fixes, restart all active push service instances after updating:

```bash
systemctl try-restart 'push@*.service'
```

If your installation uses `rbt-push.service` instead, use:

```bash
systemctl try-restart rbt-push.service
```

The SmartYard `--update` command does not restart the push service.

## 2026-10-07

The abstract `households` backend contract has changed to support address broadcasts. Backend
implementations that directly extend the abstract `households` backend must implement the following methods, or they
will fail to load:

```php
getAddressBroadcastRecipientCount($by, $query)
queueAddressBroadcast($by, $query, $title, $msg, $action = "inbox")
```

Backends that extend `households/internal` inherit these methods and require no changes.

## 2026-10-02

For `files/mongo`, `files --create-indexes` previously created indexes on `metadata.metadata.*` instead of
`metadata.*`, slowing down metadata searches and expired-file cleanup. After updating, repair existing indexes:

```bash
php /opt/rbt/server/scripts/fixes/repairMongoFileIndexes.php
```

The script uses the server configuration, creates and verifies correct indexes, then removes the incorrect ones.
Files and other indexes are untouched; repeated runs are safe. Index creation may increase database load.

## 2026-09-30

The optional `mobile.default_services` setting controls the default service catalog exposed to the mobile app.
Without it, houses without an explicit `services` custom-field value expose the entire built-in catalog.
To limit the catalog to services you provide, configure this setting using the example and descriptions in
[config.sample.json5](server/config/config.sample.json5).

## 2026-09-29

### Virtual intercom

To enable virtual intercoms, link the nginx snippet:

```bash
mkdir -p /etc/nginx/rbt.d
ln -s /opt/rbt/install/nginx/virtual-intercom.conf /etc/nginx/rbt.d/virtual-intercom.conf
nginx -t && systemctl reload nginx
```

Reload the virtual-call door-opening handler:

```bash
asterisk -rx "module reload features"
```

### Asterisk dialplan

After updating, reload the Lua dialplan to apply independent initial push delivery and prevent repeat dialing:

```bash
asterisk -rx "module reload pbx_lua"
```

### FRS backend contract

The abstract `frs` backend contract has changed. Custom backends that directly extend the abstract `frs` backend
must implement the following methods, or they will fail to load:

```php
getAdditionalFeaturesFrs(): array
getSupportedPlateNumberFormats(): array
```

Backends that inherit these implementations from `frs/internal` require no changes.

## 2026-09-28

The abstract `households` backend contract has changed to support mobile service settings. Backend implementations
that directly extend the abstract `households` backend must implement the following methods, or they will fail to load:

```php
getHouseServices($houseId): ?array
getFlatServices($flatId): ?array
```

Backends that extend `households/internal` inherit these methods and require no changes.

## 2026-09-24

The `backends.queue` section now supports two optional settings. Add them to `/opt/rbt/server/config/config.json`
to override the defaults:

```json
{
    "backends": {
        "queue": {
            "backend": "internal",
            "max_concurrent_tasks": 25,
            "task_timeout": 3600
        }
    }
}
```

`max_concurrent_tasks` limits the number of simultaneous device autoconfiguration jobs.
`task_timeout` is the maximum duration of each such job in seconds, after which the job is terminated.

Existing configurations without these settings continue to use the defaults shown above.

## 2026-09-23

Short RFID codes uploaded to Akuvox-compatible intercoms are now padded to at least four bytes. Previously uploaded
short codes may not be rewritten by regular autoconfiguration because their normalized values already match the
SmartYard database. For affected keys, remove the old entries through the intercom's web interface, then run SmartYard
autoconfiguration to upload them in the corrected format. Do not delete these keys from the SmartYard database.

# v1.2.0

## 2026-09-14

A new system statistics page is available in the web interface. It displays summary information about flats,
equipment, RFID keys and mobile devices. On existing installations, the page is not enabled automatically. To enable
it, add the following backend configuration to `/opt/rbt/server/config/config.json`:

```json
{
    "backends": {
        "statistics": {
            "backend": "internal",
            "inactiveDeviceDays": 30,
            "cacheTtl": 300
        }
    }
}
```

Then reindex API permissions:

```bash
php /opt/rbt/server/cli.php --reindex
```

## 2026-09-09

The abstract `households` backend contract has changed to support structured license plate records. Backend
implementations that directly extend the abstract `households` backend must implement the following methods, or they
will fail to load:

```php
getFlatPlateNumbers($flatId)
getFlatPlateNumbersV2($flatId)
getFlatLicensePlates($flatId)
addFlatPlateNumber($flatId, $number, $validTo = null, $countryCode = 'ru')
removeFlatPlateNumber($flatId, $number, $countryCode = 'ru')
modifyFlatPlateNumbers($flatId, $cars)
updatePlateValidTo($number, $validTo = null, $countryCode = 'ru')
updateFlatPlateValidTo($flatId, $number, $validTo = null, $countryCode = 'ru')
```

Backends that extend `households/internal` inherit these methods and require no changes. Existing license plate numbers
from `houses_flats.cars` are migrated automatically by database migration v97.

## 2026-09-08

The return type and result format of `isLikedFlagFrs()` have changed. Custom `frs` backends must update the method
signature:

```php
isLikedFlagFrs($flat_id, $subscriber_id, $face_id, $event_uuid, $is_owner): array
```

The result must contain the liked state and the matched face ID:

```php
[$is_liked, $registered_face_id]
```

## 2026-09-07

Akuvox-compatible Zabbix monitoring templates have been updated to align SIP registration statuses with API values.
After updating SmartYard, re-import monitoring templates:

```bash
php /opt/rbt/server/cli.php --init-monitoring-config
```

## 2026-09-02

Face grouping and group-based face opening event tracking have changed the custom backend contracts.
Custom `frs` backends must implement `getFaceGroupIdFrs()` and `getFacesFromGroupIdFrs()`,
and update the `clusterFacesBySimilarityFrs()` signature:

```php
getFaceGroupIdFrs(int $flat_id, int $subscriber_id, int $face_id): ?int
getFacesFromGroupIdFrs(int $group_id): array
clusterFacesBySimilarityFrs(string $prefix_name, int $subscriber_id, int $flat_id): bool
```

Custom `households` backends must implement:

```php
getSubscriberGroupById($subscriberGroupId): ?string
```

Backends that inherit the implementations from `frs/internal` and `households/internal` require no changes.

# v1.1.0

## 2026-08-13

The `households::addSubscriber()` method now accepts an optional seventh `$owner` argument:

```php
addSubscriber($mobile, $name, $patronymic, $last, $flatId, $message, $owner = false)
```

Custom `households` backends that override this method must update their method signature.
Backends that inherit the implementation from `households/internal` require no changes.

## 2026-08-10

### Households path tree contract

The `households` path tree contract has changed to support camera visibility by flat:

```php
addRootPathNode($tree, $text, $icon, $type = "list", $visibleForFlats = null)
addPathNode($parentId, $text, $icon, $type = "list", $visibleForFlats = null)
modifyPathNode($nodeId, $text, $icon, $type = null, $visibleForFlats = false)
getPathVisibleForFlats($nodeId)
```

Custom backends that directly extend the abstract `households` backend must update the three method signatures
and implement `getPathVisibleForFlats()` or they will fail to load.
Backends that extend `households/internal` inherit these changes and require no updates.

### File storage

MongoDB GridFS is now the default content storage for event snapshots and DVR exports.
The presence of the `tmpfs` backend no longer redirects expiring files to the filesystem automatically.

To store new files in `tmpfs`, configure it explicitly:

```json
{
    "backends": {
        "plog": {
            "camshot_storage": "tmpfs"
        },
        "dvrExports": {
            "storage": "tmpfs"
        }
    }
}
```

Existing files are not migrated. Legacy files already stored in `tmpfs` remain readable through their MongoDB metadata.
Keep the `backends.tmpfs` section configured until those files have expired;
removing it earlier makes their content unavailable. The `tmpfs.ttl_max` option is no longer used.
File expiration is controlled by each file's `metadata.expire` value.

# v1.0.0

## 2026-07-02

Ufanet Zabbix monitoring templates have been updated and are now used by Ufanet Secret Mini and Secret Solo.
After updating SmartYard, re-import monitoring templates:

```bash
php /opt/rbt/server/cli.php --init-monitoring-config
```

## 2026-06-23

IS Sokol Plus (rev.5) Zabbix monitoring template has been updated to correctly detect SIP registration failures.
After updating SmartYard, re-import monitoring templates:

```bash
php /opt/rbt/server/cli.php --init-monitoring-config
```

## 2026-06-16

Rubetek RV-3434 integration is now targeted at firmware
[2026.05](https://support.rubetek.com/ru/access-control-system/firmwares/).
We recommend updating your devices to the latest firmware version, as it includes many improvements.
See the changelog in the firmware description for details.

Devices running firmware between the previous recommended version 2025.04 and the current version 2026.05
are treated as legacy, **with backward compatibility preserved**.

⚠️ Firmware versions earlier than 2025.04 are no longer supported.
For the safest upgrade path, update those devices to firmware 2025.04 before upgrading the SmartYard server.
After the SmartYard server has been upgraded, update the devices to the current firmware version.

## 2026-06-09

IS Sokol Plus (rev.5) integration is now targeted at firmware
[2.5.0.15.26](https://doc.is74.ru/books/umnyi-domofon-sokol-plius/page/cto-novogo-firmware).
Devices running firmware 2.5.0.14.13 are not expected to be critically affected, but updating is strongly recommended.

## 2026-05-15

The integration for IS Sokol Plus (rev.5) has been updated. Existing intercom and camera models are now marked
as legacy and renamed to `IS SOKOL PLUS LEGACY (rev.5)` and `IS SOKOL LEGACY` respectively.

Please update your devices to firmware version
[2.5.0.14.13](https://doc.is74.ru/books/umnyi-domofon-sokol-plius/page/cto-novogo-firmware)
and switch the intercom to `IS SOKOL PLUS (rev.5)` and the camera to `IS SOKOL`.

> [!WARNING]
> Matrix and coordinate-matrix switch (CMS) configuration has been significantly changed in the new integration version.
> To avoid issues, it is recommended to check that the existing matrix and CMS settings were migrated correctly
> after changing the intercom model and running autoconfiguration.

⚠️ The old integration version is no longer maintained and will be removed in future releases.

## 2026-04-21

Update crontab entries to add the weekly schedule:

```bash
php /opt/rbt/server/cli.php --update-crontabs
```

You should see a message like:

```text
7 crontabs lines removed and 8 crontabs lines added
```

Then add the recommended `autocompact` value for the `files` backend in `/opt/rbt/server/config/config.json`:

```json
{
    "backends": {
        "files": {
            "backend": "mongo",
            "autocompact": "weekly"
        }
    }
}
```

This enables automatic weekly disk space reclamation in MongoDB after file deletions and helps reduce long-term GridFS
fragmentation.

# Before v1.0.0

## 2026-01-05

Since version 0.0.19e, backend tt type "mongo" renamed to "internal" (need modify server/config/config.json)

## 2025-11-08

Since version 0.0.18c, rbt/install/systemd/mongodb.service renamed to mongod.service (check your /etc/systemd/system
folder)

## 2025-10-31

Since version 0.0.17, backend dvr_export renamed to dvrExports (need modify server/config/config.json)

Since version 0.0.17, backend issue_adapter renamed to issueAdapter (need modify server/config/config.json)

## 2025-09-03

Since version 0.0.15, server configs "max_allowed_tokens" and "token_idle_ttl" moved from "redis" section to
"backends->authentication" section

## 2025-08-14

Do

```bash
rm /opt/rbt/version
rm /opt/rbt/client/version.app
```

ONCE **before** updating to versions 0.0.11+ (to avoid git conflicts),
and

```
php /opt/rbt/server/cli.php --init-db
ln -sf /opt/rbt/version /opt/rbt/client/version.app
```

ONCE **after** updating

## 2025-04-11

You will need to update mongodb php library and driver

```bash
find /usr/lib/php/ | grep mongodb.so | xargs rm
pecl install -f mongodb
cd /opt/rbt/server
composer update
```

## 2025-03-20

The deprecated syslog service has been removed from the project. You should now use
the [event service](install/11.event.md).

## 2025-02-07

Use global composer as dependency manager

Please install dependencies:

```bash
cd /opt/rbt/server
composer install
```

Sometimes updating php mongodb required:

```bash
find /usr/lib/php/ | grep mongodb.so | xargs rm
pecl install -f mongodb
```

Restart php-fpm:

```bash
systemctl restart php<PHP_VERSION>-fpm
```

## 2024-12-26

New mechanism for setting up motion detection zones. **New detection zones need to be configured on all cameras after
updating!**

## 2024-10-12

YAML configs support for both (client and server) is now deprecated and will be removed soon

## 2024-08-30

asterisk config's tree moved from /opt/rbt/install/asterisk to /opt/rbt/asterisk
