# Home

> Part of the [module map](README.md). Written 2026-12-23 from the menus and routes in the program.

## 1. What it does

The first page after signing in. It shows large buttons for the work of your role, what waits for you, what happened lately and what needs a yes. Home keeps no records of its own: everything on it comes from the other modules.

- Large buttons for the most used work of each role
- Work that waits: goods to receive, parts to order, jobs that are stuck
- Requests that need a yes, such as a large order or a higher credit limit
- Alerts: sold below cost, money missing, a price changed

## 2. At a glance

| | |
|---|---|
| Menu entries | 6, in 2 sections |
| Screens that open from them | 0 |
| Opens on | Business Dashboard |
| Routes in total | 12 |

## 3. The menu

Write in the last column what you want: keep, move, rename, hide or join.

### Overview

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 1 | **Business Dashboard** | Your day: big buttons for your role and what waits for you. | `/dashboard` | `dashboard` | new | |
| 2 | **Activity Feed** | What happened in the business lately, the newest first. | `/dashboard/activity` | `dashboard.activity` | new | |
| 3 | **Notifications** | Messages the system sent to you. | `/dashboard/notifications` | `dashboard.notifications` | new | |

### Monitoring

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 4 | **Pending Approvals** | What waits for your yes, and what was answered. | `/my-business/approvals` | `my-business.approvals.index` | My business: Approvals | |
| 5 | **Alerts** | Unusual things that happened: sold too cheap, money missing, a price changed. | `/my-business/alerts` | `my-business.alerts.index` | My business: Alerts | |
| 6 | **Outstanding Actions** | Work that waits for somebody with your role. | `/dashboard/actions` | `dashboard.actions` | new | |

## 4. Screens that open from these

None. Lines open the screens of other modules.

## 5. Connections with other modules

**It gives to**

| Module | What |
|---|---|
| All modules | Opens their lists from the buttons and from *Waiting for you* |

**It gets from**

| Module | What |
|---|---|
| Sell, Buy, Workshop, Money | Ask for a yes when an amount is above a limit (*Pending Approvals*) |
| My business | Decides who sees what, and which amounts need a yes |

## 6. Who sees what at first

An owner can change this under My business, *Roles & Permissions*. *Superuser* sees everything.

| Role | Entries |
|---|---|
| Admin | all 6 |
| Manager | all 6 |
| Cashier | Business Dashboard, Activity Feed, Notifications, Outstanding Actions |
| Buyer | Business Dashboard, Activity Feed, Notifications, Outstanding Actions |
| Accountant | Business Dashboard, Activity Feed, Notifications, Outstanding Actions |
| Workshop | Business Dashboard, Activity Feed, Notifications, Outstanding Actions |
| Inventory Clerk | Business Dashboard, Activity Feed, Notifications, Outstanding Actions |
| Branch manager | all 6 |
| Mechanic | Business Dashboard, Activity Feed, Notifications, Outstanding Actions |
| Outside accountant | Business Dashboard, Activity Feed, Notifications, Outstanding Actions |
| Workshop tablet | Business Dashboard, Activity Feed, Notifications, Outstanding Actions |

**Switches.** These entries only show when the business says yes under My business, *Business Capabilities*:

| Switch | At first | Entries |
|---|---|---|
| Tell me when something unusual happens | on | Alerts |

## 7. Worth knowing when you rearrange

- *Pending Approvals* and *Alerts* show how many wait for you.

## 8. All other routes

Buttons, files and lookups behind the screens. They never need a menu entry.

| Belongs to | Kind | Address | Route |
|---|---|---|---|
| Alerts | change | `/my-business/alerts/rules` | `my-business.alerts.rules` |
| Alerts | save or do | `/my-business/alerts/seen` | `my-business.alerts.seen-all` |
| Alerts | save or do | `/my-business/alerts/{alert}/seen` | `my-business.alerts.seen` |
| Pending Approvals | save or do | `/my-business/approvals/away` | `my-business.approvals.away` |
| Pending Approvals | remove | `/my-business/approvals/away/{standIn}` | `my-business.approvals.back` |
| Pending Approvals | save or do | `/my-business/approvals/{approval}` | `my-business.approvals.decide` |
