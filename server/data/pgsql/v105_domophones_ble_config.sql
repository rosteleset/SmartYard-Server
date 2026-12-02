ALTER TABLE houses_domophones ADD COLUMN IF NOT EXISTS ble_config jsonb NOT NULL DEFAULT '{}'::jsonb;
