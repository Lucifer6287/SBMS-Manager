-- ============================================================
--  SBMS — Full MySQL Schema
--  Run: mysql -u root -p < schema.sql
-- ============================================================

CREATE DATABASE IF NOT EXISTS sbms_pro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sbms_pro;

-- USERS
CREATE TABLE IF NOT EXISTS users (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    email       VARCHAR(150) UNIQUE NOT NULL,
    phone       VARCHAR(20) UNIQUE DEFAULT NULL,
    password    VARCHAR(255) NOT NULL,
    role        ENUM('Admin','Manager','HR','Staff') DEFAULT 'Staff',
    avatar      VARCHAR(255) DEFAULT NULL,
    status      ENUM('Active','Inactive') DEFAULT 'Active',
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- PRODUCTS
CREATE TABLE IF NOT EXISTS products (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(200) NOT NULL,
    sku         VARCHAR(50) UNIQUE NOT NULL,
    category    VARCHAR(100),
    supplier    VARCHAR(150),
    price       DECIMAL(12,2) DEFAULT 0,
    cost        DECIMAL(12,2) DEFAULT 0,
    stock       INT DEFAULT 0,
    used_qty    INT DEFAULT 0,
    emoji       VARCHAR(10) DEFAULT '📦',
    status      ENUM('In Stock','Low Stock','Out of Stock') DEFAULT 'In Stock',
    description TEXT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- EMPLOYEES
CREATE TABLE IF NOT EXISTS employees (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    role        VARCHAR(100),
    dept        VARCHAR(100),
    email       VARCHAR(150),
    phone       VARCHAR(20),
    salary      DECIMAL(12,2) DEFAULT 0,
    joined      DATE,
    address     VARCHAR(255),
    initials    VARCHAR(5),
    status      ENUM('Active','On Leave','Resigned','Terminated') DEFAULT 'Active',
    emergency_contact VARCHAR(100),
    emergency_phone   VARCHAR(20),
    blood_group VARCHAR(5),
    dob         DATE,
    gender      ENUM('Male','Female','Other'),
    photo       VARCHAR(255),
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ATTENDANCE
CREATE TABLE IF NOT EXISTS attendance (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    emp_id      INT NOT NULL,
    date        DATE NOT NULL,
    status      ENUM('present','absent','leave','weekend','holiday') DEFAULT 'present',
    check_in    TIME DEFAULT NULL,
    check_out   TIME DEFAULT NULL,
    notes       VARCHAR(255) DEFAULT NULL,
    UNIQUE KEY uniq_emp_date (emp_id, date),
    FOREIGN KEY (emp_id) REFERENCES employees(id) ON DELETE CASCADE
);

-- EXPENSES
CREATE TABLE IF NOT EXISTS expenses (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(200) NOT NULL,
    category    VARCHAR(100),
    amount      DECIMAL(12,2) DEFAULT 0,
    date        DATE,
    type        ENUM('Recurring','One-time') DEFAULT 'One-time',
    status      ENUM('Paid','Pending','Cancelled') DEFAULT 'Pending',
    notes       TEXT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ORDERS
CREATE TABLE IF NOT EXISTS orders (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    code        VARCHAR(20) UNIQUE NOT NULL,
    customer    VARCHAR(200) NOT NULL,
    product     TEXT,
    amount      DECIMAL(12,2) DEFAULT 0,
    date        DATE,
    status      ENUM('Pending','Processing','Shipped','Delivered','Cancelled') DEFAULT 'Pending',
    payment     ENUM('Unpaid','Partial','Paid') DEFAULT 'Unpaid',
    notes       TEXT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- RECRUITMENT (Job Postings)
CREATE TABLE IF NOT EXISTS job_postings (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(200) NOT NULL,
    dept        VARCHAR(100),
    type        ENUM('Full-time','Part-time','Contract','Internship') DEFAULT 'Full-time',
    location    VARCHAR(150),
    salary_min  DECIMAL(12,2),
    salary_max  DECIMAL(12,2),
    description TEXT,
    requirements TEXT,
    status      ENUM('Open','Closed','On Hold') DEFAULT 'Open',
    posted_date DATE,
    deadline    DATE,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- APPLICANTS
CREATE TABLE IF NOT EXISTS applicants (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    job_id      INT,
    name        VARCHAR(100) NOT NULL,
    email       VARCHAR(150),
    phone       VARCHAR(20),
    resume      VARCHAR(255),
    cover_letter TEXT,
    status      ENUM('Applied','Screening','Interview','Offer','Hired','Rejected') DEFAULT 'Applied',
    source      VARCHAR(100),
    rating      TINYINT DEFAULT 0,
    notes       TEXT,
    applied_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (job_id) REFERENCES job_postings(id) ON DELETE SET NULL
);

-- LEAVE MANAGEMENT
CREATE TABLE IF NOT EXISTS leave_requests (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    emp_id      INT NOT NULL,
    type        ENUM('Annual','Sick','Casual','Maternity','Paternity','Unpaid','Other') DEFAULT 'Annual',
    from_date   DATE NOT NULL,
    to_date     DATE NOT NULL,
    days        INT DEFAULT 1,
    reason      TEXT,
    status      ENUM('Pending','Approved','Rejected','Cancelled') DEFAULT 'Pending',
    approved_by INT DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (emp_id) REFERENCES employees(id) ON DELETE CASCADE
);

-- PAYROLL
CREATE TABLE IF NOT EXISTS payroll (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    emp_id          INT NOT NULL,
    month           VARCHAR(7) NOT NULL,  -- YYYY-MM
    basic           DECIMAL(12,2) DEFAULT 0,
    hra             DECIMAL(12,2) DEFAULT 0,
    allowances      DECIMAL(12,2) DEFAULT 0,
    deductions      DECIMAL(12,2) DEFAULT 0,
    pf              DECIMAL(12,2) DEFAULT 0,
    tax             DECIMAL(12,2) DEFAULT 0,
    net_salary      DECIMAL(12,2) DEFAULT 0,
    status          ENUM('Pending','Processed','Paid') DEFAULT 'Pending',
    paid_on         DATE DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_emp_month (emp_id, month),
    FOREIGN KEY (emp_id) REFERENCES employees(id) ON DELETE CASCADE
);

-- PERFORMANCE
CREATE TABLE IF NOT EXISTS performance (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    emp_id      INT NOT NULL,
    period      VARCHAR(20),
    rating      DECIMAL(3,1),
    kpi_score   DECIMAL(5,2),
    goals_met   INT DEFAULT 0,
    goals_total INT DEFAULT 0,
    feedback    TEXT,
    reviewer_id INT,
    status      ENUM('Draft','Submitted','Reviewed') DEFAULT 'Draft',
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (emp_id) REFERENCES employees(id) ON DELETE CASCADE
);

-- ANNOUNCEMENTS
CREATE TABLE IF NOT EXISTS announcements (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(200) NOT NULL,
    content     TEXT,
    type        ENUM('General','HR','Policy','Event','Urgent') DEFAULT 'General',
    audience    ENUM('All','Admin','HR','Staff') DEFAULT 'All',
    posted_by   INT,
    pinned      TINYINT(1) DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- INVOICES
CREATE TABLE IF NOT EXISTS invoices (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    invoice_no  VARCHAR(30) UNIQUE NOT NULL,
    customer    VARCHAR(200),
    customer_email VARCHAR(150),
    customer_address TEXT,
    items       JSON,
    subtotal    DECIMAL(12,2) DEFAULT 0,
    tax_rate    DECIMAL(5,2) DEFAULT 18,
    tax_amount  DECIMAL(12,2) DEFAULT 0,
    discount    DECIMAL(12,2) DEFAULT 0,
    total       DECIMAL(12,2) DEFAULT 0,
    status      ENUM('Draft','Sent','Paid','Overdue','Cancelled') DEFAULT 'Draft',
    due_date    DATE,
    notes       TEXT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- SHIFTS
CREATE TABLE IF NOT EXISTS shifts (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    start_time  TIME NOT NULL,
    end_time    TIME NOT NULL,
    break_mins  INT DEFAULT 30,
    color       VARCHAR(20) DEFAULT '#f5a623',
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- SHIFT ASSIGNMENTS
CREATE TABLE IF NOT EXISTS shift_assignments (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    emp_id      INT NOT NULL,
    shift_id    INT NOT NULL,
    date        DATE NOT NULL,
    UNIQUE KEY uniq_shift (emp_id, date),
    FOREIGN KEY (emp_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (shift_id) REFERENCES shifts(id) ON DELETE CASCADE
);

-- ACTIVITY LOG
CREATE TABLE IF NOT EXISTS activity_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT,
    action      VARCHAR(200),
    module      VARCHAR(50),
    details     TEXT,
    ip          VARCHAR(45),
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ─── SEED DATA ─────────────────────────────────────────────

INSERT IGNORE INTO users (name, email, password, role) VALUES
('Admin User', 'admin@sbms.in', '$2y$10$9enpUfSg74spV/W4M2jcM.tqTox8rAtvkNIDaBF9ZUtsg4/HEsvm2', 'Admin'),
('HR Manager', 'hr@sbms.in', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'HR');

INSERT IGNORE INTO products (name, sku, category, supplier, price, cost, stock, used_qty, emoji, status) VALUES
('Office Chair Premium', 'FUR-001', 'Furniture', 'FurniMax Ltd', 8500, 5200, 24, 6, '🪑', 'In Stock'),
('Laptop Dell XPS 15', 'ELE-002', 'Electronics', 'TechHub India', 95000, 78000, 8, 2, '💻', 'Low Stock'),
('A4 Paper Reams (Box)', 'STA-003', 'Stationery', 'PaperWorld', 2200, 1400, 60, 20, '📄', 'In Stock'),
('Coffee Machine', 'APP-004', 'Appliances', 'BrewTech', 12000, 8500, 3, 1, '☕', 'In Stock'),
('Webcam HD 1080p', 'ELE-005', 'Electronics', 'TechHub India', 3500, 2100, 0, 5, '📷', 'Out of Stock'),
('Standing Desk', 'FUR-006', 'Furniture', 'FurniMax Ltd', 22000, 15000, 5, 0, '🖥️', 'Low Stock');

INSERT IGNORE INTO employees (name, role, dept, email, phone, salary, joined, address, initials, status, blood_group, gender) VALUES
('Aarav Sharma', 'Senior Developer', 'Technology', 'aarav@sbms.in', '+91 98765 43210', 85000, '2022-03-15', 'Koramangala, Bengaluru', 'AS', 'Active', 'O+', 'Male'),
('Priya Nair', 'Product Manager', 'Management', 'priya@sbms.in', '+91 97654 32109', 92000, '2021-07-01', 'Indiranagar, Bengaluru', 'PN', 'Active', 'A+', 'Female'),
('Rohan Mehta', 'Sales Executive', 'Sales', 'rohan@sbms.in', '+91 96543 21098', 45000, '2023-01-10', 'HSR Layout, Bengaluru', 'RM', 'Active', 'B+', 'Male'),
('Sneha Reddy', 'UI Designer', 'Design', 'sneha@sbms.in', '+91 95432 10987', 65000, '2022-09-20', 'Whitefield, Bengaluru', 'SR', 'Active', 'AB+', 'Female'),
('Vikram Joshi', 'Accountant', 'Finance', 'vikram@sbms.in', '+91 94321 09876', 55000, '2020-12-05', 'JP Nagar, Bengaluru', 'VJ', 'On Leave', 'O-', 'Male');

INSERT IGNORE INTO expenses (title, category, amount, date, type, status, notes) VALUES
('Server Hosting', 'Technology', 15000, '2026-03-01', 'Recurring', 'Paid', 'AWS Monthly'),
('Office Rent', 'Operations', 45000, '2026-03-01', 'Recurring', 'Paid', 'Monthly rent'),
('Employee Salaries', 'HR', 342000, '2026-03-05', 'Recurring', 'Paid', 'March payroll'),
('Marketing Campaign', 'Marketing', 28000, '2026-03-10', 'One-time', 'Paid', 'Instagram + Google Ads'),
('Equipment Purchase', 'Technology', 95000, '2026-03-12', 'One-time', 'Pending', '2 Dell Laptops'),
('Team Lunch', 'HR', 8500, '2026-03-15', 'One-time', 'Paid', 'Monthly team outing'),
('Utilities', 'Operations', 12000, '2026-03-20', 'Recurring', 'Pending', 'Electricity + Internet');

INSERT IGNORE INTO orders (code, customer, product, amount, date, status, payment) VALUES
('ORD-1001', 'TechSolutions Pvt', 'Laptop Dell XPS 15 x2', 190000, '2026-03-22', 'Delivered', 'Paid'),
('ORD-1002', 'GreenLeaf Co', 'Office Chair x6', 51000, '2026-03-20', 'Processing', 'Paid'),
('ORD-1003', 'BuildRight Ltd', 'Standing Desk x3', 66000, '2026-03-19', 'Shipped', 'Partial'),
('ORD-1004', 'StartupHub', 'A4 Paper x10, Webcam x2', 29000, '2026-03-18', 'Pending', 'Unpaid'),
('ORD-1005', 'Namma Coffee Pvt', 'Coffee Machine x1', 12000, '2026-03-16', 'Delivered', 'Paid');

INSERT IGNORE INTO job_postings (title, dept, type, location, salary_min, salary_max, description, requirements, status, posted_date, deadline) VALUES
('Senior PHP Developer', 'Technology', 'Full-time', 'Bengaluru', 70000, 100000, 'Looking for an experienced PHP developer', 'PHP, MySQL, REST APIs, 3+ years exp', 'Open', '2026-03-01', '2026-04-30'),
('UI/UX Designer', 'Design', 'Full-time', 'Bengaluru', 50000, 80000, 'Creative UI/UX designer needed', 'Figma, Adobe XD, 2+ years exp', 'Open', '2026-03-10', '2026-04-20'),
('Sales Manager', 'Sales', 'Full-time', 'Remote', 60000, 90000, 'Experienced sales manager', 'B2B sales, 5+ years exp', 'Open', '2026-03-15', '2026-04-25');

INSERT IGNORE INTO applicants (job_id, name, email, phone, status, source, rating) VALUES
(1, 'Arjun Patel', 'arjun@email.com', '+91 90000 11111', 'Interview', 'LinkedIn', 4),
(1, 'Meera Singh', 'meera@email.com', '+91 90000 22222', 'Screening', 'Naukri', 3),
(2, 'Ravi Kumar', 'ravi@email.com', '+91 90000 33333', 'Applied', 'Indeed', 3),
(3, 'Anjali Das', 'anjali@email.com', '+91 90000 44444', 'Offer', 'Referral', 5);

INSERT IGNORE INTO announcements (title, content, type, audience, posted_by, pinned) VALUES
('Q1 Performance Review Scheduled', 'Performance reviews for Q1 2026 will be conducted from April 1-15. All employees must submit self-assessments by March 30.', 'HR', 'All', 1, 1),
('Office Holiday - Ugadi', 'The office will be closed on March 30 for Ugadi. Wishing everyone a Happy New Year!', 'Event', 'All', 1, 0),
('New Leave Policy Update', 'Updated leave policy effective April 1, 2026. Casual leaves increased to 12 days per year.', 'Policy', 'All', 1, 0);

INSERT IGNORE INTO shifts (name, start_time, end_time, break_mins, color) VALUES
('Morning Shift', '06:00:00', '14:00:00', 30, '#3b82f6'),
('General Shift', '09:00:00', '18:00:00', 60, '#22c55e'),
('Evening Shift', '14:00:00', '22:00:00', 30, '#f5a623'),
('Night Shift', '22:00:00', '06:00:00', 30, '#a855f7');

INSERT IGNORE INTO invoices (invoice_no, customer, customer_email, subtotal, tax_amount, total, status, due_date) VALUES
('INV-2026-001', 'TechSolutions Pvt', 'billing@techsol.com', 161017, 28983, 190000, 'Paid', '2026-04-05'),
('INV-2026-002', 'GreenLeaf Co', 'accounts@greenleaf.com', 43220, 7780, 51000, 'Sent', '2026-04-20'),
('INV-2026-003', 'BuildRight Ltd', 'finance@buildright.com', 55932, 10068, 66000, 'Paid', '2026-04-10');

-- ─── NEW TABLES FOR V3/V4 (clean consolidated block) ───────

CREATE TABLE IF NOT EXISTS employee_documents (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    emp_id        INT NOT NULL,
    type          ENUM('Resume','ID Card','Certificate','Contract','Other') DEFAULT 'Resume',
    filename      VARCHAR(255) NOT NULL,
    original_name VARCHAR(255),
    file_size     INT DEFAULT 0,
    uploaded_by   INT,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (emp_id) REFERENCES employees(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS id_cards (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    emp_id       INT NOT NULL UNIQUE,
    card_no      VARCHAR(30) UNIQUE NOT NULL,
    issued_date  DATE,
    expiry_date  DATE,
    status       ENUM('Active','Expired','Revoked') DEFAULT 'Active',
    generated_by INT,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (emp_id) REFERENCES employees(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS events (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(200) NOT NULL,
    description TEXT,
    type        ENUM('Meeting','Holiday','Training','Conference','Other') DEFAULT 'Meeting',
    start_date  DATETIME NOT NULL,
    end_date    DATETIME,
    location    VARCHAR(200),
    all_day     TINYINT(1) DEFAULT 0,
    color       VARCHAR(10) DEFAULT '#3b82f6',
    created_by  INT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS permission_requests (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT NOT NULL,
    module       VARCHAR(50) NOT NULL,
    reason       TEXT,
    duration_hrs INT DEFAULT 4,
    status       ENUM('Pending','Approved','Rejected','Expired') DEFAULT 'Pending',
    approved_by  INT DEFAULT NULL,
    expires_at   DATETIME DEFAULT NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS sales (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    order_id   INT,
    product    VARCHAR(200),
    customer   VARCHAR(200),
    qty        INT DEFAULT 1,
    unit_price DECIMAL(12,2) DEFAULT 0,
    total      DECIMAL(12,2) DEFAULT 0,
    sale_date  DATE,
    channel    ENUM('Direct','Online','Referral','Partner','Other') DEFAULT 'Direct',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT IGNORE INTO events (title,description,type,start_date,end_date,all_day,color,created_by) VALUES
('Q1 Performance Review','Annual performance reviews for all staff','Meeting','2026-04-01 09:00:00','2026-04-15 18:00:00',0,'#f5a623',1),
('Ugadi Holiday','Public holiday - office closed','Holiday','2026-03-30 00:00:00',NULL,1,'#22c55e',1),
('Team Training - PHP 8','Advanced PHP training session','Training','2026-04-10 10:00:00','2026-04-10 17:00:00',0,'#3b82f6',1),
('Product Launch Meeting','New product line discussion','Conference','2026-04-20 14:00:00','2026-04-20 16:00:00',0,'#a855f7',1);

INSERT IGNORE INTO sales (order_id,product,customer,qty,unit_price,total,sale_date,channel)
SELECT id,'Mixed Products',customer,1,amount,amount,date,'Direct'
FROM orders
WHERE id NOT IN (SELECT DISTINCT order_id FROM sales WHERE order_id IS NOT NULL);

-- ============================================================
--  V5: Analytics + Project Management + Clients Communication
-- ============================================================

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
    id              INT AUTO_INCREMENT PRIMARY KEY,
    company_name    VARCHAR(200) NOT NULL,
    contact_name    VARCHAR(120) DEFAULT NULL,
    email           VARCHAR(150) DEFAULT NULL,
    phone           VARCHAR(25) DEFAULT NULL,
    product_interest VARCHAR(200) DEFAULT NULL,
    status          ENUM('Active','Prospect','On Hold','Inactive') DEFAULT 'Active',
    notes           TEXT,
    created_by      INT DEFAULT NULL,
    updated_by      INT DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS project_management (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    project_name    VARCHAR(200) NOT NULL,
    client_id       INT DEFAULT NULL,
    owner_name      VARCHAR(120) DEFAULT NULL,
    product_name    VARCHAR(200) DEFAULT NULL,
    current_location VARCHAR(200) DEFAULT NULL,
    status          ENUM('Planned','In Progress','Review','Blocked','Completed','On Hold') DEFAULT 'Planned',
    priority        ENUM('Low','Medium','High','Critical') DEFAULT 'Medium',
    progress_pct    TINYINT UNSIGNED DEFAULT 0,
    start_date      DATE DEFAULT NULL,
    due_date        DATE DEFAULT NULL,
    description     TEXT,
    created_by      INT DEFAULT NULL,
    updated_by      INT DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS project_updates (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    project_id      INT NOT NULL,
    update_note     TEXT,
    location        VARCHAR(200) DEFAULT NULL,
    status          ENUM('Planned','In Progress','Review','Blocked','Completed','On Hold') DEFAULT 'In Progress',
    progress_pct    TINYINT UNSIGNED DEFAULT 0,
    updated_by      INT DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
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
