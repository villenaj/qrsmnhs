# Deploying this update to Heroku

This update moves the site from Laravel 9 to Laravel 13 and changes how sign-in, photos and the database work. It also adds roles, schedules, holidays, leave, corrections, sign-off, change history and scanner devices. Go through this list in order. The steps marked **once** only apply to this update.

## 1. Before deploying

- [ ] **Once: rotate the leaked credentials.** Older commits of this repository contain the ClearDB database password and a OneSignal API key. Removing them from the code doesn't remove them from the git history, so treat them as public:
  - ClearDB: reset the database password in the ClearDB dashboard (Heroku → Resources → ClearDB). The site doesn't read `CLEARDB_DATABASE_URL` itself. It reads `DB_URL` or `DATABASE_URL` (either works), or `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`. Update whichever ones the app has with the new password.
  - OneSignal: the site no longer uses OneSignal. Revoke the key in the OneSignal dashboard, or delete the app there.
- [ ] **Once: back up the database.** The migrations rename and change columns. In the ClearDB dashboard, or with `mysqldump`, make a backup you can restore.
- [ ] Check that the Heroku app uses PHP 8.3 or later. `composer.json` asks for `^8.3`, and Heroku picks the PHP version from it.

## 2. Config vars

Set these in Heroku → Settings → Config Vars (or `heroku config:set NAME=value`):

