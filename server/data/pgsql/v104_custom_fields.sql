DROP INDEX IF EXISTS custom_fields_name;
CREATE UNIQUE INDEX custom_fields_name ON custom_fields (apply_to, field);
