-- HostFlow 1.2.2: remember how many years a domain was registered for (registrar API needs it)
ALTER TABLE domains ADD COLUMN registration_years INT NULL AFTER renewal_price;
