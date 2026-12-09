# Priority Dashboard Plugin for OJS 3.3

Copyright (c) 2026 Indaka Barody  
Distributed under the GNU GPL v3. For full terms see the file [LICENSE](LICENSE).

## Overview

**Priority Dashboard** (`priorityDashboard`) is a per-journal generic plugin for **Open Journal Systems (OJS) 3.3.x** that enables editorial teams to manage fast-track (Priority) manuscripts with automated Service Level Agreement (SLA) tracking, repeating Journal Manager reminders, per-journal and cross-journal compliance reporting, and a privacy-safe public monitoring portal for corresponding authors.

The plugin operates entirely through OJS 3.3 hooks, page handlers, scheduled tasks, and 9 isolated custom database tables—requiring zero modifications to OJS core files or core database tables.

## Requirements & Compatibility

- **OJS Version**: OJS 3.3.x (verified against OJS 3.3.0-25)
- **PHP Version**: PHP 7.3+ (compatible with OJS 3.3 supported PHP 7.3–8.3)
- **Database**: MySQL / MariaDB / PostgreSQL (via OJS 3.3 Illuminate/Capsule migrations)
- **PHP Extensions**: `zlib` (for pure-PHP PNG QR fallback); `gd` (optional, used for PNG QR rendering when available)
- **Transport Security**: HTTPS is strongly recommended (`force_ssl = On` in `config.inc.php`) for all Priority token links and QR codes

## Key Features

### 1. Public Author Monitoring Portal (Token & QR Code)
- **Route**: `/{journalPath}/priority/{token}`
- Generates a 36-character URL-safe random token (`>= 32` characters) stored as a SHA-256 hash (`token_hash`) paired with a server-side HMAC seed (`token_seed`, derived with OJS `security.salt`) so authorized staff can re-open, copy, or resend the link and downloadable **SVG** / **PNG** QR codes at any time without storing plaintext tokens in the database.
- Enforces a **Correspondent Email Verification Gate** on the server against the manuscript's currently active primary contact email in OJS (`publications.primary_contact_id` -> `authors.email`). Co-author emails and OJS author login sessions do not bypass this check, and changing the correspondent email in OJS immediately invalidates older sessions.
- Applies server-side verification rate limiting (max 5 failed attempts per 15 minutes per IP + token prefix), `X-Robots-Tag: noindex, nofollow, noarchive`, `Cache-Control: no-store, no-cache`, and automatic link expiration **3 months** after publication or decline.
- Strictly protects editorial confidentiality: reviewer names, editor names, review content/recommendations, internal discussions, internal JM notes, and the correspondent email address are never rendered on the public page. Uses author-safe SLA terminology (*Past Target* / *Melewati Target* instead of *Overdue* / *Terlambat*).
- Displays a 6-stage workflow stepper (*Submission*, *Initial Screening*, *Review*, *Copyediting*, *Production*, *Published*), stage SLA timeline, completed vs. assigned review count, review round history, JM author-facing note, curated chronological activity log, optional Contact JM/CS button, and English (`en_US`) / Bahasa Indonesia (`id_ID`) language switcher.

### 2. Automated OJS 3.3 Workflow & SLA Engine
- Synchronizes with real OJS 3.3 editorial data (`submissions`, `publications`, `publication_settings`, `authors`, `issues`, `edit_decisions`, `review_rounds`, `review_assignments`, `submission_files`) and workflow hooks.
- Per-journal configurable SLA parameters and configurable active working days (default: Monday–Friday, excluding configured national holidays and collective leave):
  - **Initial Screening**: Default `1–3` working days (configurable working or calendar days); supports manual JM Turnitin revision pause (*Waiting for Author Revision*) and resume (*Revision Received*), automatic resume when a revision file is uploaded, and repeating 3-working-day Turnitin re-check reminders until Initial Screening finishes.
  - **Review Round 1**: Default `8` working days (SLA clock continues running while awaiting reviewers; displays completed vs. assigned review counts).
  - **Review Round 2+ / Post-Revision Verification**: Default `3` working days per revision check cycle.
  - **Copyediting & Production**: Follows editor issue plotting without an internal SLA clock; displays the assigned OJS Issue only after the manuscript is accepted and plotted to an issue.
