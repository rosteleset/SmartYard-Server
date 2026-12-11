<?php

namespace backends\ble;

use backends\backend;
use Exception;

/**
 * Base backend for managing BLE access and keys.
 */
abstract class ble extends backend
{
    /**
     * Returns the apartments associated with a BLE key.
     *
     * @param string $key BLE key reported by the intercom.
     * @return list<int> Apartment IDs, or an empty list if no apartments can be identified.
     */
    public function findFlatIdsByKey(string $key): array
    {
        return [];
    }

    /**
     * Returns the subscriber's BLE keys for mobile applications.
     *
     * @param int $subscriberId Subscriber ID.
     * @return list<array{key: string}> BLE keys, or an empty list if none are assigned.
     * @throws Exception If the keys cannot be read.
     */
    public function getMobileKeys(int $subscriberId): array
    {
        return $this->getKeys($subscriberId);
    }

    /**
     * Records when the intercom last reported a BLE key.
     *
     * @param string $key BLE key reported by the intercom.
     * @return void
     */
    public function markKeySeen(string $key): void
    {
    }

    /**
     * Returns whether the intercom's saved settings allow mobile BLE access.
     *
     * @param array $intercom Intercom returned by the households backend.
     * @return bool True if mobile BLE access is allowed.
     */
    abstract public function allowsMobileAccess(array $intercom): bool;

    /**
     * Deletes the subscriber's BLE key. Missing keys are ignored.
     *
     * @param int $subscriberId Subscriber ID.
     * @param string $key BLE key to delete.
     * @return void
     * @throws Exception If the key cannot be deleted.
     */
    abstract public function deleteKey(int $subscriberId, string $key): void;

    /**
     * Generates a BLE key for the subscriber.
     *
     * @param int $subscriberId Subscriber ID.
     * @return array{key: string} The subscriber's BLE key.
     * @throws Exception If the key cannot be generated.
     */
    abstract public function generateKey(int $subscriberId): array;

    /**
     * Returns the subscriber's BLE keys.
     *
     * @param int $subscriberId Subscriber ID.
     * @return list<array{key: string}> BLE keys, or an empty list if none are assigned.
     * @throws Exception If the keys cannot be read.
     */
    abstract public function getKeys(int $subscriberId): array;
}
