# DholpurFresh: full documentation

Dairy management system of Bhole Baba Milk Food Industries (Dholpur) Pvt Ltd.

| If you want to | Read |
|---|---|
| Understand what the system does | Sections 1 to 4 |
| Use or connect to the API | Section 5, and Swagger UI at `/docs/api` |
| Understand the database | Section 6 (ER diagrams) |
| Run it on your computer | Section 8 |
| Put it on a server | Section 9 |
| Keep it running: updates, backups, logs, problems | Sections 10 to 13 |

Two reference files are generated from the code: [API-ENDPOINTS.md](API-ENDPOINTS.md) (all endpoints) and [DATABASE-TABLES.md](DATABASE-TABLES.md) (all columns). [openapi.json](openapi.json) is the API description for Postman and other tools.

---

## 1. Overview

DholpurFresh records the milk that village collection points (VLCs) deliver, the goods sold to them, and the equipment lent to them. It also manages the people involved.

**Main features**

- **People:** Admins, Sub Admins, supervisors and vendors, added one by one or imported from CSV or Excel.
- **Milk reports:** upload the MCC Milk Register or add entries by hand, with edit history and totals.
- **Sales reports:** upload or add entries.
- **Assets:** 19 types of equipment, issued to a Sub Admin and then handed to VLCs. The system never lets more be handed out than was issued.
- **Fixed inventory:** items issued to a Sub Admin, and how many are used.
- **Milk van timetable:** one per Sub Admin, uploaded from Excel.
- **Master lists:** routes and zones.
- **Control:** permissions per role, enable/disable, delete and restore, maintenance mode, full history, system logs, queue and schedule pages.
- **Sign-in:** password, email code, passkey and two-factor authentication.

**Words used**

| Word | Meaning |
|---|---|
| VLC | Village milk collection point. One vendor runs one VLC |
| Vendor ID / VLC code | The same 6-digit code. It links a vendor to their reports |
| RT No | Route number |
| Zone | Area given to a Sub Admin |
| MCC Milk Register | The Excel file of daily milk collection |
| FAT / SNF | Fat and solids-not-fat percentages of the milk |
| OTP | The 6-digit sign-in code sent by email |

---

## 2. Who can do what

```mermaid
flowchart LR
  SA["Super Admin"] --> A["Admin"]
  A --> SB["Sub Admin<br/>at least one zone"]
  SB --> SP["Supervisor<br/>one or more routes"]
  SP --> V["Vendor<br/>one route, one VLC code"]
```

| Role | Signs in on | Can do by default |
|---|---|---|
| Super Admin | Website | Everything an Admin can, plus Admin accounts, role permissions, sign-in settings and system logs |
| Admin | Website | Manage all Sub Admins, supervisors, vendors, routes, zones, reports, assets and inventory; restore deleted records; maintenance mode; queue page |
| Sub Admin | Website | Manage their own supervisors, vendors, reports, assets, inventory use and timetable |
| Supervisor | Mobile app | See the vendors under them and those vendors' reports |
| Vendor | Mobile app | See their own profile, milk, sales and assets |

A Super Admin can change the permissions of each role on **Roles & Permissions**. Three permissions always stay with the Super Admin so that nobody gets locked out: managing Admins, role permissions and sign-in settings.

**Rules that always apply**

- A supervisor belongs to one Sub Admin. A vendor belongs to one Sub Admin and one supervisor, and that supervisor must have the vendor's route.
- A Sub Admin sees and changes only their own team and records.
- Records are never erased. Delete hides them, and an Admin can restore them.
- Something still in use cannot be deleted, such as a supervisor with vendors or a route with people on it.
- Disabled people cannot sign in. Disabled reports are hidden from supervisors and vendors and are not counted in totals.
- Vendors with no milk for 7 days are disabled automatically.

**Unique user ID.** Everyone has a 32-character ID that shows who they belong to:

| Role | How the ID is built |
|---|---|
| Super Admin, Admin, Sub Admin | `SA`, `AD` or `SB` + time of creation (12) + random (18) |
| Supervisor | `SP` + Sub Admin code (6) + time (12) + random (12) |
| Vendor | `VN` + Sub Admin code (6) + supervisor code (6) + time (12) + random (6) |

A person's code is the last 6 characters of their own ID. `000000` means no supervisor has been chosen yet.

---

## 3. How it is built

```mermaid
flowchart LR
  B["Website<br/>React"] -->|"JSON + token"| N["Nginx or Apache<br/>HTTPS"]
  M["Mobile app<br/>Vendor, Supervisor"] -->|"JSON + token"| N
  N --> L["Laravel API<br/>PHP-FPM"]
  L --> D[("MySQL")]
  L --> F["Files<br/>uploads, logs"]
  L --> E["Email server<br/>SMTP"]
  C["Cron<br/>every minute"] --> S["Laravel scheduler"]
  S --> D
```

