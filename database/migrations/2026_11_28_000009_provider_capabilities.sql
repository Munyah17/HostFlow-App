-- HostFlow 1.2.1: cache server capability scan results on hosting providers
ALTER TABLE hosting_providers ADD COLUMN capabilities MEDIUMTEXT NULL AFTER last_check_message;
ALTER TABLE hosting_providers ADD COLUMN capabilities_scanned_at DATETIME NULL AFTER capabilities;
