# SMNHS QR Code Attendance

The SMNHS attendance website, built with Laravel 13 (PHP 8.3 or later). Administrators manage employees and events and view daily and monthly attendance and each employee's daily time record (DTR). Attendance is recorded by the [SMNHS Attendance Scanner](../qrsmnhs-scanner) app, which scans each employee's QR card.

## Running locally

You need Docker. This starts the website on PHP 8.4 with its own MySQL database:

```bash
docker compose up -d
```

The first start takes a few minutes while it installs PHP packages. Watch it with `docker compose logs -f app` until it prints `Website: http://localhost:8000`. It creates `.env` from `.env.example` if you don't have one and runs the migrations on every start.

Then create an administrator (next section) and sign in at http://localhost:8000.

To use the scanner app on a phone, enter your computer's network address as the server, for example `http://192.168.1.20:8000`. Port 8000 is open to your local network for this reason.

```bash
docker compose down      # stop (the database is kept)
docker compose down -v   # stop and delete the local database
```

## Creating an administrator

Only administrators can add employees, and registering needs an existing employee record. So a new database needs its first administrator created from the command line:

```bash
docker compose exec app php artisan admin:create
```

It asks for an email and a password. Without Docker, run `php artisan admin:create`. It creates an employee record with the position Administrator and a login with the Admin role. Afterwards, update the placeholder age, birthday and phone on the Employees page.

Other options:

| Option | Use |
|---|---|
| `--email=… --password=…` | Skip the questions |
| `--first=… --last=… --id=…` | Name and 7-digit employee ID for the new record |
| `--reset` | Set a new password for an email that already has a login (a forgotten admin password) |
| `--promote` | Make an existing employee an Administrator |

Other administrators can register themselves: add them as employees with the position **Administrator**, then they use **Register account** on the login page. Registering sends a confirmation link to the employee's email, and the account can't sign in until that link is opened. This stops someone registering an administrator's email before they do.

Signed-in administrators change their password under **Change password** in the menu. A forgotten password can be reset by email from the login page, or with `admin:create --reset`.

## Email

Registration and password resets send email. Locally `MAIL_MAILER=log` writes each email to `storage/logs/laravel.log` instead of sending it, so you can open the links from there. On a real server, set the `MAIL_*` settings to an SMTP account (`.env.example` has the Gmail values).

## Daily time record

**DTR** shows each employee's month: days present, half days, absences, minutes late and undertime, with a printable version for signing. It compares the scans against the office schedule, the workdays and the holidays in the settings below. Days before an employee's first scan aren't counted as absences.

## Tests

```bash
docker compose exec app php artisan test
```

The tests use their own in-memory SQLite database, never the database in `.env`. They also run on GitHub Actions for every push and pull request, along with `composer audit`.

## Configuration

Settings in `.env` beyond the standard Laravel ones:

| Setting | Meaning |
|---|---|
| `APP_TIMEZONE` | Defaults to `Asia/Manila`. Attendance dates and the AM/PM rules use it |
| `QR_SECRET` | Signs employee QR cards. Falls back to `APP_KEY`. **Changing it invalidates every printed card** |
| `CLOUDINARY_URL` | Where employee photos are uploaded. When empty, photos are saved in `public/uploads`, which is fine locally but is lost on Heroku |
| `ATTENDANCE_AM_IN`, `ATTENDANCE_AM_OUT`, `ATTENDANCE_PM_IN`, `ATTENDANCE_PM_OUT` | Office schedule for late and undertime. Default 08:00–12:00 and 13:00–17:00 |
| `ATTENDANCE_WORKDAYS` | Workdays as numbers, 1 = Monday. Default `1,2,3,4,5` |
| `ATTENDANCE_HOLIDAYS` | Comma-separated dates that aren't counted as absences, e.g. `2026-12-25,2026-12-30` |
| `ATTENDANCE_NOON`, `ATTENDANCE_PM_START`, `ATTENDANCE_DUPLICATE_MINUTES` | Scanner slot rules; see `config/attendance.php` |

## Scanner API

The scanner app uses the endpoints under `/api/scanner` (see `routes/api.php`). They're documented in the scanner app's README. QR cards are printed from **Employees → Print all QR cards**.

## Deploying

See [DEPLOY.md](DEPLOY.md).