| Part | Technology |
|---|---|
| Backend | PHP 8.4.1 or newer, Laravel 13, Sanctum (tokens), Spatie Permission (roles) |
| Database | MySQL 8 |
| Website | React 19, React Router 7, TypeScript, Vite 6, Skote theme (Bootstrap 5) |
| Excel | PhpSpreadsheet |
| Sign-in security | spatie/laravel-passkeys, Google2FA |
| Tests | Pest |

Laravel serves both the API (`/api/...`) and the website (every other address).

**What happens to a request**

| Step | Check | If it fails |
|---|---|---|
| 1 | The request gets an ID (`X-Request-Id`) and is logged | |
| 2 | Is the token valid? | 401 |
| 3 | Is the account active? | 403 |
| 4 | Does the role have the permission? | 403 |
| 5 | Is the input valid? | 400 |
| 6 | Does the record belong to this person? | 404 |
| 7 | The service applies the business rules and saves to the database | 400 or 409 |
| 8 | The answer is sent as JSON, and the change is written to the history | |

**Folders**

| Folder | Contents |
|---|---|
| `app/Http/Controllers/Api` | API endpoints by role |
| `app/Http/Requests` | Input rules |
| `app/Services` | Business rules: imports, stock, users, sign-in |
| `app/Policies` | Who may touch which record |
| `app/Support/Permissions.php` | List of permissions and the defaults per role |
| `app/OpenApi`, `resources/api-docs` | API documentation |
| `database/migrations`, `database/seeders` | Tables and starting data |
| `resources/js` | Website |
| `routes/api.php`, `routes/console.php` | Endpoints, scheduled tasks |
| `storage/app/private/uploads` | Uploaded Excel files |
| `storage/logs` | Logs by year, month and date |
| `tests/Feature` | Tests |

---

## 4. Main processes

### 4.1 Sign-in on the website

```mermaid
sequenceDiagram
  actor U as User
  participant W as Website
  participant A as API
  participant E as Email
  alt Password
    W->>A: signin-password (email, password, role)
  else Email code
    W->>A: signin (email, role)
    A->>E: 6-digit code, valid 10 minutes
    U->>W: types the code
    W->>A: verify-account (email, role, otp)
  end
  alt Two-factor is on
    A-->>W: challengeToken
    U->>W: code from the authenticator app
    W->>A: two-factor-challenge
  end
  A-->>W: token (30 days) and user
```

A passkey signs in directly and needs no second step. The mobile app always uses a code: Vendors and Supervisors enter the fixed code `OTP_FIXED_CODE` and are not emailed.

Protection: a new code can be asked for after 60 seconds, 5 codes lock sending for 15 minutes, and 5 wrong tries cancel a code. Sign-in calls are also limited per email and per IP address.

### 4.2 Milk report upload

```mermaid
flowchart TD
  U["Sub Admin uploads the<br/>MCC Milk Register"] --> H{"Header on row 6?<br/>Valid rows?"}
  H -- no --> X["Refused, with the reason"]
  H -- yes --> F{"Any date in the future?"}
  F -- yes --> X
  F -- no --> D{"This date and shift<br/>already uploaded?"}
  D -- yes --> X
  D -- no --> S["All rows saved together,<br/>file kept"]
  S --> T["Counted in dashboards; seen by<br/>the supervisor and the vendor"]
```

### 4.3 Assets

```mermaid
flowchart LR
  A["Admin issues<br/>10 batteries"] --> I["Sub Admin hands 4<br/>to VLC 290626"]
  I --> J["Issued 10, used 4:<br/>6 left"]
  J --> R["Handing out 7 more<br/>is refused"]
```

Deleting a VLC's asset record puts its assets back in stock. The Admin cannot lower the issued number below what is used.

### 4.4 Excel and CSV files

| File | Header row | Columns |
|---|---|---|
| Milk register | Row 6 | Doc Date, Shift, Vlc Uploader Code, VLC Name, Milk Weight(LTR), FAT(%), SNF(%) |
| Sales report | Row 5 | Document_date, VLC Uploader Code, Item Code, Item Name, Quantity |
| VLC assets | Row 1 | VLC Code, RT No, VLC Name, one column per asset type, Remark |
| Fixed inventory | First suitable row | Item Name, Quantity |
| Milk van timetable | Row with RT NO | RT NO is required, other columns are free |
| Import Admins | First row with text | Name, Email, Phone Number; optional Nick Name, Address Line, City, State, Pincode |
| Import Sub Admins | First row with text | Name, Nick Name, Email, Phone Number, Zones, Address Line, City, State, Pincode |
| Import supervisors | First row with text | Supervisor ID, Name, Email, Phone Number, Routes, Address Line, City, State, Pincode |
| Import vendors | First row with text | Vendor ID, Name, Email, Phone Number, Supervisor ID, Route, Address Line, City, State, Pincode |