| Var | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Keep the existing one. A new key signs everyone out and breaks QR cards when `QR_SECRET` is not set |
| `APP_URL` | The site's https address. Links in emails use it |
| `APP_TIMEZONE` | `Asia/Manila` |
| `TRUSTED_PROXIES` | `*` so Laravel sees https and the visitor's IP behind Heroku's router |
| `LOG_CHANNEL` | `errorlog` so errors appear in `heroku logs` |
| `SESSION_DRIVER`, `CACHE_STORE` | `file` is fine on one dyno. With more than one dyno, use `database` (run `php artisan make:session-table` and `make:cache-table` first) |
| `QR_SECRET` | Optional. Without it, cards are signed with `APP_KEY`. Set it before printing cards if you might ever change `APP_KEY`. **Changing it invalidates every printed card** |
| `CLOUDINARY_URL` | `cloudinary://API_KEY:API_SECRET@CLOUD_NAME`. **Required on Heroku**: without it, photos are saved on the dyno's disk and lost on every restart |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | An SMTP account. **Required**: registration and password resets send email. For Gmail use an app password, host `smtp.gmail.com`, port `587` |
| `ATTENDANCE_*` | Default office hours and workdays for the DTR. See the README. The defaults are 08:00–12:00 and 13:00–17:00, Monday to Friday. Holidays are now added on the Holidays page |
| `PRIVACY_CONTACT` | **Required**: who staff contact about their personal data, usually the school's data protection officer, e.g. `Juan dela Cruz, Data Protection Officer, dpo@school.edu.ph`. Shown on the privacy notice |
| `RECORDS_RETENTION` | How long records are kept, completing "Records are kept …". Agree on it with the school; the default text says as long as government record-keeping rules require |
| `RECORDS_RETENTION_YEARS` | Optional. Years of records to keep; `records:prune` removes older ones. Leave empty until the school decides |
| `BACKUP_KEY` | **Required for uploaded backups.** Make it with `php artisan backup:key` (locally or `heroku run`), set it here, **and store a copy in the school's password manager**: without it backups can't be restored |
| `TWO_FACTOR_REQUIRED_ROLES` | Default `Admin`: administrators must set up two-step sign-in at their next sign-in. Add `Timekeeper` to require it for them too |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` | **Required for phone notifications.** Make the keys once with `php artisan webpush:keys` (locally or `heroku run`) and set all three; `VAPID_SUBJECT` is a contact such as `mailto:ict@school.edu.ph`. Keep them: new keys stop every phone's notifications until each one turns them on again |
| `LEARNER_CLASS_START` | When learners are tardy. Default `07:30` |
| `SESSION_LIFETIME`, `SESSION_EXPIRE_ON_CLOSE` | Defaults 60 minutes idle and sign out when the browser closes. Only set them to change that |

Remove config vars the site no longer uses: `ONESIGNAL_*`, `CLOUDINARY_UPLOAD_PRESET`, `CLOUDINARY_NOTIFICATION_URL`, `CACHE_DRIVER` (now `CACHE_STORE`), `BROADCAST_DRIVER`.

## 3. Deploy

- [ ] Push the code to Heroku (or deploy from the GitHub tab).
- [ ] Run the migrations:

  ```bash
  heroku run php artisan migrate --force
  ```

  On the existing database, this:
  - renames the misspelled events columns, makes long event descriptions possible, and adds the missing leading 0 to phone numbers that lost it;
  - adds email confirmation and marks every existing account as already confirmed;
  - adds the tables the scanner app's sign-in needs;
  - adds schedules, holidays, leave, DTR sign-off, scanner devices, the scan log and the change history;
  - changes every login whose role isn't Admin to **Employee**;
  - **signs out every scanner phone**: phones now sign in as devices with a setup code, not with an admin's password;
  - records each offline scan's phone time and clock difference;
  - adds grace periods and flexible hours to schedules, leave requests, and two-step sign-in;
  - adds learners, their scans, parent and learner logins, and phone notification subscriptions.

- [ ] Clear the caches: `heroku run php artisan optimize:clear`.
- [ ] Schedule daily backups: add the Heroku Scheduler add-on (`heroku addons:create scheduler:standard`), open it, and add the job `php artisan backup:export --upload` daily. It needs `CLOUDINARY_URL`. Run it once by hand to check: `heroku run php artisan backup:export --upload`.

## 4. After deploying

- [ ] **Everyone has to sign in again.** Laravel 13 stores sessions differently, so old sessions no longer work.
- [ ] Sign in as an administrator and open each page: Dashboard, Employees, Morning, Afternoon, DTR, Events.
- [ ] Check that existing employee photos still show. Photos uploaded before this update are still on Cloudinary, and the site finds them from the cloud name in `CLOUDINARY_URL`.
- [ ] Test the email: use **Forgot password** on the login page with your own address. If no email arrives, check the `MAIL_*` vars and `heroku logs --tail`.
- [ ] If there's no administrator who can sign in: `heroku run php artisan admin:create`.
- [ ] Print the QR cards: **Employees → Print all QR cards**. Cards from before the scanner app have no signature, so the scanner rejects them. Cards printed for the scanner app before this update keep working; there's no need to reprint them.
- [ ] Install the new scanner app build on every gate phone before setting them up. Older builds don't report the phone's clock, so their offline scans are all flagged for checking.
- [ ] Set up each gate phone: **Scanner devices → Add a device** gives a one-time code. In the scanner app enter the site's https address and the code, then scan a card.
- [ ] Each administrator: at the first sign-in, the site asks you to set up two-step sign-in. Have an authenticator app ready, and keep the recovery codes somewhere safe.
- [ ] Check that a backup uploads: `heroku run php artisan backup:export --upload` should say it was uploaded (it refuses without `BACKUP_KEY`).
- [ ] Give the timekeepers their role on the **Users** page (they first create their login from the sign-in page). Everyone else is an Employee and sees only their own DTR.
- [ ] Add schedules for staff who don't keep office hours (guards, utility) on the **Schedules** page, and choose them on the Employees page.
- [ ] Add this year's holidays on the **Holidays** page, or the DTR counts them as absences.
- [ ] Add the learners: **Learners → Import** with the template (one CSV per grade is fine), check the advisers, then **Print QR cards**. Learner cards need the updated scanner app.
- [ ] Turn on notifications on your own phone (**Notifications → Turn on notifications**) and press **Send a test**. If nothing arrives, check the `VAPID_*` vars.
- [ ] Email: if parents choose email for every scan, a free Gmail account (about 500 emails a day) won't be enough for a whole school. Phone notifications have no limit; encourage those, or use a mail service with a higher limit.
- [ ] Check the privacy notice (link at the bottom of every page) shows the right contact.
- [ ] Give staff the [user guide](docs/USER-GUIDE.md).
