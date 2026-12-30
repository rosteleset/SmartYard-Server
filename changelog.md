## Legend

```diff
- bugfix
+ new
! important changes
# removed or deprecated
```

## devel

```diff
+ added Belarusian license plate formats with leading letters to the mobile API
- fixed mobile removal of stored license plates with non-Russian formats
+ added synchronization of default FRS and LPRS stream settings with FALPRS
+ added BLE settings for Rubetek RV-3434, subscriber key management, and door opening events
! added BLE parameters to the abstract households intercom methods (DB version 106)
+ added support for custom event service classes
+ added support for offline QR door opening through FALPRS
+ used recognition frames in face and QR door opening notifications
- fixed event journal apartment lookup for Beward calls with prefixed SIP destinations
- returned an empty R1 playback token when no signing secret is available
+ added Rubetek RVX-4114 camera support with ONVIF motion events and Zabbix monitoring
- fixed Zabbix template selection for FAKE cameras
+ added private parking cameras to the mobile overview, subject to camera access permissions
+ added Manul DVR integration with archive ranges and R1 authorization
- fixed mobile event log visibility depending on flat order within the same house
```

## v1.4.0

```diff
- fixed virtual intercom defaulting to the keypad when the apartment list is enabled
- fixed flat owners being unable to group and ungroup other subscribers' faces in the same flat
! extended the abstract FRS and households backend contracts for flat-owner face management
- fixed face clustering for flat owners to include faces of all flat subscribers
+ enabled AAC audio during initial configuration of legacy Sokol intercoms
- fixed cameras disappearing from the mobile camera tree after their groups are deleted
+ added MQTT event processing and Zabbix monitoring for Rubetek RACS-1101
+ added a server configuration option to override door-code behavior for blocked flats
- fixed broadcast modal overflow caused by the hint
+ highlighted active table filters and added matching row counts
- corrected translation typos, misspelled keys, format placeholders and misleading English text
+ added parking support with capacity calculation, free-space detection and mobile API
+ added explicit saving of Beward settings during autoconfiguration
+ added configurable privacy policy text to mobile options
+ added dark theme support to the mobile inbox
- fixed personal door-code notifications being sent to subscribers of unrelated flats
+ added SesamePortal auth backend support for Sesame DVR and Flussonic playback
- prevented flat updates from clearing the flat number
+ added configurable rate limits for mobile verification via SMS and flash calls
- parameterized database queries for event details, ticket journals and intercom lookups
! moved the event details endpoint from /mobile/address/plogInfo to /internal/frs/plogInfo
- fixed mobile GET requests to unknown endpoints returning 500 instead of 404
- fixed mobile confirmation ignoring the self-registration setting when creating subscribers
+ added automatic creation of separate house and flat service fields during billing sync
! custom field names are now unique per entity type (DB version 104)
```

## v1.3.0