Separate several zones or routes with commas. Files can be up to 10 MB. Imports of people take up to 1,000 rows and can be CSV; the other files must be Excel. The import pages offer a template to download.

In an import of people, good rows are saved and bad rows are listed with the reason. In an asset upload, one bad row rejects the whole file.

---

## 5. API

### 5.1 Swagger UI

Open **`/docs/api`** on the site, for example `http://localhost:8000/docs/api`. It lists all 169 endpoints with their fields, permissions, error codes and real example answers, and it can call them.

1. Open **Sign-in: website**, then `POST /api/auth/signin-password`, then **Try it out**.
2. Enter your email, password and role (`Admin` or `SubAdmin`), then press **Execute**. The token is filled in for the other calls.
3. Try any other endpoint. **The calls change real data** on that server.

| Where | Who can open it |
|---|---|
| Your computer (`APP_ENV=local`) | Anyone who can reach the site |
| Server, default settings | Nobody (404) |
| Server with `API_DOCS_ENABLED=true` and `API_DOCS_PASSWORD` set | Anyone with that user name and password |

**Postman:** choose *Import* and select `docs/openapi.json`, then set the base address and a Bearer token.

### 5.2 Rules for every call

- Send `Accept: application/json` and, after sign-in, `Authorization: Bearer <token>`.
- The success and error texts are in `message`. Invalid input returns **400** with `errors` per field.
- Dates are `YYYY-MM-DD`. Times are ISO 8601 in UTC. Every record has a numeric `_id`.
- Some names look unusual on purpose, because older clients use them. For example, `GET /api/admin/get-all-supervisors` returns the list as `vendors`.

```bash
curl -X POST https://example.com/api/auth/signin-password \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"admin@example.com","password":"Secret123","role":"Admin"}'

curl "https://example.com/api/sub-admin/get-uploaded-milk-report?page=1&limit=10" \
  -H "Accept: application/json" -H "Authorization: Bearer TOKEN" -H "X-Sub-Admin-Id: 5"
```

An Admin uses the `/api/sub-admin/...` endpoints for a Sub Admin by sending `X-Sub-Admin-Id`. Without it, lists show every Sub Admin.

| Code | Meaning |
|---|---|
| 200, 201 | Done, created |
| 400 | Invalid input, or a business rule was broken |
| 401 | Not signed in, the token has expired, or the password or code is wrong |
| 403 | Missing permission, or the account is disabled |
| 404 | Not found, or it belongs to someone else |
| 409 | Conflict: already exists, or still in use |
| 423 | Maintenance mode |
| 429 | Too many requests |
| 500 | Server error. Search the logs for the `X-Request-Id` of the answer |

| Limit | Applies to |
|---|---|
| 5 a minute per email, 20 per IP address | Password, code, two-factor and reset calls |
| 20 a minute per IP address | Passkey sign-in |
| 10 a minute per user | Security settings and password change |
| 240 a minute per user | All other calls |

### 5.3 Keeping the API documentation up to date

Paths, fields, permissions and limits are read from the code. After adding an endpoint:

1. Describe it in `resources/api-docs/operations.php`. A test fails until you do.
2. Call it in `tests/Feature/ApiExamplesTest.php`, then run `UPDATE_API_EXAMPLES=1 php artisan test --filter=ApiExamplesTest` to save a real example.
3. Run `php artisan docs:generate` to update the files in `docs/`.

---

## 6. Database

There are 24 tables for the business data and 14 from Laravel and its packages. [DATABASE-TABLES.md](DATABASE-TABLES.md) lists every column.

How to read the diagrams: `||--o{` means one to many, and `||--o|` means one to at most one. A dotted line is a link by value (a code or a route name) without a foreign key.

### 6.1 ER diagram: all tables

```mermaid
erDiagram
  direction LR
  users ||--o{ users : "onboarded_by, supervisor_user_id"
  users ||--o{ supervisor_routes : "covers"
  users ||--o{ sub_admin_zone : "works in"
  zones ||--o{ sub_admin_zone : ""
  routes ||..o{ supervisor_routes : "route"
  routes ||..o{ users : "vendor route"
  users ||--o{ passkeys : ""
  users ||--o{ histories : "did"
  users ||--o{ milk_reports : "uploaded"
  milk_reports ||--o{ milk_report_histories : ""
  users ||--o{ sales_reports : "uploaded"
  sales_reports ||--o{ sales_report_histories : ""
  users ||--o| issued_assets : "receives"
  issued_assets ||--o{ issued_asset_histories : ""
  users ||--o| used_assets : "has used"
  used_assets ||--o{ used_asset_histories : ""
  users ||--o{ assets_reports : "uploaded"
  assets_reports ||--o{ assets_report_histories : ""
  users ||--o| fixed_inventories : "has"
  fixed_inventories ||--o{ fixed_inventory_items : ""
  fixed_inventory_items ||--o{ fixed_inventory_item_histories : ""
  users ||--o| milk_van_timetables : "has"
  milk_van_timetables ||--o{ milk_van_timetable_rows : ""
```

