-- ============================================================================
-- Migration: structured global locations + zip code
-- Apply once to an existing installation (fresh installs get this from
-- schema.sql). Safe to re-run.
--
-- After running this migration, import the GeoNames directory with:
--   php database/import-locations.php
-- ============================================================================

USE acc_alumni;

CREATE TABLE IF NOT EXISTS countries (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  iso2 CHAR(2) NOT NULL,
  iso3 CHAR(3) DEFAULT NULL,
  name VARCHAR(100) NOT NULL,
  phone_code VARCHAR(20) DEFAULT NULL,
  postal_code_format VARCHAR(100) DEFAULT NULL,
  postal_code_regex VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_countries_iso2 (iso2),
  KEY idx_countries_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS states (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  country_id SMALLINT UNSIGNED NOT NULL,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(150) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_states_code (code),
  UNIQUE KEY uq_states_country_name (country_id, name),
  KEY idx_states_country (country_id, name),
  CONSTRAINT fk_states_country FOREIGN KEY (country_id)
    REFERENCES countries (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cities (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  state_id INT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cities_state_name (state_id, name),
  KEY idx_cities_state (state_id, name),
  KEY idx_cities_name (name),
  CONSTRAINT fk_cities_state FOREIGN KEY (state_id)
    REFERENCES states (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS acc_add_column;
DROP PROCEDURE IF EXISTS acc_add_index;

DELIMITER //
CREATE PROCEDURE acc_add_column(IN tbl VARCHAR(64), IN col VARCHAR(64), IN definition TEXT)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = tbl AND column_name = col
  ) THEN
    SET @ddl = CONCAT('ALTER TABLE `', tbl, '` ADD COLUMN `', col, '` ', definition);
    PREPARE stmt FROM @ddl;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END //

CREATE PROCEDURE acc_add_index(IN tbl VARCHAR(64), IN idx VARCHAR(64), IN definition TEXT)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = tbl AND index_name = idx
  ) THEN
    SET @ddl = CONCAT('ALTER TABLE `', tbl, '` ADD ', definition);
    PREPARE stmt FROM @ddl;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END //
DELIMITER ;

CALL acc_add_column('alumni', 'street_address', 'VARCHAR(255) DEFAULT NULL AFTER date_of_birth');
CALL acc_add_column('alumni', 'city_name', 'VARCHAR(150) DEFAULT NULL AFTER street_address');
CALL acc_add_column('alumni', 'state_name', 'VARCHAR(150) DEFAULT NULL AFTER city_name');
CALL acc_add_column('alumni', 'zip_code', 'VARCHAR(20) DEFAULT NULL AFTER state_name');
CALL acc_add_column('alumni', 'country_code', 'CHAR(2) DEFAULT NULL AFTER zip_code');
CALL acc_add_column('alumni', 'country_name', 'VARCHAR(100) DEFAULT NULL AFTER country_code');

-- Preserve legacy free-text addresses by moving them into street_address.
-- The college is Philippine, so existing rows default to the Philippines.
SET @has_address = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'alumni' AND column_name = 'address'
);
SET @ddl = IF(
  @has_address > 0,
  'UPDATE alumni SET street_address = LEFT(address, 255), country_code = ''PH'', country_name = ''Philippines'' WHERE address IS NOT NULL AND address <> '''' AND (street_address IS NULL OR street_address = '''')',
  'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(@has_address > 0, 'ALTER TABLE alumni DROP COLUMN address', 'SELECT 1');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CALL acc_add_index('alumni', 'idx_alumni_country', 'KEY idx_alumni_country (country_name)');
CALL acc_add_index('alumni', 'idx_alumni_city', 'KEY idx_alumni_city (city_name)');
CALL acc_add_index('alumni', 'idx_alumni_zip', 'KEY idx_alumni_zip (zip_code)');

DROP PROCEDURE IF EXISTS acc_add_column;
DROP PROCEDURE IF EXISTS acc_add_index;

-- Existing rows now have a street address and country but no province/city.
-- They remain readable; the next edit of that profile must complete the
-- structured location.
SELECT id, email, street_address, city_name, state_name, zip_code, country_name
FROM alumni
WHERE country_code IS NOT NULL
  AND (city_name IS NULL OR city_name = '' OR state_name IS NULL OR state_name = '')
ORDER BY id;
