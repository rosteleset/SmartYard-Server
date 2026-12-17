<?php

namespace hw\ip\camera\rubetek;

use hw\ip\camera\camera;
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
    private ?Http $http = null;
    private ?HttpJsonRpcClient $jsonRpcClient = null;

    public function configureEventServer(string $url): void
    {
        // TODO: Implement configureEventServer() method.
    }

    public function configureMotionDetection(array $detectionZones): void
    {
        // TODO: Implement configureMotionDetection() method.
    }

    public function configureNtp(string $server, int $port = 123, string $timezone = 'Europe/Moscow'): void
    {
        // TODO: Implement configureNtp() method.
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
        // TODO: Implement reboot() method.
    }

    public function reset(): void
    {
        // TODO: Implement reset() method.
    }

    public function setAdminPassword(string $password): void
    {
        // TODO: Implement setAdminPassword() method.
    }

    public function setOsdText(string $text = ''): void
    {
        // TODO: Implement setOsdText() method.
    }

    public function syncData(): void
    {
        // TODO: Implement syncData() method.
    }

    public function transformDbConfig(array $dbConfig): array
    {
        // TODO: Implement transformDbConfig() method.
        return $dbConfig;
    }

    protected function getEventServer(): string
    {
        // TODO: Implement getEventServer() method.
        return '';
    }

    protected function getMotionDetectionConfig(): array
    {
        // TODO: Implement getMotionDetectionConfig() method.
        return [];
    }

    protected function getNtpConfig(): array
    {
        // TODO: Implement getNtpConfig() method.
        return [];
    }

    protected function getOsdText(): string
    {
        // TODO: Implement getOsdText() method.
        return '';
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
