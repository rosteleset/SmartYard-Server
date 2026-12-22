<?php

namespace hw\ip\camera\rubetek;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use hw\ip\camera\camera;
use hw\ip\camera\entities\DetectionZone;
use hw\ip\common\rubetek\Clients\{
    JsonRpc\HttpJsonRpcClient,
    Transport\Http,
};
use RuntimeException;

/**
 * Rubetek RVX-4114 IP camera.
 */
class rvx4114 extends camera
{
    // Match the grid used by the RVX web interface
    private const MOTION_WIDTH = 22;
    private const MOTION_HEIGHT = 18;

    private ?Http $http = null;
    private ?HttpJsonRpcClient $jsonRpcClient = null;

    public function configureEventServer(string $url): void
    {
        // Empty implementation
    }

    public function configureMotionDetection(array $detectionZones): void
    {
        $settings = $this->getMotionSettings($detectionZones);
        if ($settings['enabled'] && !$this->apiCall('get_common_settings')['onvifEnabled']) {
            $this->apiCall('set_common_settings', ['onvifEnabled' => true]);
        }

        $this->apiCall('set_motion_detection_settings', $settings);
    }

    public function configureNtp(string $server, int $port = 123, string $timezone = 'Europe/Moscow'): void
    {
        $this->apiCall('set_time_settings', [
            'ntpPool' => $port === 123 ? $server : "$server:$port",
            'timezone' => $this->getOffsetByTimezone($timezone),
            'customDateTimeEnabled' => false,
            'iotTimeSyncEnabled' => false,
        ]);
    }

    public function getCamshot(): string
    {
        $snapshot = $this->getHttp()->get('/snap.jpg', timeout: 3);
        if (!str_starts_with($snapshot, "\xFF\xD8\xFF")) {
            throw new RuntimeException('RVX-4114 did not return a JPEG snapshot');
        }

        return $snapshot;
    }

    public function getSysinfo(): array
    {
        $info = $this->apiCall('get_device_info');

        return [
            'DeviceID' => $info['serial_number'] ?? null,
            'DeviceModel' => $info['product'] ?? null,
            'HardwareVersion' => $info['camera_hw'] ?? null,
            'SoftwareVersion' => $info['camera_sw'] ?? null,
        ];
    }

    public function reboot(): void
    {
        // Empty implementation
    }

    public function reset(): void
    {
        // Empty implementation
    }

    public function setAdminPassword(string $password): void
    {
        // Empty implementation
    }

    public function setOsdText(string $text = ''): void
    {
        $text = $this->normalizeOsdText($text);
        $this->apiCall('set_osd_settings', [
            'showName' => $text !== '',
            'name' => $text,
            'showDateTime' => true,
            'dateFormat' => 'DD.MM.YYYY',
            'use24hClock' => true,
            'weekdays' => false,
        ]);
    }

    public function syncData(): void
    {
        // Empty implementation
    }

    public function transformDbConfig(array $dbConfig): array
    {
        $dbConfig['eventServer'] = '';
        $dbConfig['motionDetection'] = $this->getMotionSettings($dbConfig['motionDetection']);
        if ($dbConfig['motionDetection']['enabled']) {
            $dbConfig['motionDetection']['onvifEnabled'] = true;
        }
        $dbConfig['ntp']['timezone'] = (string)$this->getOffsetByTimezone($dbConfig['ntp']['timezone']);
        $dbConfig['osdText'] = $this->normalizeOsdText($dbConfig['osdText']);
        return $dbConfig;
    }

    protected function getEventServer(): string
    {
        // Empty implementation
        return '';
    }

    protected function getMotionDetectionConfig(): array
    {
        $settings = $this->apiCall('get_motion_detection_settings');
        if (!$settings['enabled']) {
            return ['enabled' => false];
        }

        $width = $settings['areaWidth'];
        $height = $settings['areaHeight'];
        $mask = $settings['areaBitmask'];

        // The web interface can leave unused bits set in the last byte
        $bits = ($width * $height) % 8;
        if ($bits !== 0) {
            $mask[array_key_last($mask)] &= (1 << $bits) - 1;
        }

        return [
            'enabled' => true,
            'onvifEnabled' => $this->apiCall('get_common_settings')['onvifEnabled'],
            'areaWidth' => $width,
            'areaHeight' => $height,
            'areaBitmask' => $mask,
        ];
    }