- **SLA Pause Rule**: The SLA clock pauses exclusively while awaiting author revisions (*Waiting for Other Party* / *Waiting for Your Revision*) and resumes once the revision is uploaded.
- **Mid-Workflow Enrollment**: Manuscripts enrolled partway through the editorial workflow evaluate SLA targets from the active stage/round onward, marking earlier stages as *Not Evaluated*.

### 3. Strict Role-Based Access Control & Security Auditing
- **Backend Dashboard Route**: `/{journalPath}/priorityDashboard`
- Sidebar navigation, reminder header badge, and all backend dashboard routes are restricted strictly to **OJS Site Administrators** and **users explicitly assigned per journal** by an Administrator.
- Default OJS roles (unassigned Journal Managers, Section Editors, Reviewers, Authors) do not automatically gain access; unauthorized requests return `HTTP 403 Forbidden` and are recorded in `priority_access_logs`.
- Site Administrators manage per-journal SLA targets, global/per-journal holidays, user access assignments across one or more journals, and review the access grant/revoke/403 audit log (assigned users receive read-only access to SLA and holiday parameters).
- Author verification attempt logs and HTTP 403 audit records are automatically purged after **12 months** via scheduled task.

### 4. Daily Digest Reminders, Compliance Reports & CSV Export
- Sends enrollment notifications to assigned journal staff and a consolidated **daily email digest** per assigned user (summarizing overdue stages, approaching deadlines, Turnitin 3-day re-checks, and waiting-for-author items) via OJS's native `Mail` class, with missed-cron catch-up and JM action-note acknowledgement to pause repeating overdue reminders on a stage.
- Provides per-journal and cross-journal **SLA Compliance Reports** evaluating net stage duration (excluding author revision pauses) by enrollment period, with Microsoft Excel-compatible UTF-8 BOM CSV exports for both the Priority list and Compliance Report.
- Localized in **English (`en_US`)** and **Bahasa Indonesia (`id_ID`)** using OJS 3.3 gettext `.po` files.

## Database Tables

The plugin creates 9 isolated custom tables via `PriorityDashboardSchemaMigration` (without altering any OJS core tables):

| Table | Purpose |
| :--- | :--- |
| `priority_articles` | Enrolled Priority manuscripts, `token_hash`, `token_seed`, active flag, internal/author notes, Turnitin pause timestamps, enrollment metadata |
| `priority_sla_config` | Per-journal SLA targets (`min_days`, `target_days`, `day_type`, `has_sla`) |
| `priority_stage_log` | Synchronized per-stage / per-round SLA timelines, due dates, pause days, net days, and SLA status |
| `priority_activity_log` | Curated, privacy-safe chronological public activity log entries |
| `priority_reminders` | Sent enrollment/approaching/overdue/Turnitin reminders and JM action acknowledgements |
| `priority_holidays` | Global (`context_id = 0`) and journal-specific national holidays / collective leave dates |
| `priority_user_access` | Explicit per-journal user access assignments managed by Site Administrators |
| `priority_access_logs` | Audit trail for access grants, revocations, and blocked HTTP 403 attempts |
| `priority_access_attempts` | Author email verification attempts for server-side rate limiting and 12-month retention |

## Directory Structure