`login_settings` and `maintenance_settings` hold one row of settings each and have no links.

### 6.2 People, routes and zones

```mermaid
erDiagram
  users {
    bigint id PK
    char32 unique_id UK "public ID"
    string name
    string email UK
    string phone_no
    string role "SuperAdmin, Admin, SubAdmin, Supervisor, Vendor"
    string vendor_id UK "VLC code, vendors only"
    string supervisor_id UK "supervisors only"
    string route "vendors only"
    bigint onboarded_by FK "owning Sub Admin"
    bigint supervisor_user_id FK "vendor's supervisor"
    string password "bcrypt"
    text two_factor_secret "encrypted"
    bool disabled
    bool deleted
    timestamp last_login_at
  }
  zones {
    bigint id PK
    string name UK
    bool disabled
    timestamp deleted_at
  }
  sub_admin_zone {
    bigint user_id PK,FK
    bigint zone_id PK,FK
  }
  routes {
    bigint id PK
    string route UK
    bool disabled
    timestamp deleted_at
  }
  supervisor_routes {
    bigint id PK
    bigint user_id FK
    string route
    int position
  }
  passkeys {
    bigint id PK
    bigint authenticatable_id FK
    text name
    text credential_id
    timestamp last_used_at
  }
  histories {
    bigint id PK
    bigint actor_id FK
    string action_type "CREATE, UPDATE, DELETE, LOGIN"
    string target_type
    string target_id
    json before
    json after
    text message
    bigint sub_admin_id FK
  }
  users ||--o{ users : "onboarded_by"
  users ||--o{ users : "supervisor_user_id"
  users ||--o{ sub_admin_zone : ""
  zones ||--o{ sub_admin_zone : ""
  users ||--o{ supervisor_routes : ""
  routes ||..o{ supervisor_routes : "route"
  routes ||..o{ users : "route"
  users ||--o{ passkeys : ""
  users ||--o{ histories : "actor"
```

### 6.3 Milk and sales reports

```mermaid
erDiagram
  users {
    bigint id PK
    string vendor_id UK "VLC code"
  }
  milk_reports {
    bigint id PK
    bigint uploaded_by FK
    date doc_date
    string shift "Morning, Evening"
    string vlc_uploader_code
    string vlc_name
    decimal milk_weight_ltr
    decimal fat_percentage
    decimal snf_percentage
    bool edited
    bool disabled
    timestamp deleted_at
  }
  milk_report_histories {
    bigint id PK
    bigint milk_report_id FK
    timestamp edited_on
  }
  sales_reports {
    bigint id PK
    bigint uploaded_by FK
    date doc_date
    string vlc_uploader_code
    string item_code
    string item_name
    decimal quantity
    bool edited
    bool disabled
    timestamp deleted_at
  }
  sales_report_histories {
    bigint id PK
    bigint sales_report_id FK
    timestamp edited_on
  }
  users ||--o{ milk_reports : "uploaded_by"
  users ||--o{ sales_reports : "uploaded_by"
  users ||..o{ milk_reports : "vendor_id = vlc_uploader_code"
  users ||..o{ sales_reports : "vendor_id = vlc_uploader_code"
  milk_reports ||--o{ milk_report_histories : "old values"
  sales_reports ||--o{ sales_report_histories : "old values"
```

### 6.4 Assets

The 19 asset types are columns, shown here as `eko_dps ... thermal_printer`.

```mermaid
erDiagram
  users {
    bigint id PK
    string vendor_id UK
  }
  issued_assets {
    bigint id PK
    bigint sub_admin_id FK,UK
    bigint uploaded_by FK "Admin"
    int eko_dps "and 18 more types"
    bool disabled
    timestamp deleted_at
  }
  used_assets {
    bigint id PK
    bigint sub_admin_id FK,UK
    int eko_dps "and 18 more types"
  }
  assets_reports {
    bigint id PK
    bigint uploaded_by FK "Sub Admin"
    string vlc_code UK "with rt_no"
    string rt_no UK "with vlc_code"
    string vlc_name
    int eko_dps "and 18 more types"
    text remark
    bool disabled
    timestamp deleted_at
  }
  issued_asset_histories {
    bigint id PK
    bigint issued_asset_id FK
    timestamp changed_on
  }
  used_asset_histories {
    bigint id PK
    bigint used_asset_id FK
    timestamp changed_on
  }
  assets_report_histories {
    bigint id PK
    bigint assets_report_id FK
    timestamp changed_on
  }
  users ||--o| issued_assets : "stock of a Sub Admin"
  users ||--o| used_assets : "total handed out"
  users ||--o{ assets_reports : "per VLC"
  users ||..o{ assets_reports : "vendor_id = vlc_code"
  issued_assets ||--o{ issued_asset_histories : ""
  used_assets ||--o{ used_asset_histories : ""
  assets_reports ||--o{ assets_report_histories : ""
```

