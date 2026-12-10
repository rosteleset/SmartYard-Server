<?php

namespace hw\ip\domophone\rubetek;

use hw\Interface\BleInterface;

/**
 * Represents a Rubetek RV-3434 intercom.
 */
class rv3434 extends rubetek implements BleInterface
{
    public function configureBle(bool $enabled, array $settings): void
    {
        $config = $this->apiCall('/settings/ble');

        $config['enable'] = $enabled;
        $config['mark']['distance']['enable'] = $settings['tagProximity'];
        $config['mark']['button']['enable'] = $settings['tagButton'];
        $config['app']['distance']['enable'] = $settings['appProximity'];
        $config['app']['button']['enable'] = $settings['appButton'];
        $config['triggered_rssi']['distance'] = $settings['proximityRssi'];
        $config['triggered_rssi']['button'] = $settings['buttonRssi'];

        $this->apiCall('/settings/ble', 'PATCH', $config);
    }

    public function getBleConfig(): array
    {
        $config = $this->apiCall('/settings/ble');

        return [
            'enabled' => $config['enable'],
            'settings' => [
                'tagProximity' => $config['mark']['distance']['enable'],
                'tagButton' => $config['mark']['button']['enable'],
                'appProximity' => $config['app']['distance']['enable'],
                'appButton' => $config['app']['button']['enable'],
                'proximityRssi' => $config['triggered_rssi']['distance'],
                'buttonRssi' => $config['triggered_rssi']['button'],
            ],
        ];
    }

    public function getDisplayTextLinesCount(): int
    {
        return 3;
    }
}
