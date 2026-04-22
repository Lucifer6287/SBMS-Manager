CREATE TABLE IF NOT EXISTS analytics_reports (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    title           VARCHAR(200) NOT NULL,
    report_type     ENUM('Overview','Sales','Finance','HR','Projects','Custom') DEFAULT 'Overview',
    period_from     DATE DEFAULT NULL,
    period_to       DATE DEFAULT NULL,
    notes           TEXT,
    created_by      INT DEFAULT NULL,
    updated_by      INT DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS clients (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    company_name     VARCHAR(200) NOT NULL,
    contact_name     VARCHAR(120) DEFAULT NULL,
    email            VARCHAR(150) DEFAULT NULL,
    phone            VARCHAR(25) DEFAULT NULL,
    product_interest VARCHAR(200) DEFAULT NULL,
    status           ENUM('Active','Prospect','On Hold','Inactive') DEFAULT 'Active',
    notes            TEXT,
    created_by       INT DEFAULT NULL,
    updated_by       INT DEFAULT NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS project_management (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    project_name     VARCHAR(200) NOT NULL,
    client_id        INT DEFAULT NULL,
    owner_name       VARCHAR(120) DEFAULT NULL,
    product_name     VARCHAR(200) DEFAULT NULL,
    current_location VARCHAR(200) DEFAULT NULL,
    status           ENUM('Planned','In Progress','Review','Blocked','Completed','On Hold') DEFAULT 'Planned',
    priority         ENUM('Low','Medium','High','Critical') DEFAULT 'Medium',
    progress_pct     TINYINT UNSIGNED DEFAULT 0,
    start_date       DATE DEFAULT NULL,
    due_date         DATE DEFAULT NULL,
    description      TEXT,
    created_by       INT DEFAULT NULL,
    updated_by       INT DEFAULT NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS project_updates (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    project_id   INT NOT NULL,
    update_note  TEXT,
    location     VARCHAR(200) DEFAULT NULL,
    status       ENUM('Planned','In Progress','Review','Blocked','Completed','On Hold') DEFAULT 'In Progress',
    progress_pct TINYINT UNSIGNED DEFAULT 0,
    updated_by   INT DEFAULT NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES project_management(id) ON DELETE CASCADE,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS client_messages (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    client_id       INT NOT NULL,
    sender_role     ENUM('Client','Admin','HR') DEFAULT 'Client',
    message_type    ENUM('Query','Information','Product Update','Feedback','Issue','Other') DEFAULT 'Query',
    subject         VARCHAR(200) DEFAULT NULL,
    message         TEXT NOT NULL,
    sent_by_user_id INT DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (sent_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

INSERT IGNORE INTO clients (id, company_name, contact_name, email, phone, product_interest, status, notes, created_by)
VALUES
(1, 'Northwind Labs', 'Isha Verma', 'isha@northwindlabs.com', '+91 90000 55555', 'Inventory Suite', 'Active', 'Interested in full HR + Inventory package', 1),
(2, 'BluePeak Retail', 'Kabir Rao', 'kabir@bluepeak.in', '+91 90000 66666', 'Payroll Automation', 'Prospect', 'Requested custom payroll workflow', 1);

INSERT IGNORE INTO project_management (id, project_name, client_id, owner_name, product_name, current_location, status, priority, progress_pct, start_date, due_date, description, created_by)
VALUES
(1, 'Northwind Inventory Rollout', 1, 'Priya Nair', 'Inventory Suite', 'Bengaluru HQ', 'In Progress', 'High', 62, '2026-03-10', '2026-05-20', 'Phase-wise rollout of inventory and order workflow', 1),
(2, 'BluePeak Payroll Setup', 2, 'Aarav Sharma', 'Payroll Automation', 'Remote - Configuration', 'Review', 'Medium', 78, '2026-03-25', '2026-04-30', 'Validation and approval of payroll templates', 1);

INSERT IGNORE INTO project_updates (project_id, update_note, location, status, progress_pct, updated_by)
VALUES
(1, 'Completed SKU mapping and stock migration for two warehouses.', 'Warehouse Cluster A', 'In Progress', 62, 1),
(2, 'Client approved salary component mapping. Final QA in progress.', 'Remote - QA', 'Review', 78, 1);

INSERT IGNORE INTO analytics_reports (id, title, report_type, period_from, period_to, notes, created_by)
VALUES
(1, 'Q1 Business Performance', 'Overview', '2026-01-01', '2026-03-31', 'Executive snapshot of sales, expenses, and project status', 1);

INSERT IGNORE INTO client_messages (client_id, sender_role, message_type, subject, message, sent_by_user_id)
VALUES
(1, 'Client', 'Query', 'Inventory sync status', 'Can you share the current rollout status for our inventory sync?', NULL),
(1, 'Admin', 'Information', 'Inventory sync status', 'Phase 2 is in progress, expected completion by next Friday.', 1),
(2, 'HR', 'Product Update', 'Payroll workflow', 'We have updated the payroll approval flow as requested.', 2);

-- Default admin credential update
UPDATE users
SET password = '$2y$10$9enpUfSg74spV/W4M2jcM.tqTox8rAtvkNIDaBF9ZUtsg4/HEsvm2'
WHERE email = 'admin@sbms.in';

ALTER TABLE users
ADD COLUMN IF NOT EXISTS phone VARCHAR(20) UNIQUE DEFAULT NULL AFTER email;
