# Installation Guide (XAMPP on Windows / macOS / Linux)

## Requirements
- **XAMPP 8.0 or newer** (PHP 8.0+ and MariaDB/MySQL). Download it from apachefriends.org.
- A modern browser: Chrome, Edge, Firefox or Safari.
- About 20 MB of free disk space.

## Step 1 — Install and start XAMPP
1. Install XAMPP (the default location is `C:\xampp`).
2. Open the **XAMPP Control Panel** and click **Start** next to **Apache** and **MySQL**. Both should turn green.

## Step 2 — Copy the project
1. Extract the zip.
2. Copy the `cms` folder into `C:\xampp\htdocs\`, so you end up with `C:\xampp\htdocs\cms\index.php`.
   - On macOS the location is `/Applications/XAMPP/htdocs/cms`; on Linux it's `/opt/lampp/htdocs/cms`.
   - You can rename the folder. The application detects its own URL automatically.

## Step 3 — Create the database
**Option A — phpMyAdmin (recommended)**
1. Open **http://localhost/phpmyadmin**.
2. Click **Import** in the top menu.
3. Choose `C:\xampp\htdocs\cms\database\database.sql` and click **Import** (or **Go**).
4. A database called **`cms_lms`** appears with 29 tables. The script creates the database itself, so you don't need to create it first.

**Option B — command line**
```
C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\cms\database\database.sql
```

> Re-importing `database.sql` at any time resets the demo data. All demo dates are relative to the import time.

## Step 4 — Check the configuration
Open `cms/config/config.php`. The defaults match a fresh XAMPP install:
```php
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'cms_lms');
define('DB_USER', 'root');
define('DB_PASS', '');        // set this if you gave MySQL root a password
```

## Step 5 — Open the application
Go to **http://localhost/cms** and sign in with a demo account (the login page has one-click buttons):

| Role | Email | Password |
|---|---|---|
| Admin | admin@cms.test | Admin@123 |
| Instructor | instructor@cms.test | Instructor@123 |
| Student | student@cms.test | Student@123 |

## Optional — allow large video uploads
Edit `C:\xampp\php\php.ini`, set the values below, then restart Apache:
```
upload_max_filesize = 64M
post_max_size = 70M
max_execution_time = 120
```
(`.htaccess` already sets these where Apache's mod_php allows it.)

## Optional — production checklist
- Set `APP_ENV` to `'production'` in `config/config.php`. This hides error details and on-screen reset links.
- Give MySQL a strong password and update `DB_PASS`.
- Use HTTPS. Session cookies switch to `Secure` automatically.
- Configure SMTP so password-reset emails are delivered.
- Make sure `uploads/` is writable by the web server.

## Folder permissions (Linux / macOS)
```
chmod -R 775 uploads
chown -R daemon:daemon uploads     # XAMPP on Linux runs as "daemon"
```

## Common issues
| Symptom | Solution |
|---|---|
| Port 80 already in use (Skype, IIS) | XAMPP → Apache → Config → `httpd.conf`, change `Listen 80` to `Listen 8080`, then use http://localhost:8080/cms |
| MySQL won't start (port 3306 busy) | Stop the other MySQL service, or change the port in `my.ini` and `DB_PORT` |
| Blank page or error | Check `C:\xampp\apache\logs\error.log`. In development mode PHP errors are shown on screen |
| "Access forbidden" on `uploads/materials/...` | Intended: private files are only served through `download.php` after a permission check |
