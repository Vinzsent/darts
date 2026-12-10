CREATE TABLE IF NOT EXISTS property_passes (
    pass_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    borrower_name VARCHAR(255) NOT NULL,
    department_unit VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (pass_id),
    KEY idx_property_pass_borrower (borrower_name),
    KEY idx_property_pass_department (department_unit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS property_pass_items (
    item_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pass_id INT UNSIGNED NOT NULL,
    item_name VARCHAR(255) NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    specific_description VARCHAR(500) NOT NULL DEFAULT '',
    reason_for_release VARCHAR(255) NOT NULL DEFAULT '',
    return_date DATE NULL,
    remarks VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (item_id),
    KEY idx_property_pass_items_pass (pass_id),
    CONSTRAINT fk_property_pass_items_pass
        FOREIGN KEY (pass_id) REFERENCES property_passes (pass_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
