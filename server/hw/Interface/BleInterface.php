<?php

namespace hw\Interface;

/**
 * Interface for managing BLE.
 */
interface BleInterface
{
    /**
     * Applies the BLE configuration.
     *
     * @param bool $enabled Whether BLE is enabled.
     * @param array $settings BLE settings for the selected model.
     */
    public function configureBle(bool $enabled, array $settings): void;

    /**
     * Returns the current BLE configuration.
     *
     * @return array{enabled: bool, settings: array} BLE switch and model-specific settings.
     */
    public function getBleConfig(): array;
}
