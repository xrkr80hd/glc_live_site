-- Church Info roster: households and the people in them.
-- Safe to run more than once.
CREATE TABLE IF NOT EXISTS roster_households (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    household_name VARCHAR(120) NOT NULL,
    street VARCHAR(160) NULL,
    city VARCHAR(80) NULL,
    state VARCHAR(40) NULL,
    zip VARCHAR(10) NULL,
    phone VARCHAR(40) NULL,
    email VARCHAR(254) NULL,
    notes TEXT NULL,
    source VARCHAR(10) NOT NULL DEFAULT 'form',
    is_reviewed TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_roster_households_name (household_name),
    KEY idx_roster_households_reviewed (is_reviewed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS roster_members (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    household_id INT UNSIGNED NOT NULL,
    first_name VARCHAR(60) NOT NULL,
    last_name VARCHAR(60) NULL,
    phone VARCHAR(40) NULL,
    email VARCHAR(254) NULL,
    birthday DATE NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    KEY idx_roster_members_household (household_id),
    CONSTRAINT fk_roster_members_household FOREIGN KEY (household_id) REFERENCES roster_households (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