```diff
+ added beta support for Rubetek RACS-1101 access controller, without device log processing
- fixed short Akuvox RFID codes by padding them to four bytes before uploading to the intercom
- fixed the permissions page failing to load when a user's rights reference methods hidden from the editor
- fixed autoconfiguration blocking minutely cron
+ added configurable autoconfiguration concurrency and task timeout
+ added availableServices, configurable default services and owner status to the mobile getSettingsList response
! extended the abstract households backend contract for mobile service settings
+ added supportedPlateNumberFormats and enabled the configured lprsVersion in mobile options
- fixed mobile face clustering being advertised when unsupported by the FRS server
- fixed face clustering when the FRS server is not first in a mixed FRS/LPRS server list
! extended the abstract FRS backend contract
+ added independent initial mobile call push delivery with a five-second request timeout
- prevented repeat dialing after a completed mobile call attempt
+ added virtual intercom
- fixed event journal errors and slow house/entrance queries across ClickHouse JSON formats
- fixed ClickHouse SELECT queries using the default database instead of the configured one
! increased the ClickHouse query timeout from 5 to 30 seconds
- fixed duplicated metadata prefixes in MongoDB file index creation
- fixed system statistics device totals excluding devices whose subscribers had no flat link
+ increased scrollbar width in the web UI
+ added configurable SIP over TLS transport and port for mobile call pushes
+ added queued subscriber broadcasts across the full address hierarchy
! extended the abstract households backend contract for address broadcasts
# removed the "Other" devices counter from system statistics
+ added SIP intercom count to flats statistics
- prevented FFmpeg command injection in DVR event snapshot extraction and restricted snapshot URLs to HTTP(S)
- fixed mobile CCTV maps not showing cameras from nested groups
- fixed malformed mobile CCTV tree responses after removing empty groups
+ added license plate validity start dates
! changed the abstract households backend contract for license plate validity periods
- fixed LPRS opening with expired license plates before cleanup
- fixed push requests hanging on APNs, Huawei and RuStore transport errors
+ added the mobile listSupportedPlateNumberFormats API method
+ promoted Rubetek RV-3437 integration from beta to stable for firmware 2026.09.210465341
- standardized license plate validity dates in listNumbersV2 to ISO 8601 UTC
- fixed premature loading indicator dismissal when opening the web event journal
+ color-coded FALPRS and media-server snapshots in the web event journal
+ added beta support for Dahua cameras
+ added Belarusian and Armenian license plate validation to the mobile API
- fixed ClickHouse insert failures being reported as successful
+ added watcherId to the mobile listNumbersV2 response
```

## v1.2.0

```diff
- fixed authenticated snapshot URL generation for Flussonic and Sesame DVR servers when secure_token is configured
+ added a DVR service-token customization hook for requests outside a subscriber context
- fixed SIP event parsing for the updated Ufanet log format
+ added archive range support for Forpost media servers
+ documented bulk installation and activation of event services
+ added Postman API collections
+ increased the maximum height of Select2 dropdowns
- fixed house state corruption after closing the add-camera form without saving
+ added camera and intercom IDs to device dropdowns and search
- fixed DVR video stream URLs in incoming-call push notifications
+ added face grouping and group-based face opening event tracking
+ added support for SMTP encryption modes and connection timeout in email configuration
- fixed license plate association with flats in LPRS opening events
- fixed Zabbix SIP registration status handling for Akuvox-compatible intercoms
# removed the experimental Makefile installer
+ added an experimental justfile-based installer
! changed the abstract FRS backend isLikedFlagFrs() contract to return the matched face ID
+ added watcherId to the mobile listGroups API response
- added ownership checks for face group tracking, deletion and clustering
+ added support for BasIP CR-02BD network reader
! migrated flat license plates from houses_flats.cars to dedicated tables
+ added country codes and expiration dates for flat license plates
+ added Russian license plate format validation in the web UI
+ added the mobile listNumbersV2 API method for license plate country codes and expiration dates
+ added a mobile event information endpoint and passed event UUIDs to FRS snapshot requests
+ added support for instance-specific Nginx location snippets
- fixed camera group visibility filtering for cameras also assigned to entrances
- fixed saving CCTV group display modes when using the cyclic select button
- fixed empty and nested group handling in camera trees
+ added a system statistics page for flats, equipment, RFID keys and mobile devices
+ added administrative event logs for flats, entrances and houses with filtering, previews and CSV export
- restored entrance IDs in the mobile address list response for exact camera mapping
- fixed untranslated CCTV apartment custom-field labels
- fixed apartment custom-field updates for users with house editing permission
+ added support for assigning multiple servicing organizations to a house
+ added synchronization of configured apartment custom fields through the billing subscriptions API
+ added support for Omny VDP-10M and Omny VDP-10S intercoms
```

## v1.1.0

```diff
+ added mobile API customization hooks
- reduced redundant database writes by throttling mobile device metadata updates during authorization
+ expanded Akuvox event service syslog filtering to remove recurring diagnostic noise
+ added support for Omny VDP-10L
+ enhanced bulk RFID imports with DEC/HEX conversion, byte-order controls and preview
# removed obsolete SQLite database support
+ added bulk RFID key assignment by flat from the house view
+ added camera group visibility filtering by flats
! changed the default storage for event snapshots and DVR exports to MongoDB GridFS
+ added explicit storage selection for event snapshots and DVR exports
# removed tmpfs.ttl_max; file expiration is now controlled by metadata.expire
- made stream and temporary file cleanup reliable on failures for DVR exports and DVR-backed event snapshots
- enabled outgoing call cancellation with hardware buttons on Akuvox-compatible intercoms
- limited short apartment number fallback in the Asterisk dialplan to legacy Sokol intercoms
+ added owner selection when adding a subscriber to a flat in the web UI
```