### 6.5 Fixed inventory and milk van timetable

```mermaid
erDiagram
  users {
    bigint id PK
  }
  fixed_inventories {
    bigint id PK
    bigint sub_admin_id FK,UK
    string uploaded_file_name
    json catalog "item names"
    json uploaded_rows
  }
  fixed_inventory_items {
    bigint id PK
    bigint fixed_inventory_id FK
    string item_name
    int issued_quantity
    int used_quantity
    bool disabled
    timestamp deleted_at
  }
  fixed_inventory_item_histories {
    bigint id PK
    bigint fixed_inventory_item_id FK
    enum action "ISSUED, UPDATED, USED, DELETED"
    int quantity
    bigint changed_by FK
    string note
  }
  milk_van_timetables {
    bigint id PK
    bigint sub_admin_id FK,UK
    string original_file_name
    json columns
  }
  milk_van_timetable_rows {
    bigint id PK
    bigint milk_van_timetable_id FK
    string route_number
    int position
    json data "cells of the row"
    bool disabled
    timestamp deleted_at
  }
  users ||--o| fixed_inventories : ""
  fixed_inventories ||--o{ fixed_inventory_items : ""
  fixed_inventory_items ||--o{ fixed_inventory_item_histories : ""
  users ||--o| milk_van_timetables : ""
  milk_van_timetables ||--o{ milk_van_timetable_rows : ""
```

---

## 7. Settings (`.env`)

`.env` holds passwords. Never commit it or send it to anyone. `.env.example` lists every setting the project uses.

| Setting | On the server | Meaning |
|---|---|---|
| `APP_ENV` | `production` | `local` opens the API documentation and allows demo accounts |
| `APP_DEBUG` | `false` | `true` would show code and settings to visitors |
| `APP_KEY` | generated once | Encrypts two-factor secrets. Back it up; if it changes, two-factor stops working for everyone |
| `APP_URL` | `https://your-domain` | Must match the address in the browser (passkeys depend on it) |
| `APP_TIMEZONE` | `Asia/Kolkata` | Time zone of dates and scheduled tasks |
| `DB_*` | your database | MySQL connection |
| `MAIL_*` | your email provider | Without working email nobody can use a sign-in code |
| `SUPER_ADMIN_EMAIL`, `_NAME`, `_PHONE` | first Super Admin | Used by `migrate --seed` |
| `SANCTUM_EXPIRATION` | `43200` | Token lifetime in minutes (30 days) |
| `OTP_MAIL_CONNECTION` | `deferred` | `database` sends code emails through the queue worker |
| `OTP_FIXED_CODE` | empty | Fixed sign-in code for Vendors and Supervisors in every environment (no email sent; empty = random emailed code), and for demo accounts in `local` |
| `VENDOR_INACTIVE_DAYS` | `7` | Days without milk before a vendor is disabled |
| `UPLOAD_MAX_KB`, `USER_IMPORT_MAX_ROWS` | `10240`, `1000` | Upload limits |
| `LOG_STACK`, `LOG_KEEP_DAYS` | `dated`, `10` | Logs per day, and how many days to keep |
| `API_DOCS_ENABLED`, `_USER`, `_PASSWORD` | off | Opens Swagger UI behind a password |

After changing `.env` on the server, run `sudo -u www-data php artisan optimize`. Until then the old values are used.

---

## 8. Run it on your computer

You need PHP 8.4.1 or newer, Composer 2, MySQL 8 and Node.js 22.

```bash
git clone <repository address> dholpurfresh
cd dholpurfresh
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create the database and fill in `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in `.env`:

```sql
CREATE DATABASE dholpurfresh CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Set `OTP_FIXED_CODE=123456` in `.env` (this also becomes the code for every Supervisor and Vendor), then:

```bash
php artisan migrate --seed
php artisan db:seed --class=DemoUsersSeeder   # one demo account per role
npm run build
php artisan serve
```

Open `http://localhost:8000` and sign in with an email code. The code is `123456`:

| Role | Email |
|---|---|
| Super Admin | superadmin@dholpurfresh.test |
| Admin | admin@dholpurfresh.test |
| Sub Admin | subadmin@dholpurfresh.test |
| Supervisor, Vendor (API only) | supervisor@dholpurfresh.test, vendor@dholpurfresh.test |