    protected function getNtpConfig(): array
    {
        $settings = $this->apiCall('get_time_settings');
        $pool = parse_url('//' . $settings['ntpPool']);

        // The camera retains ntpPool even when manual time or IoT sync disables NTP
        $ntpEnabled = !$settings['customDateTimeEnabled'] && !$settings['iotTimeSyncEnabled'];

        return [
            'server' => $ntpEnabled ? ($pool['host'] ?? '') : '',
            'port' => $pool['port'] ?? 123,
            'timezone' => (string)$settings['timezone'],
        ];
    }

    protected function getOsdText(): string
    {
        $osd = $this->apiCall('get_osd_settings');
        return $osd['showName'] ? $osd['name'] : '';
    }

    protected function initializeProperties(): void
    {
        $this->login = 'admin';
        $this->defaultPassword = 'admin';
        $this->apiPrefix = '/api';
    }

    private function apiCall(string $method, array|object|null $params = null): array
    {
        return $this->validateResult(
            $method,
            $this->getJsonRpcClient()->call($method, $params),
        );
    }

    private function getHttp(): Http
    {
        return $this->http ??= new Http($this->url, $this->login, $this->password);
    }

    private function getJsonRpcClient(): HttpJsonRpcClient
    {
        return $this->jsonRpcClient ??= new HttpJsonRpcClient($this->getHttp(), $this->apiPrefix);
    }

    private function getMotionBounds(float $start, float $size, int $cells): array
    {
        // Remove floating-point noise at exact cell boundaries before rounding outwards
        $from = round($start * $cells / 100, 12);
        $to = round(($start + $size) * $cells / 100, 12);

        return [max(0, (int)floor($from)), min($cells, (int)ceil($to))];
    }

    /**
     * @param DetectionZone[] $zones
     */
    private function getMotionSettings(array $zones): array
    {
        $mask = array_fill(0, (int)ceil(self::MOTION_WIDTH * self::MOTION_HEIGHT / 8), 0);

        foreach ($zones as $zone) {
            if ($zone->width <= 0 || $zone->height <= 0) {
                continue;
            }

            [$left, $right] = $this->getMotionBounds($zone->x, $zone->width, self::MOTION_WIDTH);
            [$top, $bottom] = $this->getMotionBounds($zone->y, $zone->height, self::MOTION_HEIGHT);

            for ($y = $top; $y < $bottom; $y++) {
                for ($x = $left; $x < $right; $x++) {
                    // Rows are packed continuously, the least significant bit first
                    $bit = $y * self::MOTION_WIDTH + $x;
                    $mask[intdiv($bit, 8)] |= 1 << ($bit % 8);
                }
            }
        }

        if (!array_filter($mask)) {
            return ['enabled' => false];
        }

        return [
            'enabled' => true,
            'areaWidth' => self::MOTION_WIDTH,
            'areaHeight' => self::MOTION_HEIGHT,
            'areaBitmask' => $mask,
        ];
    }

    private function getOffsetByTimezone(string $timezone): int
    {
        try {
            return (new DateTimeImmutable('now', new DateTimeZone($timezone)))->getOffset();
        } catch (Exception) {
            return 3 * 3600; // Moscow (UTC+3)
        }
    }

    private function normalizeOsdText(string $text): string
    {
        // The camera renders the numero sign as a question mark
        $text = str_replace("\u{2116}", 'N', $text);

        // Match the web UI limit and avoid firmware truncation mid-UTF-8 character
        $text = mb_substr($text, 0, 64, 'UTF-8');
        return mb_strcut($text, 0, 255, 'UTF-8');
    }

    private function validateResult(string $method, mixed $result): array
    {
        if (!is_array($result) || !isset($result['status']) || !is_string($result['status'])) {
            throw new RuntimeException("RVX-4114 method $method returned an invalid result");
        }

        if ($result['status'] !== 'success') {
            throw new RuntimeException("RVX-4114 method $method returned status {$result['status']}");
        }

        return $result;
    }
}
