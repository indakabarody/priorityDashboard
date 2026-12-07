# Priority Dashboard Plugin for OJS 3.3

Copyright (c) 2026 Indaka Barody  
Distributed under the GNU GPL v3. For full terms see the file `LICENSE`.

## Overview

**Priority Dashboard** (`priorityDashboard`) is a per-journal generic plugin for **Open Journal Systems (OJS) 3.3.x** that enables editorial teams to manage fast-track (Priority) manuscripts with automated Service Level Agreement (SLA) tracking, repeating editorial reminders, cross-journal compliance reporting, and a privacy-safe public monitoring portal for corresponding authors.

The plugin operates entirely through OJS 3.3 hooks, handlers, scheduled tasks, and isolated custom database tables—requiring zero modifications to OJS core files or core database schemas.

## Key Features

### 1. Public Author Monitoring Portal (Token & QR Code)
- Generates a cryptographically random URL token (`>= 32` characters, stored exclusively as a SHA-256 hash in the database) and downloadable **SVG** and **PNG** QR codes via a self-contained ISO/IEC 18004 encoder.
- Requires server-side verification of the manuscript's **currently active primary contact (correspondent) email** in OJS before loading progress details (co-author emails and OJS login sessions do not bypass this check).
- Enforces server-side verification rate limiting, `noindex, nofollow` headers, and automatic link expiration **3 months** after publication or decline.
- Strictly protects editorial confidentiality: reviewer names, editor names, review recommendations, internal discussions, internal notes, and the correspondent's email address are never rendered on the public page.

### 2. Automated OJS 3.3 Workflow & SLA Engine
- Captures real-time editorial events from OJS 3.3 (`edit_decisions`, `review_rounds`, `review_assignments`, `submission_files`, `publications`, and `issues`).
- Configurable per-journal SLA targets supporting working days (Monday–Friday excluding configured national holidays and collective leave) or calendar days:
  - **Initial Screening**: Default `1–3` working days; supports manual Turnitin revision pause/resume and repeating 3-working-day Turnitin re-check reminders after author revisions are received.
  - **Review Round 1**: Default `8` working days (clock continues running while awaiting reviewers and displays completed vs. assigned review counts).
  - **Review Round 2+ / Post-Revision Verification**: Default `3` working days per revision check cycle.
  - **Copyediting & Production**: Follows issue scheduling; displays the assigned OJS Issue only after the manuscript has been accepted and scheduled.
- **SLA Pause Rule**: The SLA clock pauses exclusively while awaiting author revisions and resumes automatically as soon as the author uploads a revised file.
- **Mid-Workflow Enrollment**: Manuscripts enrolled partway through the editorial workflow evaluate SLA targets starting from the active stage at enrollment, marking earlier stages as `Not Evaluated` (`Tidak Dinilai`).

### 3. Role-Based Access Control & Security Auditing
- Backend dashboard access (`/{journalPath}/priorityDashboard`) and sidebar navigation are restricted strictly to **OJS Site Administrators** and **users explicitly assigned per journal** by an administrator.
- Default OJS roles (unassigned Journal Managers, Section Editors, Reviewers, Authors) do not automatically gain access; unauthorized requests return `HTTP 403 Forbidden` and are recorded in the security audit log.
- Verification attempt logs are retained for 12 months and purged automatically via scheduled task.

### 4. Daily Digest Reminders & Compliance Reporting
- Sends a consolidated **daily email digest** per assigned Journal Manager summarizing overdue manuscripts, manuscripts approaching deadlines, and pending Turnitin re-checks, with missed-cron catch-up support and action-note acknowledgement to silence repeating overdue alerts on a stage.
- Provides per-journal and cross-journal **SLA Compliance Reports** evaluating net stage duration (excluding author revision pauses) alongside UTF-8 BOM CSV exports compatible with Microsoft Excel.
- Fully localized in **English (`en_US`)** and **Bahasa Indonesia (`id_ID`)**.

## Directory Structure

```text
priorityDashboard/
├── PriorityDashboardPlugin.inc.php          # Main GenericPlugin registration & OJS 3.3 hooks
├── PriorityDashboardSchemaMigration.inc.php # Database schema migration (9 plugin tables)
├── classes/
│   ├── domain/                              # DataObject models & domain constants
│   ├── dao/                                 # Database access objects
│   ├── services/                            # SLA, calendar, token, sync, RBAC, report & mail services
│   ├── qr/                                  # Dependency-free SVG & PNG QR code generator
│   ├── form/                                # Plugin settings modal form
│   └── tasks/                               # Daily digest & log-retention ScheduledTask
├── pages/                                   # Backend dashboard & public author portal handlers
├── templates/                               # Smarty (.tpl) views
├── styles/                                  # Backend & standalone author portal CSS
├── js/                                      # Progressive enhancement UI scripts
├── locale/                                  # Localization bundles (en_US, id_ID)
├── scheduledTasks.xml                       # Acron / OJS scheduled task definition
└── version.xml                              # OJS 3.3 plugin descriptor
```

## Installation

1. Place this directory inside `plugins/generic/priorityDashboard` of your OJS 3.3 installation.
2. Run the OJS database upgrade script (tables are also verified and created automatically when enabling the plugin):
   ```bash
   php tools/upgrade.php upgrade
   ```
3. Sign in as an OJS Site Administrator, navigate to **Settings > Website > Plugins**, and enable **Priority Dashboard** for the target journal(s).
4. Open **Priority Dashboard > SLA & Access Settings** to configure SLA targets, holiday dates, and assigned users per journal.
5. Ensure either the OJS **Acron** plugin is enabled or system cron executes `php tools/runScheduledTasks.php` daily.
