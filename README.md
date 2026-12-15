# SMNHS QR Code Attendance

The SMNHS attendance website, built with Laravel 13 (PHP 8.3 or later). Staff scan their QR card at the gate with the [SMNHS Attendance Scanner](../qrsmnhs-scanner) app. The site turns the scans into each employee's daily time record (DTR), with schedules, holidays, leave, corrections and monthly sign-off. Learners scan their own card at the same gate: advisers get a monthly attendance grid for their class (exported in the order of the DepEd SF2), and parents get a phone notification when their child arrives or leaves. The site installs as an app on phones (a PWA).

How to use it day to day, for administrators, timekeepers, guards and employees, is in the [user guide](docs/USER-GUIDE.md).

## Roles

| Role | Can |
|---|---|
| **Admin** | Everything: employees and QR cards, schedules, logins and roles, scanner devices, change history, plus what a timekeeper does |
| **Timekeeper** | Attendance and DTRs: correct scans, add leave and official business, decide leave requests, add holidays, verify months, manage events. Can view the employee list but not change it |
| **Employee** | Their own DTR: view, print and certify it, and request leave or official business. An employee who is a class adviser also sees their class's attendance |
| **Student** | Their own attendance (arrivals and departures). Set automatically for a learner's login |
| **Parent** | Their children's attendance, and notifications when they arrive or leave. Set automatically for a guardian's login |

Admins change roles on the **Users** page. A new login is an Employee, unless the employee's position is Administrator. Student and Parent logins can't be changed to another role.

## Running locally

You need Docker. This starts the website on PHP 8.4 with its own MySQL database:

```bash
docker compose up -d
```

The first start takes a few minutes while it installs PHP packages. Watch it with `docker compose logs -f app` until it prints `Website: http://localhost:8000`. It creates `.env` from `.env.example` if you don't have one and runs the migrations on every start.

Then create an administrator (next section) and sign in at http://localhost:8000.

To test the scanner app on a phone, enter your computer's network address as the server, for example `http://192.168.1.20:8000`. Port 8000 is open to your local network for this reason.

```bash
docker compose down      # stop (the database is kept)
docker compose down -v   # stop and delete the local database
```

## Creating an administrator

A new database needs its first administrator created from the command line:

```bash
docker compose exec app php artisan admin:create
```

It asks for an email and a password. Without Docker, run `php artisan admin:create`. It creates an employee record with the position Administrator and a login with the Admin role. Afterwards, update the placeholder age, birthday and phone on the Employees page.

| Option | Use |
|---|---|
| `--email=… --password=…` | Skip the questions |
| `--first=… --last=… --id=…` | Name and 7-digit employee ID for the new record |
| `--reset` | Set a new password for an email that already has a login (a forgotten admin password) |
| `--promote` | Make an existing employee an Administrator |

## Logins

Employees, learners and parents make their own login: **Create an account** on the sign-in page asks only for an email. If it belongs to an active employee, to an enrolled learner, or is the guardian email of an enrolled learner, a link to set a password is sent there; it works for 60 minutes. A parent with several children at the school uses the same email for each of them and sees them all. An employee who is also a parent at the school sees their children from the same login. The page gives the same answer whatever email is typed, and so does a wrong password on the sign-in page, so neither shows who has an account.

Admins can disable a login on the **Users** page. Deactivating an employee also stops their login.

**Two-step sign-in.** Under **Two-step sign-in**, anyone can add a second step after the password: a 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator and the like), with 8 single-use recovery codes for a lost phone. Roles in `TWO_FACTOR_REQUIRED_ROLES` (default `Admin`) must set it up before they can use the site, and can't turn it off. An admin can reset it for someone who lost their phone (**Users → Reset**), and `admin:create --reset` resets it for an administrator from the command line.

Sessions end after 60 minutes without activity and when the browser is closed (`SESSION_LIFETIME`, `SESSION_EXPIRE_ON_CLOSE`), since the site is often used on shared office computers.

## Main features

