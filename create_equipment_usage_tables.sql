CREATE TABLE IF NOT EXISTS equipment_usage_reports (
    usage_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    borrower_name VARCHAR(255) NOT NULL,
    department VARCHAR(255) NOT NULL,
    purpose VARCHAR(255) NOT NULL DEFAULT '',
    date_filed DATE NOT NULL,
    borrowed_at DATETIME NULL,
    returned_at DATETIME NULL,
    remarks TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (usage_id),
    KEY idx_equipment_usage_date_filed (date_filed),
    KEY idx_equipment_usage_borrower (borrower_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS equipment_usage_items (
    item_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usage_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    equipment_unit VARCHAR(255) NOT NULL,
    good_condition TINYINT UNSIGNED NOT NULL DEFAULT 0,
    damaged TINYINT UNSIGNED NOT NULL DEFAULT 0,
    missing TINYINT UNSIGNED NOT NULL DEFAULT 0,
    remarks VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (item_id),
    KEY idx_equipment_usage_items_report (usage_id),
    CONSTRAINT fk_equipment_usage_items_report
        FOREIGN KEY (usage_id) REFERENCES equipment_usage_reports (usage_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
