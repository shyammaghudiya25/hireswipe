# Hireswipe

Employers review candidates one card at a time, accept or reject them, post jobs and book interviews.
Built with PHP and MySQL. No Composer, npm or internet connection needed.

## Run it (Windows with XAMPP)

1. Unzip the `hireswipe` folder into `C:\xampp\htdocs\`.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Open http://localhost/phpmyadmin, click **Import**, choose `database/hireswipe.sql`, click **Import** (or **Go**).
   You do not need to create a database first.
4. Open http://localhost/hireswipe/check.php. Every line should say OK.
5. Click **Open Hireswipe** and sign in.

| Account | Email | Password |
|---|---|---|
| Employer | employer@example.com | Password@123 |
| Job seeker | employee@example.com | Password@123 |

Without Apache: start MySQL, do step 3, then double-click `start.bat`.
Mac or Linux: `mysql -u root < database/hireswipe.sql`, then `sh start.sh`.

If your MySQL user has a password, write it in `db.php`.

## You already have a Hireswipe database

1. Back it up (phpMyAdmin: **Export**).
2. Select it, then import `database/upgrade.sql`. It adds what is missing and keeps your data.
3. In `db.php`, set `$DB_NAME` to your database's name (it was `student1` before).
4. Copy your old `uploads` pictures into the new `uploads` folder.

## Files

| File | What it does |
|---|---|
| `db.php` | Settings. The only file you need to edit |
| `database/hireswipe.sql` | Complete database with demo data |
| `database/hireswipe_empty.sql` | Complete database without demo data |
| `database/upgrade.sql` | Updates an older database |
| `index.php`, `home.php` | Send each person to the right page |
| `login.php`, `signup.php`, `reset_password.php`, `logout.php` | Accounts |
| `employer_dashboard.php`, `decision.php` | Swipe candidates, save the decision |
| `jobs.php`, `interviews.php`, `profile.php` | Employer pages |
| `employee_dashboard.php` | Job seeker page |
| `lib.php`, `layout.php`, `ui.php`, `session.php`, `compat.php` | Shared code |
| `assets/` | Styles, scripts and font. Colours are at the top of `assets/app.css`; artwork colours are in `ui.php` and `assets/art.js` |
| `check.php` | Setup check. Opens only on the computer the site runs on |

## Tables

`users` (sign-in) has one `employers` or `employees` profile. `employer_decisions` stores accept / reject.
`job_posts` and `interviews` belong to an employer. `password_resets` holds one-hour reset links.

## Before you put it online

- Import `hireswipe_empty.sql`, not the demo file: the demo passwords are public.
- Create a MySQL user with a password for this database and put it in `db.php`.
- Set `$APP_URL` and `$MAIL_FROM` in `db.php`, and check that the server can send email (PHP `mail()`).
- Use HTTPS, and Apache with `.htaccess` enabled. On nginx, block `/database` and `/sessions` yourself.

## Problems

| You see | Do this |
|---|---|
| "Database not connected" | Open `check.php`; it names the cause |
| "Table 'users' already exists" on import | You already have the database. Use `upgrade.sql` |
| "The database is missing some tables" | Import `database/upgrade.sql` |
| Pictures do not save | Let the web server write to `uploads/profiles` and `uploads/logos` |
