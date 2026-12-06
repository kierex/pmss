# Web-Based Public Market Stall Management System (MSMS)

A comprehensive management system for Madridejos, Bantayan, Santa Fe public markets. Built with PHP, MySQL, and vanilla JavaScript.

## 🎯 Capstone Project Alignment

This system fully addresses all 6 proposed features from the capstone requirements:

| # | Capstone Feature | Implementation |
|---|------------------|----------------|
| 1 | **Stall Management** | `stalls.php` - Add/edit/delete stalls, track status (Occupied, Vacant, Reserved, Under Maintenance) |
| 2 | **Tenant Registration & Management** | `tenants.php`, `tenant-edit.php`, `tenant-view.php` - Complete tenant profiles, business info, rental history |
| 3 | **Rental Payment Monitoring** | `rental-bills.php`, `payments.php` - Monthly bill generation, payment recording, overdue tracking |
| 4 | **Reports, Dashboard & AI Chatbot** | `dashboard.php`, `reports.php`, `voice-assistant.php`, `search.php` - Real-time stats, PDF/CSV reports, AI assistant |
| 5 | **User Login & Administration** | `login.php`, `admin/users.php`, `admin/settings.php` - Secure auth, roles, permissions, audit logs |
| 6 | **AI Voice Command** | `voice-assistant.php`, `assets/js/voice.js`, `ajax/voice-query.php` - Speech recognition for system navigation |

## 🚀 Quick Start

### Prerequisites
- PHP 8.1+
- MySQL 8.0+ / MariaDB 10.5+
- Web server (Apache/Nginx) or PHP built-in server

### Installation

1. **Configure Database**
   ```bash
   cp config/config.php.example config/config.php
   # Edit config/config.php with your database credentials
   ```

2. **Create Database & Import Schema**
   ```sql
   CREATE DATABASE msms_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   mysql -u root -p msms_db < database/schema.sql
   ```

3. **Set Permissions**
   ```bash
   chmod 755 backups/
   chmod 644 config/config.php
   ```

4. **Start Server**
   ```bash
   # Option A: PHP built-in server (development)
   php -S localhost:8000
   
   # Option B: Apache/Nginx (production)
   # Point document root to project folder
   ```

5. **Access System**
   - Open `http://localhost:8000`
   - Default login: **superadmin** / **changeme123** (change immediately!)

## 📁 Project Structure

```
msms-fixed/
├── admin/                 # Super-admin only pages
│   ├── markets.php        # Market/Section management
│   ├── users.php          # User accounts & roles
│   ├── settings.php       # System configuration
│   ├── audit-logs.php     # Activity logs
│   └── backups.php        # Database backups
├── ajax/                  # AJAX endpoints
│   ├── logs-feed.php      # Live log streaming
│   └── voice-query.php    # AI voice command processor
├── assets/
│   ├── css/style.css      # Complete styling (responsive, mobile-first)
│   └── js/
│       ├── app.js         # Core UI (modals, tables, live feeds)
│       ├── assistant.js   # AI chatbot interface
│       └── voice.js       # Speech recognition handler
├── includes/              # Core libraries
│   ├── auth.php           # Authentication & authorization
│   ├── db.php             # PDO database connection
│   ├── functions.php      # Helpers, encryption, migrations
│   ├── crud.php           # Common CRUD operations
│   ├── csrf.php           # CSRF protection
│   ├── mailer.php         # Email (SMTP)
│   ├── recaptcha.php      # reCAPTCHA v3
│   ├── backup.php         # Automated Saturday backups
│   ├── header.php         # Shared header + navigation
│   ├── footer.php         # Shared footer + assistant
│   ├── assistant.php      # AI chatbot server-side
│   └── login-flow.php     # OTP/password login logic
├── database/
│   └── schema.sql         # Complete database schema
├── config/
│   └── config.php         # Configuration (edit for your environment)
├── backups/               # Auto-generated SQL backups
├── stalls.php             # Stall CRUD + status management
├── tenants.php            # Tenant registration & listing
├── tenant-edit.php        # Tenant profile editing
├── tenant-view.php        # Tenant detail view
├── assignments.php        # Stall-tenant assignments
├── rental-bills.php       # Bill generation & management
├── payments.php           # Payment recording & history
├── reports.php            # Reports & exports (CSV/PDF)
├── search.php             # Global search + AI queries
├── voice-assistant.php    # Voice command interface
├── dashboard.php          # Admin dashboard with charts
├── profile.php            # User profile & password
├── login.php              # Unified login entry
├── login-otp.php          # OTP verification
├── login-password.php     # Password entry
├── forgot-password.php    # Password reset request
├── reset-password.php     # Password reset form
├── verify-otp.php         # OTP verification
├── logout.php             # Secure logout
├── public-market.php      # Market selector (multi-market)
├── index.php              # Entry point (redirects to login/dashboard)
├── stall-view.php         # Stall detail view
├── tenant-edit.php        # Tenant editing
└── README.md              # This file
```

