# SBMS — Smart Business Management Suite v2.0

A complete **PHP + MySQL** multi-module business management system with full HRMS.

---

## 📦 Project Structure

```
sbms/
├── index.php                  ← Login page
├── schema.sql                 ← Full MySQL database schema + seed data
├── config/
│   └── database.php           ← DB connection & helpers
├── includes/
│   ├── auth.php               ← Session & auth helpers
│   ├── header.php             ← Sidebar + topbar layout
│   └── footer.php             ← Closing HTML
├── api/
│   └── auth.php               ← Login/logout/register API
├── assets/
│   └── css/
│       └── style.css          ← Full dark theme stylesheet
├── modules/
│   ├── dashboard.php          ← KPI overview & charts
│   ├── products.php           ← Inventory management
│   ├── expenses.php           ← Expense tracking
│   ├── orders.php             ← Order management
│   ├── invoices.php           ← Invoice generator
│   ├── employees.php          ← Employee directory + profiles
│   ├── recruitment.php        ← Job postings & applicant pipeline
│   ├── attendance.php         ← Daily attendance tracking
│   ├── leaves.php             ← Leave management & balances
│   ├── payroll.php            ← Payroll processing
│   ├── performance.php        ← KPI & performance reviews
│   ├── shifts.php             ← Shift & roster management
│   ├── announcements.php      ← Company announcements
│   └── admin.php              ← Admin panel & user management
└── uploads/                   ← File uploads directory
```

---

## 🚀 Installation

### Requirements
- PHP 8.0+
- MySQL 8.0+ / MariaDB 10.5+
- Web server (Apache/Nginx) or PHP built-in server

### Step 1 — Import Database
```bash
mysql -u root -p -e "source schema.sql"
```
Or in MySQL Workbench / phpMyAdmin → Import → select `schema.sql`

### Step 2 — Configure Database
Edit `config/database.php`:
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');       // Your MySQL username
define('DB_PASS', '');           // Your MySQL password
define('DB_NAME', 'sbms_pro');
```

### Step 3 — Set Up Web Server

**Option A — PHP Built-in Server (Development)**
```bash
cd sbms
php -S localhost:8000
```
Open: http://localhost:8000

**Option B — Apache (XAMPP/WAMP)**
- Copy `sbms/` to `htdocs/sbms/`
- Open: http://localhost/sbms

**Option C — Nginx**
```nginx
server {
    listen 80;
    root /path/to/sbms;
    index index.php;
    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.0-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

### Step 4 — Login
Default credentials (seeded from schema.sql):
- **Email:** admin@sbms.in
- **Password:** @mahato@6287

---

## ✨ Features

### Business Management
| Module | Features |
|--------|---------|
| Dashboard | Revenue/expense charts, KPI cards, announcements |
| Products | Inventory with stock levels, categories, margins |
| Expenses | Recurring/one-time tracking, category analysis |
| Orders | Full order pipeline (Pending→Processing→Shipped→Delivered) |
| Invoices | Invoice generator with GST, line items, PDF-ready |

### HRMS Modules
| Module | Features |
|--------|---------|
| Employees | Full profiles, emergency contacts, blood group |
| Recruitment | Job postings, Kanban applicant pipeline, hire to employee |
| Attendance | Daily marking, check-in/out times, monthly calendar |
| Leave Management | Apply/approve leaves, leave balance tracking |
| Payroll | Auto-compute basic/HRA/PF/tax, pay all, slips |
| Performance | KPI scores, star ratings, goals tracking |
| Shifts | Shift types, daily roster assignment |
| Announcements | Company-wide posts, pinning, audience targeting |
| Admin Panel | User management, activity log, system info |

---

## 🎨 Tech Stack
- **Backend:** PHP 8.0+ (PDO, no framework)
- **Database:** MySQL 8.0+
- **Frontend:** Vanilla JS + CSS Variables (dark theme)
- **Charts:** Chart.js 4.4
- **Fonts:** DM Sans + Playfair Display (Google Fonts)

---

## 🔒 Default Login
```
Email:    admin@sbms.in
Password: @mahato@6287
```

> ⚠️ Change the default password immediately in Admin Panel → User Management after first login.