While changing the website, keep `npm run dev` running instead of building each time. For the scheduled tasks, keep `php artisan schedule:work` running.

---

## 9. Put it on a server

These steps are for **Ubuntu 24.04** with Nginx. Section 9.10 has the Apache version. Replace `example.com` with your domain everywhere.

### 9.1 What you need

- A server with 2 GB of memory or more, 20 GB of disk, and an account with `sudo`.
- A domain whose DNS A record points to the server.
- SMTP details from an email provider.

### 9.2 Install the software

Ubuntu 24.04 comes with PHP 8.3, which is too old, so PHP 8.4 comes from the widely used Ondřej Surý repository.

```bash
sudo apt update && sudo apt upgrade -y
sudo add-apt-repository ppa:ondrej/php -y && sudo apt update
sudo apt install -y nginx mysql-server git unzip curl \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-gd php8.4-bcmath php8.4-intl

# Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Node.js 22, used to build the website
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs

sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
```

### 9.3 Create the database

```bash
sudo mysql_secure_installation
sudo mysql
```

```sql
CREATE DATABASE dholpurfresh CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'dholpur'@'localhost' IDENTIFIED BY 'a-long-random-password';
GRANT ALL PRIVILEGES ON dholpurfresh.* TO 'dholpur'@'localhost';
EXIT;
```

### 9.4 Get the code

```bash
sudo mkdir -p /var/www/dholpurfresh
sudo chown $USER:www-data /var/www/dholpurfresh
git clone <repository address> /var/www/dholpurfresh
cd /var/www/dholpurfresh
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

### 9.5 Settings

```bash
cp .env.example .env
php artisan key:generate
nano .env
```

Change at least these:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://example.com
LOG_LEVEL=info

DB_DATABASE=dholpurfresh
DB_USERNAME=dholpur
DB_PASSWORD=a-long-random-password

MAIL_MAILER=smtp
MAIL_HOST=smtp.your-provider.com
MAIL_PORT=587
MAIL_USERNAME=your-user
MAIL_PASSWORD=your-password
MAIL_FROM_ADDRESS="no-reply@example.com"

SUPER_ADMIN_EMAIL=owner@example.com
SUPER_ADMIN_NAME="Owner Name"
SUPER_ADMIN_PHONE=9876543210

OTP_FIXED_CODE=
```

Port 465 also needs `MAIL_SCHEME=smtps`. Then protect the file:

```bash
sudo chown $USER:www-data .env && chmod 640 .env
```

### 9.6 File permissions

The website runs as the user `www-data`, which must be able to write to two folders. Add yourself to its group, then sign out of the server and in again:

```bash
sudo usermod -aG www-data $USER
```

```bash
cd /var/www/dholpurfresh
sudo chown -R $USER:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 2775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
```

**From here on, run `php artisan` as `www-data`**, as shown below. If another user creates the day's log folder, the website may not be able to write its logs.

### 9.7 Tables and starting data

```bash
sudo -u www-data php artisan migrate --seed --force
```

This creates the tables, roles, permissions, the 45 routes and the first Super Admin. To load the organisation's real accounts as well, run these **in this order**. Accounts that already exist are skipped.

```bash
sudo -u www-data php artisan db:seed --class=AdminUsersSeeder --force
sudo -u www-data php artisan db:seed --class=SubAdminUsersSeeder --force
sudo -u www-data php artisan db:seed --class=SupervisorUsersSeeder --force
sudo -u www-data php artisan db:seed --class=VendorUsersSeeder --force
```

Then build the settings cache:

```bash
sudo -u www-data php artisan optimize
```

`DemoUsersSeeder` refuses to run on a server.

Finally, allow uploads of 10 MB and give large Excel files enough memory:

```bash
sudo tee /etc/php/8.4/fpm/conf.d/99-dholpurfresh.ini >/dev/null <<'INI'
upload_max_filesize = 12M
post_max_size = 13M
memory_limit = 512M
max_execution_time = 120
INI
sudo systemctl restart php8.4-fpm
```

### 9.8 Nginx and HTTPS

Create `/etc/nginx/sites-available/dholpurfresh`:

```nginx
server {
    listen 80;
    server_name example.com;
    root /var/www/dholpurfresh/public;   # always the public folder
    index index.php;

    client_max_body_size 13M;
    server_tokens off;
    add_header X-Content-Type-Options nosniff always;
    add_header X-Frame-Options SAMEORIGIN always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location /build/ {
        expires 1y;
        access_log off;
    }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 120;
    }

    location ~ \.php$ { return 404; }
    location ~ /\.(?!well-known) { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/dholpurfresh /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx

# Free HTTPS certificate, renewed automatically
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d example.com --redirect
```