## 🔐 Security Features

- **Prepared Statements** - All queries use PDO prepared statements
- **CSRF Protection** - Every form includes CSRF token
- **Secure Sessions** - HttpOnly, Secure, SameSite=Strict cookies
- **Password Hashing** - Argon2id via `password_hash()`
- **Rate Limiting** - Login attempts tracked with lockout
- **2FA Support** - Email OTP for login verification
- **Role-Based Access** - Super Admin, Market Admin, Staff
- **Audit Logging** - All CRUD operations logged
- **Encryption** - Sensitive settings encrypted at rest
- **reCAPTCHA v3** - Bot protection on login

## 🎨 UI/UX Features

- **Mobile-First Responsive** - Works on phone, tablet, desktop
- **Modal System** - Unified `data-modal-open` / `data-modal-close` attributes
- **Live Feeds** - Real-time updates for logs, payments, occupancy
- **Keyboard Accessible** - Full keyboard navigation, focus management
- **Dark/Light Ready** - CSS custom properties for theming
- **Touch Friendly** - 44px minimum touch targets

## 🤖 AI Features

### Chatbot (`assistant.js` + `assistant.php`)
- Natural language queries for tenant/stall/payment data
- FAQ responses for rental requirements, fees, procedures
- Quick actions: "Show vacant stalls", "Overdue payments this month"

### Voice Commands (`voice.js` + `voice-query.php`)
- Speech recognition (Web Speech API)
- Commands: "Search tenant Juan", "Show vacant stalls", "Generate report"
- Text-to-speech responses
- Works in Chrome/Edge (HTTPS required for microphone)

## 📊 Reports Available

| Report | Description | Export |
|--------|-------------|--------|
| Stall Occupancy | All stalls with status & tenant | CSV, PDF |
| Tenant Directory | Complete tenant listings | CSV, PDF |
| Rental Collections | Payments by date range | CSV, PDF |
| Vacant Stalls | Available stalls for leasing | CSV, PDF |
| Overdue Payments | Tenants with unpaid bills | CSV, PDF |
| Market Summary | Per-market statistics | CSV, PDF |

## ⚙️ Configuration (config/config.php)

Key settings to customize:
```php
// Database
define('DB_HOST', 'localhost');
define('DB_NAME', 'msms_db');
define('DB_USER', 'your_user');
define('DB_PASS', 'your_password');

// Security
define('APP_KEY', 'your-32-char-base64-key'); // Generate: openssl rand -base64 32

// Email (for OTP)
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your@email.com');
define('SMTP_PASS', 'app-password');
define('MAIL_FROM', 'noreply@yourdomain.com');

// reCAPTCHA (optional)
define('RECAPTCHA_SITE_KEY', 'your-site-key');
define('RECAPTCHA_SECRET_KEY', 'your-secret-key');
```

## 🔄 Automated Backups

- Runs every **Saturday** automatically (super admin session required)
- Stores compressed SQL in `backups/`
- Retains last 8 weeks
- Manual backup via `admin/backups.php`

## 🐛 Troubleshooting

| Issue | Solution |
|-------|----------|
| "Database connection failed" | Check `config/config.php` credentials |
| Modals not opening | Ensure `assets/js/app.js` loads; check browser console |
| Voice not working | Requires HTTPS; allow microphone permission |
| OTP emails not sending | Verify SMTP settings in config |
| Permission denied on backups | `chmod 755 backups/` |

## 📝 License

Capstone Project - Madridejos Public Market Stall Management System

## 👥 Credits

Developed for the LGU of Madridejos, Bantayan Island, Cebu.