- **Schedules.** Office hours come from the settings below. Admins can add other schedules on the **Schedules** page: a split day (AM and PM sessions, four scans) or one straight shift (time in and time out), including night shifts that end the next morning. Each employee's schedule is chosen on the Employees page. A schedule can have a **grace period** (arriving up to that many minutes after the start isn't late; beyond it, lateness counts from the start) and **flexible hours** (arrive any time until a latest time in, then work the scheduled hours: late means after that time, undertime means fewer hours than scheduled; a late return from lunch counts only as undertime, if the day comes up short).
- **Holidays and class suspensions** are added on the **Holidays** page, for the whole day or a half day. `ATTENDANCE_HOLIDAYS` still works too.
- **Leave and official business** are added on an employee's DTR, whole or half days. They count as excused, not absent.
- **Leave requests.** Employees request leave, official business or a travel order from **My DTR**. A timekeeper or admin approves it on **Leave requests** (it's then added to the DTR) or doesn't, with a reason. The employee gets an email either way. Nobody decides their own request.
- **Corrections.** A timekeeper can fix any day's scans on the DTR. A reason is required. The day is marked as corrected, and the change goes in the history with the old and new times. Nobody can correct, add leave to or verify their own DTR, admins included: someone else does it.
- **Sign-off.** After a month ends, the employee certifies their DTR and a timekeeper verifies it. A verified month can't be changed until it is reopened, and reopening needs a reason.
- **Change history.** Admins see every change made on the site: who, when, what changed and why. Entries can't be edited or deleted from the website.
- **Deactivating, not deleting.** When someone leaves, deactivate them: their records stay, but their card and login stop working. Deleting is only possible for an employee added by mistake who has no records.
- **Lost cards.** **Replace card** prints a new card and makes the old one stop working; no one else's card changes. Cards printed before this feature still work until they're replaced.
- **Scanner devices.** Each gate phone is added on the **Scanner devices** page and set up with a one-time code, so no one's password is stored on it. Removing a device signs it out at once. A wrong scan can be undone on the phone for 2 minutes; after that, a timekeeper corrects it.
- **Offline scans.** The scanner keeps working without internet: scans are saved on the phone with the phone's time and sent when it reconnects. When they're sent, the server checks the phone's clock against its own and corrects the times if the phone was more than 2 minutes off. A saved scan arriving after later scans from another gate is put in its proper place. On the DTR, saved scans are marked, and those worth a second look (the phone's clock was off, the scan was sent an hour or more later, or an old app version couldn't report its clock) are highlighted before the month is verified.
- **Night shifts** that started yesterday evening show on today's attendance pages and the dashboard.
- **Learners.** Admins add learners one by one or import a CSV on the **Learners** page (**Import** has a template: LRN, name, sex, grade, section, adviser's employee ID, the learner's email and the guardian's name, email and phone). Importing updates learners already on file by LRN and adds the rest; if any line is wrong, nothing is imported and the page lists the problems. Learner cards are printed from the same page and scanned at the gate like employee cards. A learner's scans alternate: arrived, left, arrived again, and so on. A first scan after `LEARNER_CLASS_START` (default 07:30) is tardy.
- **Class attendance.** **Learner attendance** shows a month for a section: present, tardy, absent and holidays, with totals per learner. Advisers see their own class (**My advisory class**); timekeepers and admins choose any section. **Export SF2** downloads the month as a CSV in the order of the DepEd School Form 2 (males first, then females, `x` for absent, `T` for tardy) to copy into the official form. It's a helper, not the official form itself.
- **Notifications.** On **Notifications**, anyone can turn on phone notifications for that phone or computer (web push, free). Parents get one each time their child scans, and a correction if a scan is undone. Employees get one when their leave request is decided. Parents can also choose to get each scan by email; it's off by default, because a free Gmail account can send only about 500 emails a day.
- **Install as an app.** The site is a PWA: on Android, **Install app** in the menu (or the button at the top); on an iPhone, **Share → Add to Home Screen**. It opens without the browser bar and is needed on an iPhone for notifications.
- **Export.** **Daily time records → Export month** downloads everyone's totals for the month as a CSV file for Excel or Google Sheets: days present, absences, leave, lates, undertime, corrections, offline scans to check and sign-off. Each export is recorded in the change history.

## Backups

```bash
php artisan backup:key               # makes a key for BACKUP_KEY (once)
php artisan backup:export            # writes storage/app/backups/backup-<date>.json.gz.enc, keeps 30 days
php artisan backup:export --upload   # also uploads a copy to Cloudinary (only if encrypted)
php artisan backup:import <file>     # restores a backup, replacing everything in the database
```

On Heroku, add `php artisan backup:export --upload` to Heroku Scheduler once a day (see [DEPLOY.md](DEPLOY.md)). With `BACKUP_KEY` set, backups are encrypted (AES-256-GCM); uploading refuses to run without it. Keep a copy of the key away from the server, for example in the school's password manager: without it a backup can't be restored, and with it anyone holding a backup can read it. Restoring also needs the same `APP_KEY`, because two-step sign-in secrets are stored encrypted with it.

## Removing old records

```bash
php artisan records:prune            # shows what would be removed
php artisan records:prune --force    # removes it
```

With `RECORDS_RETENTION_YEARS` set (for example `5`), this removes attendance, learner scans, leave, leave requests, sign-offs, the scan log and the change history from before January 1st five years back, and employees and learners no longer enrolled before then who have nothing left, with their login and photo. Nothing is removed automatically: run it once a year, after a backup, when the school's records officer agrees. The retention period is the school's decision under its records rules.

## Email

Registration, password resets and leave decisions send email, and so do learner scans for parents who chose email. Locally `MAIL_MAILER=log` writes each email to `storage/logs/laravel.log` instead of sending it, so you can open the links from there. On a real server, set the `MAIL_*` settings to an SMTP account (`.env.example` has the Gmail values).

## Tests

```bash
docker compose exec app php artisan test
```

The tests use their own in-memory SQLite database, never the database in `.env`. They also run on GitHub Actions for every push and pull request, along with `composer audit`. The page scripts (the DTR correction form, schedule form and tables) have no automated browser tests; check them by hand after changing them.

## Configuration

Settings in `.env` beyond the standard Laravel ones:

| Setting | Meaning |
|---|---|
| `APP_TIMEZONE` | Defaults to `Asia/Manila`. Attendance dates and the AM/PM rules use it |
| `QR_SECRET` | Signs employee QR cards. Falls back to `APP_KEY`. **Changing it invalidates every printed card** |
| `CLOUDINARY_URL` | Where employee photos and uploaded backups go. When empty, photos are saved in `public/uploads`, which is fine locally but is lost on Heroku |
| `PRIVACY_CONTACT` | Who staff contact about their personal data (the school's data protection officer). Shown on the privacy notice |
| `RECORDS_RETENTION` | How long records are kept, as a phrase that completes "Records are kept …". Shown on the privacy notice |
| `RECORDS_RETENTION_YEARS` | Years of records `records:prune` keeps. Empty: it removes nothing |
| `TWO_FACTOR_REQUIRED_ROLES` | Roles that must use two-step sign-in, comma-separated. Default `Admin`; empty for nobody |
| `BACKUP_KEY` | Encrypts backups. Make one with `php artisan backup:key` |
| `SESSION_LIFETIME`, `SESSION_EXPIRE_ON_CLOSE` | Minutes idle before signing out (default 60), and signing out when the browser closes (default on) |
| `ATTENDANCE_AM_IN`, `ATTENDANCE_AM_OUT`, `ATTENDANCE_PM_IN`, `ATTENDANCE_PM_OUT` | Default office hours, for employees without a schedule. Default 08:00–12:00 and 13:00–17:00 |
| `ATTENDANCE_WORKDAYS` | Default workdays as numbers, 1 = Monday. Default `1,2,3,4,5` |
| `ATTENDANCE_GRACE_MINUTES`, `ATTENDANCE_FLEX_UNTIL` | Grace period and latest time in (flexible hours) for the default office hours. Default none |
| `ATTENDANCE_HOLIDAYS` | Extra holidays as comma-separated dates. Easier: the Holidays page |
| `LEARNER_CLASS_START` | Learners scanning in after this time are tardy. Default `07:30` |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` | Keys for phone notifications. Make them with `php artisan webpush:keys`. `VAPID_SUBJECT` is a contact, e.g. `mailto:ict@school.edu.ph`. Without the keys, notifications are off. **Changing them stops every phone's notifications** until each one turns them on again |
| `ATTENDANCE_NOON`, `ATTENDANCE_PM_START`, `ATTENDANCE_DUPLICATE_MINUTES` | Scanner slot rules for the default office hours; see `config/attendance.php` |

## Phone notifications

Notifications use web push, so they need the site on **https** (Heroku is) or `http://localhost`. On `http://192.168.x.x:8000` from a phone, the browser won't offer them; the rest of the site works. iPhones need iOS 16.4 or later and the site added to the Home Screen first. Locally, make keys with `docker compose exec app php artisan webpush:keys` and put them in `.env`.

## Scanner API

The scanner app uses the endpoints under `/api/scanner` (see `routes/api.php`); they're documented in the scanner app's README. Only enrolled scanner devices can use them: a signed-in browser can't.

## Deploying

See [DEPLOY.md](DEPLOY.md).