## v1.0.0

```diff
+ 2faName and 2faTitle (in config) renamed to two_fa_name and two_fa_title
+ encrypted password authentications (requires "cli.php --keys" and pubKey in client's config)
+ tt workflow new method api.call("GET|POST|PUT|DELETE", "api", "method", "refresh", "data")
+ expanded RODOS support, the entire line should work, from 1 to 16 outputs
+ markdown in comments and description in TT
+ dial to analog intercom by cms matrix (useAnalogNumber)
+ added support for BasIP AA-07BD
- fixed openCode and floor clearing in modifyFlat() when params missing
! changed SIP transport from TCP to UDP for Rubetek
- fixed user dropdown menu
+ added support for Akuvox S532
- fixed number of outputs for Sokol and Sokol+ intercoms
- fixed RFID normalization for Akuvox E12 and Akuvox R20A when uploading codes starting with zero
! improved UI/UX of recognition options in camera settings
+ added weekly cron support for MongoDB files autocompact
+ added configurable entrances display modes for mobile options
+ added Sesame DVR media server type
+ added faceId to mobile FRS like API response
+ added refresh button to camera motion/recognition zone editors
+ added support for BasIP AA-14FB, AA-12FB
+ added new IS Sokol+ implementations (previous ones renamed to LEGACY in UI)
- fixed Asterisk web call handling
+ added custom submodule i18n loading
+ added camera form extension hooks
+ added inbox API method for sending a message by subscriber mobile number
+ mobile getServices now supports house-specific service lists from custom fields
+ added display modes for CCTV tree groups and manual camera ordering in allTree
- fixed modifyFlat() to accept an empty floor value
+ added bulk RFID key adding through web UI and subscribers API
+ expanded mobile event tracking API and notifications for openings from app, by code and by license plate number
+ added support for Ufanet Secret Mini M2
- fixed autoconfig for Brovotech, iFLOW and Omny cameras
+ updated IS Sokol+ integration for firmware 2.5.0.15.26 with CMS and OSD improvements
+ updated Rubetek RV-3434 integration for firmware 2026.05
- fixed IS Sokol+ rev.5 Zabbix SIP registration monitoring
- fixed Zabbix 6.x template export format
+ faster snapshots and door opening by skipping redundant device checks
- fixed Zabbix SIP registration monitoring for Rubetek intercoms
+ added support for Ufanet Secret Solo
+ updated Ufanet Zabbix monitoring templates and enabled them for Secret Mini and Secret Solo
+ added support for Rubetek RV-3437
+ added support for Ufanet Secret Mole
+ updated Akuvox Zabbix monitoring templates and enabled them for R20A and S532
```

## 2026-01-14 0.0.20 hotfix 8

```diff
+ simple kanban
+ simple system info dashboard
! backend tt type "mongo" renamed to "internal" (need modify server/config/config.json)
+ camTree settings for webUI, camTree = false - off, "houses" - common for all houses, "perHouse" - per house
+ devices (cameras and domophones) tree
+ persistent tables filters in webUI
+ sudo-like administrative mode in webUI
+ fyeo in notes
! addHouseByMagic() now can accept both *_fias_id and *_uuid fields
! massive refactoring in server/utils/*.php
+ @api {get} /api/houses/flat:flatId get flat
- minor fixes in households->modifyFlat
+ bloking webUI interface when in maintenance mode
+ scroll to and hightlight issue when returning from issue to list
+ --force-expire for files backend
- fixed css loader
- fixed sip-ready events
+ added tmpfs, memfs and extfs backends
- fixed issueAdapter backend
+ added webrtc setting (on/off) for cameras
+ autocompact parameter for files backend
+ --mongodb-compact global cli command
```
