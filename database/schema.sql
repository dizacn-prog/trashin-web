-- TRASH-In web database (MySQL 5.7+ / MariaDB 10.3+)
-- Import once:  mysql -u USER -p DBNAME < schema.sql
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username       VARCHAR(40)  NOT NULL UNIQUE,
    display_name   VARCHAR(100) NOT NULL,          -- junkshop name
    password_hash  VARCHAR(255) NOT NULL,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kiosks (
    kiosk_id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id              INT UNSIGNED NOT NULL,
    kiosk_code           VARCHAR(40)  NOT NULL UNIQUE,   -- e.g. TRASH-IN-001 (same as KIOSK_CODE on the Pi)
    kiosk_name           VARCHAR(100) NOT NULL,
    location_description VARCHAR(255) NULL,
    api_key_hash         CHAR(64)     NOT NULL,          -- SHA-256 of the kiosk's secret key
    api_key_hint         CHAR(4)      NOT NULL,          -- last 4 chars, for display only
    is_active            TINYINT(1)   NOT NULL DEFAULT 1,
    last_seen_at         DATETIME     NULL,
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_kiosk_user FOREIGN KEY (user_id) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS waste_categories (
    category_id      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category_key     VARCHAR(50)  NOT NULL UNIQUE,
    category_name    VARCHAR(100) NOT NULL UNIQUE,
    valuation_method VARCHAR(30)  NOT NULL,              -- PerKg | PerPiece | None
    is_active        TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO waste_categories (category_key, category_name, valuation_method) VALUES
    ('plastic_bottle', 'Plastic Bottle',      'PerKg'),
    ('glass_bottle',   'Glass Bottle',        'PerPiece'),
    ('tin_can',        'Tin Can',             'PerKg'),
    ('residual',       'Residual Waste',      'None'),
    ('biodegradable',  'Biodegradable Waste', 'None');

-- Each junkshop owner sets their own buying rates.
CREATE TABLE IF NOT EXISTS junkshop_rates (
    rate_id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED NOT NULL,
    category_id    INT UNSIGNED NOT NULL,
    rate_amount    DECIMAL(10,2) NOT NULL,
    unit           VARCHAR(20)  NOT NULL,                -- kg | piece
    effective_from DATETIME     NOT NULL,
    effective_to   DATETIME     NULL,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    KEY idx_rate_lookup (user_id, category_id, is_active),
    CONSTRAINT fk_rate_user FOREIGN KEY (user_id) REFERENCES users(user_id),
    CONSTRAINT fk_rate_cat  FOREIGN KEY (category_id) REFERENCES waste_categories(category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per completed sort sent by a kiosk (event + transaction + weight in one table).
CREATE TABLE IF NOT EXISTS waste_transactions (
    transaction_id     INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event_id           VARCHAR(100) NOT NULL UNIQUE,     -- UUID from the kiosk; prevents duplicates
    user_id            INT UNSIGNED NOT NULL,
    kiosk_id           INT UNSIGNED NOT NULL,
    category_id        INT UNSIGNED NOT NULL,
    rate_id            INT UNSIGNED NULL,
    quantity           DECIMAL(10,3) NULL,
    unit               VARCHAR(20)  NULL,                -- kg | piece | item
    estimated_value    DECIMAL(10,2) NULL,
    weight_before      DOUBLE NULL,
    weight_after       DOUBLE NULL,
    measured_weight    DECIMAL(10,3) NULL,
    measurement_status VARCHAR(20)  NOT NULL DEFAULT 'verified',
    confidence         FLOAT NULL,
    status_message     VARCHAR(255) NULL,
    completed_at       DATETIME NOT NULL,                -- when the kiosk finished (UTC)
    received_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_tx_user_time (user_id, completed_at),
    KEY idx_tx_kiosk (kiosk_id),
    CONSTRAINT fk_tx_user  FOREIGN KEY (user_id)     REFERENCES users(user_id),
    CONSTRAINT fk_tx_kiosk FOREIGN KEY (kiosk_id)    REFERENCES kiosks(kiosk_id),
    CONSTRAINT fk_tx_cat   FOREIGN KEY (category_id) REFERENCES waste_categories(category_id),
    CONSTRAINT fk_tx_rate  FOREIGN KEY (rate_id)     REFERENCES junkshop_rates(rate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