HTTPS is required: passkeys do not work without it, and tokens would be readable on the network.

### 9.9 Scheduled tasks and queue

The scheduler disables inactive vendors (01:00) and deletes old logs (00:30). Add it to the web user's cron:

```bash
sudo crontab -u www-data -e
```

```cron
* * * * * cd /var/www/dholpurfresh && php artisan schedule:run >> /dev/null 2>&1
```

**Queue worker.** Not needed with the default settings. If you set `OTP_MAIL_CONNECTION=database`, code emails wait for a worker, so install one with `sudo apt install supervisor` and create `/etc/supervisor/conf.d/dholpurfresh.conf`:

```ini
[program:dholpurfresh-worker]
command=php /var/www/dholpurfresh/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=60
redirect_stderr=true
stdout_logfile=/var/log/dholpurfresh-worker.log
```

```bash
sudo supervisorctl reread && sudo supervisorctl update
```

### 9.10 Apache instead of Nginx

```bash
sudo apt install -y apache2
sudo a2enmod rewrite proxy_fcgi setenvif ssl headers
sudo a2enconf php8.4-fpm
```

`/etc/apache2/sites-available/dholpurfresh.conf`:

```apache
<VirtualHost *:80>
    ServerName example.com
    DocumentRoot /var/www/dholpurfresh/public
    <Directory /var/www/dholpurfresh/public>
        AllowOverride All
        Require all granted
        Options -Indexes +FollowSymLinks
    </Directory>
</VirtualHost>
```

```bash
sudo a2ensite dholpurfresh && sudo a2dissite 000-default
sudo apache2ctl configtest && sudo systemctl reload apache2
sudo apt install -y certbot python3-certbot-apache
sudo certbot --apache -d example.com --redirect
```

Do not put the project inside a folder that is already public, such as `/var/www/html`, unless the site's root is the project's `public` folder. Otherwise `.env` and the Excel files can be downloaded.

### 9.11 Check that it works

| Check | Expected |
|---|---|
| `https://example.com/up` | A green "Application up" page |
| `https://example.com/api` | `{"message":"DholpurFresh API"}` |
| Sign in at `/admin/signin` with an email code | The email arrives and the dashboard opens |
| Upload a sample milk report | Rows appear in the list |
| **Queue & Schedule** page | The scheduler shows as running, within a minute or two of adding cron |
| `curl -s https://example.com/.env` | No passwords. Nginx answers 403 |
| `curl -I http://example.com` | Redirects to `https://` |

Then set a password and turn on two-factor authentication in **My Profile → Security**.

---

## 10. Updates and backups

### Update to a new version

Back up first, then:

```bash
cd /var/www/dholpurfresh
umask 002
sudo -u www-data php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize
sudo -u www-data php artisan queue:restart
sudo systemctl reload php8.4-fpm
sudo -u www-data php artisan up
```

To go back, check out the previous version with `git checkout <version>` and repeat the steps without `migrate`. If the update changed tables, restore the database backup as well.

### Daily backup

Three things must be saved: the database, the uploaded files and `.env`. Put the database login in `~/.my.cnf` (`chmod 600`) so that no password is in the script:

```ini
[client]
user=dholpur
password=a-long-random-password
```

`/usr/local/bin/dholpurfresh-backup`:

```bash
#!/bin/bash
set -euo pipefail
umask 077
DIR=/var/backups/dholpurfresh; DAY=$(date +%F); APP=/var/www/dholpurfresh
mkdir -p "$DIR"
mysqldump --single-transaction --no-tablespaces dholpurfresh | gzip > "$DIR/db-$DAY.sql.gz"
tar czf "$DIR/files-$DAY.tar.gz" -C "$APP" storage/app/private .env
find "$DIR" -type f -mtime +14 -delete
```

```bash
sudo chmod 700 /usr/local/bin/dholpurfresh-backup
sudo crontab -e     # 30 2 * * * /usr/local/bin/dholpurfresh-backup
```

The script runs as root, so `.my.cnf` belongs in `/root`. Copy the backups to another machine, and test a restore now and then:

```bash
gunzip < db-2026-12-20.sql.gz | mysql dholpurfresh
tar xzf files-2026-12-20.tar.gz -C /var/www/dholpurfresh
```

---

## 11. Daily operation

**Logs** are in `storage/logs/{year}/{month}/{date}/`, one file per feature, such as `milk-reports.log`. Super Admins can read them on **System Logs**. They are deleted after 10 days.

| File | Contents |
|---|---|
| `errors.log` | Program errors with details |
| `mail.log`, `jobs.log`, `console.log` | Emails written to the log, background jobs, commands |
| `slow.log` | Requests over 2 seconds and queries over half a second |

