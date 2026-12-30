# Mentra — Project Supervision & Tracking

Mentra is a web app for colleges to manage student projects: students submit projects,
an admin assigns a supervisor, the supervisor gives feedback, and everyone can track
progress — including live GitHub activity, milestones, deadlines, weekly logs, and
meeting requests.

Built by **Anup & Faijur** (4th semester college project). Pure PHP + MySQL — no
framework, no build step.

## ✨ Features

- **3 roles:** Student, Supervisor, Admin (each with its own dashboard)
- **Project submission** with documents (PDF/DOC/ZIP…), category, and GitHub link
- **Supervisor feedback loop:** Submitted → Under Review → Revision Required / Approved / Rejected,
  and students can revise + resubmit (even after Rejection) as a new version
- **🐙 GitHub tracking:** paste a *public* repo link and Mentra syncs commit activity —
  a heartbeat/ECG chart (active days, streaks, last commit), with a red "flatline"
  warning when a student has done no work for 7+ days
- **🎯 Milestones & progress:** checklist with due dates, automatic % progress bar +
  progress-over-time chart; project deadline is set by supervisor/admin only
- **🗓️ Weekly log:** student's weekly diary (work done / problems / next week)
- **🤝 Meeting requests:** student requests, supervisor approves/rejects/completes
- **🔔 Notifications:** bell with unread count (feedback, deadlines, flatline, …)

## 📸 Screenshots

### Home page
![Mentra home page](screenshots/home.png)

### Student dashboard & project page
![Student dashboard](screenshots/student-dashboard.png)

![Student project with GitHub heartbeat, milestones and deadline](screenshots/student-project.png)

### Supervisor dashboard & project review
![Supervisor dashboard with assigned student cards](screenshots/supervisor-dashboard.png)

![Supervisor project review with GitHub flatline warning](screenshots/supervisor-project.png)

### Admin dashboard
![Admin dashboard with charts and needs-attention lists](screenshots/admin-dashboard.png)

## 🧰 Requirements

- **XAMPP** (recommended) or LAMP — PHP 8.2+ with `curl` + `mysqli` extensions, MariaDB/MySQL
- A modern browser

---

## 🚀 Setup — step by step

### 1. Install XAMPP and start it
Install [XAMPP](https://www.apachefriends.org/), then open the XAMPP Control Panel and
click **Start** for **Apache** and **MySQL**.

### 2. Get the code
Either clone it, or download the ZIP from GitHub and extract it:

```bash
git clone https://github.com/AnupWagla/Mentra.git Mentra
```

If you use XAMPP, put the `Mentra` folder inside the XAMPP `htdocs` folder
(e.g. `C:\xampp\htdocs\Mentra` on Windows, `/opt/lampp/htdocs/Mentra` on Linux).

### 3. Create and import the database
1. Open **http://localhost/phpmyadmin**
2. Click **Databases** → create a database named **`mentra`**
3. Open the new `mentra` database → **Import** tab → choose **`database/mentra.sql`** → **Go**

> **Upgrading an older database instead?** Import `mentra.sql` is for fresh installs.
> For an existing DB, run the files in `database/` in this order:
> `migration_github_level1.sql` → `migration_milestones.sql` →
> `migration_notifications.sql` → `migration_weekly_log.sql` →
> `migration_meetings.sql` → `migration_feedback_status.sql`
> (each is safe to re-run).

### 4. Configure the database password (local file — never commit this)
Copy the template and edit it:

```bash
cp config.example.php config.local.php
```

Then open `config.local.php`. For a standard local XAMPP install, the defaults already
work (user `root`, empty password). If you use a dedicated DB user, set `db_user` /
`db_pass` to match yours. Optionally create one:

```sql
CREATE USER 'mentra_user'@'localhost' IDENTIFIED BY 'your_password';
CREATE DATABASE IF NOT EXISTS mentra;
GRANT ALL PRIVILEGES ON mentra.* TO 'mentra_user'@'localhost';
FLUSH PRIVILEGES;
```

⚠️ `config.local.php` is listed in `.gitignore` — **never commit it to GitHub.**

### 5. Run the project
- **With XAMPP:** open http://localhost/Mentra
- **Or with PHP's built-in server** (from the project folder):
  ```bash
  php -S localhost:8000
  ```
  then open http://localhost:8000

### 6. Log in (demo accounts included in the imported database)

| Role | Email | Password |
|---|---|---|
| Admin | `admin@mentra.com` | `MentraAdmin@2026` |
| Supervisor | `supervisor@mentra.com` | `supervisor123` |
| Student | — | Click **Sign up** on the home page to create an account |

> These are demo defaults for a college/local setup. After installing, change the
> admin password (see Troubleshooting below) before using it anywhere real.

---

## 🎓 How to use it

**Student:** Register → *Submit New Project* (public GitHub repo link **required** + optional file) →
open the project to add **🎯 milestones**, tick them done, write your **🗓️ weekly log**,
and **🤝 request meetings**. If your supervisor asks for changes (or rejects), use
**Submit Revision ↻** on the project page to edit everything and resubmit.

**Supervisor:** Your assigned students appear on your dashboard as cards (progress,
deadline, GitHub heartbeat, latest feedback). Open a project to set its **deadline**,
add milestones, see weekly logs, respond to meeting requests, and **Give Feedback**.

**Admin:** Create/manage supervisors and students, assign supervisors to projects
(*Projects → Manage Assignment*), and on any student/supervisor detail page use the
**🔐 Account card** to change their login email or reset their password.

**GitHub tracking notes:** public repositories only (private repos can't be read without
a token); needs internet; data auto-syncs at most once per hour, or press
**⟳ Sync GitHub** anytime.

---

## 🗃️ Project structure

```
Mentra/
├── index.php                # landing page
├── db.php                   # DB connection (reads config.local.php)
├── config.example.php       # template → copy to config.local.php
├── account/                 # login / register / logout
├── student/                 # student dashboard
├── supervisor/              # supervisor dashboard + review pages
├── admin/                   # admin panel (students, supervisors, projects)
├── projects/                # submit / view / revise projects
├── backend/                 # actions + libraries (GitHub sync, milestones,
│                            #   notifications, meetings, weekly log, account tools)
├── database/                # mentra.sql (full fresh-install dump) + migration_*.sql
├── notifications.php        # 🔔 notifications page
├── feedback.php             # supervisor feedback form
└── uploads/projects/        # uploaded project files (local only)
```

## 🔧 Troubleshooting

| Problem | Fix |
|---|---|
| "Database password is not configured" | Create `config.local.php` from `config.example.php` (step 4) |
| "Database connection failed" | MySQL is not running, or the `mentra` database wasn't imported (step 3), or credentials in `config.local.php` are wrong |
| GitHub sync fails | Repo must be **public** and you need internet; check the link is `https://github.com/owner/repo` |
| Blank page / 500 error | Check the Apache/PHP error log; make sure Apache + MySQL are started; verify the URL matches your folder (e.g. `http://localhost/Mentra`) |
| Port already in use (`php -S`) | Use another port, e.g. `php -S localhost:8080` |
| Forgot admin password | Run: `MENTRA_ADMIN_PASSWORD="NewPass123" php backend/reset_admin.php` (Windows PowerShell: `$env:MENTRA_ADMIN_PASSWORD="NewPass123"; php backend/reset_admin.php`) |

## 🔒 Security note (college/demo level)

This project is built for college/demo use. The important basics are in place:
prepared statements everywhere, `password_hash` for passwords, and config in a
git-ignored file. Before any real/public deployment: change the demo passwords,
use HTTPS, and keep `config.local.php` off GitHub. For a student project this level
is appropriate.