```text
priorityDashboard/
├── index.php                                # Plugin bootstrap wrapper
├── version.xml                              # OJS 3.3 plugin version descriptor
├── scheduledTasks.xml                       # Acron / OJS scheduled task definition (daily 07:00)
├── PriorityDashboardPlugin.inc.php          # Main GenericPlugin registration & OJS 3.3 hooks
├── PriorityDashboardSchemaMigration.inc.php # Database schema migration (9 custom tables)
├── LICENSE                                  # GNU GPL v3 license
├── README.md                                # Plugin documentation
├── classes/
│   ├── domain/                              # DataObject models & domain constants
│   ├── dao/                                 # Database Access Objects (Capsule/DAO)
│   ├── services/                            # Calendar, SLA, token, workflow sync, RBAC, report, CSV & mail services
│   ├── qr/                                  # Self-contained ISO/IEC 18004 SVG & PNG QR code generator
│   ├── form/                                # Website Settings -> Plugins modal settings form
│   └── tasks/                               # PriorityReminderScheduledTask (daily digest & log retention)
├── pages/
│   ├── PriorityDashboardHandler.inc.php     # Backend JM/Admin dashboard, enrollment, QR, report & admin handler
│   └── PriorityAuthorHandler.inc.php        # Public token-based author gate & monitoring portal handler
├── templates/                               # Smarty (.tpl) backend and standalone author portal views
├── styles/                                  # Backend (priorityDashboard.css) & standalone author (authorPortal.css) CSS
├── js/                                      # Progressive enhancement UI script (drawers, copy link, confirms)
└── locale/
    ├── en_US/locale.po                      # English localization bundle
    └── id_ID/locale.po                      # Bahasa Indonesia localization bundle
```

## Installation

1. Copy or extract the `priorityDashboard` directory into `plugins/generic/priorityDashboard` inside your OJS 3.3 installation (or install via the OJS Plugin Gallery / upload `.tar.gz`).
2. Run the OJS database upgrade tool so the plugin version and schema migration are registered:
   ```bash
   php tools/upgrade.php upgrade
   ```
   *(The plugin also checks and initializes its custom tables automatically when enabled.)*
3. Sign in as an **OJS Site Administrator**, go to **Settings > Website > Plugins**, locate **Priority Dashboard** under **Generic Plugins**, and enable it for each target journal.
4. Configure the plugin:
   - Open **Priority Dashboard > SLA & Access Settings** (or **Settings** from the Plugins grid) to configure per-journal SLA targets, active working days, approaching-deadline reminder threshold (default: 2 working days), and optional JM/CS support contact (email or WhatsApp/URL).
   - As Site Administrator, add national holidays / collective leave dates and explicitly assign authorized users (Journal Managers, Customer Service, Directors) to their respective journal(s).
5. Ensure scheduled tasks run daily:
   - Either keep the built-in OJS **Acron** plugin enabled (reload scheduled tasks in Acron settings after installation), **or**
   - Configure system cron to execute OJS scheduled tasks:
     ```cron
     0 7 * * * php /path/to/ojs/tools/runScheduledTasks.php plugins/generic/priorityDashboard/scheduledTasks.xml
     ```

## Configuration Summary

| Setting | Default | Scope |
| :--- | :--- | :--- |
| Initial Screening SLA | `1–3` working days (configurable working/calendar) | Per journal |
| Review Round 1 SLA | `8` working days | Per journal |
| Review Round 2+ / Revision Check SLA | `3` working days | Per journal |
| Copyediting & Production SLA | Follows editor issue plotting (no SLA clock) | Per journal |
| Approaching Deadline Reminder Threshold | `2` working days (H-2) | Per journal |
| Active Working Days | Monday–Friday (ISO `1..5`) | Per journal |
| Support Contact (Author Contact Button) | Falls back to journal `contactEmail` | Per journal |
| National Holidays & Collective Leave | Empty (configured by Site Admin) | Global / Per journal |
| Link Archive Validity Post-Publish/Decline | `3` months | Fixed policy |
| Verification Rate Limit | `5` failed attempts / `15` minutes | Fixed policy |
| Access Attempt Log Retention | `12` months | Fixed policy |

## License

This plugin is licensed under the **GNU General Public License v3.0 (GPL-3.0)**. See [LICENSE](LICENSE) for details.