To follow one request, search for its ID: `grep -r <X-Request-Id> storage/logs/2026/12/2026-12-20`.

On a server, put `sudo -u www-data` in front of these commands.

| Command | What it does |
|---|---|
| `php artisan vendors:disable-inactive` | Disables vendors with no recent milk |
| `php artisan vendors:enable-all` | Enables every disabled vendor. Add `--force` to skip the question |
| `php artisan logs:prune` | Deletes old logs |
| `php artisan permissions:reset --force` | Puts all role permissions back to the defaults |
| `php artisan docs:generate` | Updates the generated files in `docs/` |
| `php artisan mongo:import` | Copies data from the old MongoDB system |
| `php artisan schedule:list` | Shows the scheduled tasks |
| `php artisan optimize` / `optimize:clear` | Builds / clears the settings cache |

**Maintenance mode** has two kinds. The switch in the Admin area stops Sub Admins only. `php artisan down` closes the whole site.

---

## 12. Security

Built in:

- Passwords and codes are stored hashed, two-factor secrets encrypted, and API tokens hashed.
- Every API call checks the token, the account, the permission and the owner of the record.
- Sign-in attempts are limited. Passwords, codes and tokens are hidden in the logs.
- Uploaded files are stored outside the public folder.
- Every change is written to the history with the person who made it.

Check before going live:

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `OTP_FIXED_CODE` set only if Vendors/Supervisors should use a fixed code (empty = emailed codes)
- [ ] The web root is the `public` folder, and HTTPS is on
- [ ] The database user can reach only this database, and MySQL is not open to the internet
- [ ] **The code repository is private.** The seeders, `vendors.csv`, `dholpur-vendor/`, `subadmin.xlsx` and `supervisor.xlsx` contain names, emails and phone numbers of real people
- [ ] Super Admins use two-factor authentication or a passkey
- [ ] Swagger UI is off, or has a strong password
- [ ] Backups run and are copied elsewhere
- [ ] Security updates are on: `sudo apt install unattended-upgrades`

If the site is behind a load balancer or a service such as Cloudflare, set Laravel's trusted proxies in `bootstrap/app.php`. Otherwise every visitor seems to have the same IP address and they share the sign-in limits.

---

## 13. Problems and solutions

| Problem | What to do |
|---|---|
| Composer says your PHP version does not satisfy the requirement | Use PHP 8.4.1 or newer for both the command line and the website (`php -v`) |
| Error 500 on every page | Read `errors.log` for today. Often `storage` is not writable (9.6) or `APP_KEY` is empty |
| Only the first page works, others give 404 | Nginx: check `try_files`. Apache: turn on `rewrite` and `AllowOverride All` |
| Blank page, or "Vite manifest not found" | Run `npm run build` |
| A change in `.env` has no effect | Run `php artisan optimize` |
| Code emails do not arrive | Check that `MAIL_MAILER=smtp`, then `mail.log` and `errors.log`, then the spam folder. With `OTP_MAIL_CONNECTION=database` the queue worker must run |
| Always signed out (401) with Apache | The `Authorization` header is lost. Keep `public/.htaccess` and `AllowOverride All` |
| Passkeys do not work | Use HTTPS, and open the site at exactly the address in `APP_URL`. On your computer use `localhost`, not `127.0.0.1` |
| Upload fails with 413 | Raise `client_max_body_size`, `upload_max_filesize` and `post_max_size` |
| Sub Admins see a maintenance page | Turn maintenance mode off in the Admin area |
| Vendors were disabled | They had no milk for 7 days. Upload the milk reports, then enable them |
| "Too many requests" | Wait one minute, or 15 minutes after asking for 5 codes |
| The scheduler shows as not running | Check the cron line (9.9) |
| `/docs/api` gives 404 on the server | Set `API_DOCS_ENABLED=true` and `API_DOCS_PASSWORD`, then run `php artisan optimize` |

---

## 14. For developers

```bash
php artisan test --parallel --processes=4   # needs the MySQL database dhoolpurfresh_test
npx tsc -b                                  # type check
npm run lint
vendor/bin/pint                             # PHP formatting
```

The tests use the login from `.env` and the database named in `phpunit.xml`. They empty that database, so never use it for real data.

**Add an endpoint**

1. Write a FormRequest (input), a service (rules), a controller and a resource (output).
2. Add the route in `routes/api.php` with a `permission:`. New permissions go in `app/Support/Permissions.php`, followed by a migration that grants them.
3. Check who owns the record with a policy or a query scope.
4. Add its log file name in `app/Logging/LogModules.php` if it is a new area.
5. Describe it for Swagger (5.3) and write a test.
6. Add the page in `App.tsx` and `skote/menus.ts`.

Keep existing paths and field names: the website and the mobile app depend on them. `CLAUDE.md` in the project root has the detailed rules.
