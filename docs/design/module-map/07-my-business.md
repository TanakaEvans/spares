# My business

> Part of the [module map](README.md). Written 2026-12-23 from the menus and routes in the program.

## 1. What it does

How the business is set up: details, branches, people and rights, rules, tax, numbers, and looking after the system. Used often in the first week, seldom after that.

- Overview of all branches for the owner
- Business details, companies, branches
- Users, roles, employees, safe sign-in
- Switches for what the business does (screens you do not need disappear)
- Rules: what needs a yes, and the limits
- Tax, fiscal receipts, currencies, ways to pay
- Numbers and layout of papers
- Messages, connections, backups, record of changes, system check

## 2. At a glance

| | |
|---|---|
| Menu entries | 31, in 5 sections |
| Screens that open from them | 12 |
| Entries on port 8002 today | 33 (13 daily, 20 under More) |
| Opens on | Branches & Approvals |
| Routes in total | 124 |

## 3. The menu

Write in the last column what you want: keep, move, rename, hide or join.

### Business Profile

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 1 | **Branches & Approvals** | How every branch is doing, and what needs you. | `/my-business/overview` | `my-business.overview` | Overview | |
| 2 | **Business Information** | Name, logo, VAT number and bank details. | `/admin/company` | `admin.company.index` | Company details (More) | |
| 3 | **Companies** | Your companies, each with its own VAT number and books. | `/admin/companies` | `admin.companies.index` | Companies | |
| 4 | **Branches & Locations** | Open, change or close a shop, a workshop or a store. | `/admin/branches` | `admin.branches.index` | Branches | |
| 5 | **First Steps** | Six short steps before you trade. | `/my-business/setup` | `my-business.setup` | First steps (More) | |

### People & Access

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 6 | **Users** | Who can sign in, what they do and where. | `/auth/users` | `auth.users.index` | People | |
| 7 | **Employees** | Everybody who works here, also without a login. | `/admin/employees` | `admin.employees.index` | Staff records (More) | |
| 8 | **Roles & Permissions** | Tick what a cashier, a technician or a manager may do. | `/auth/roles` | `auth.roles.index` | What each role can do | |
| 9 | **Departments** | Counter, workshop, office and so on. | `/admin/departments` | `admin.departments.index` | Departments (More) | |
| 10 | **Sections** | Smaller groups inside a department. | `/admin/sections` | `admin.sections.index` | Sections (More) | |
| 11 | **Sign-in and Safety** | Passwords, the code from the phone, and how long things are kept. | `/admin/password-policy` | `admin.password-policy.index` | Sign-in and safety (More) | |

### How We Work

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 12 | **Business Capabilities** | Choose what your business does: spares, workshop or both. Screens you do not need disappear. | `/admin/what-we-do` | `admin.business-profile.index` | What we do | |
| 13 | **Business Rules** | What needs your yes, and the limits. | `/my-business/rules` | `my-business.rules` | Rules | |
| 14 | **Tax Configuration** | VAT, your tax numbers and the tax office. | `/my-business/tax` | `my-business.tax` | Tax | |
| 15 | **Fiscal Receipts** | The connection of each branch with the tax office. | `/my-business/fiscal` | `my-business.fiscal` | Fiscal receipts (More) | |
| 16 | **Currencies & Payment Methods** | Exchange rates, and the ways customers can pay. | `/admin/currencies` | `admin.currencies.index` | Ways to pay and rates (More) | |
| 17 | **Document Numbering** | How invoice, order and other numbers look and count. | `/admin/sequences` | `admin.sequences.index` | Document numbers (More) | |
| 18 | **Slip and Invoice Layout** | What is printed on slips and invoices. | `/admin/print-templates` | `admin.print-templates.index` | Slip and invoice layout (More) | |
| 19 | **All Settings** | Everything in one list. Each module also shows its own settings. | `/admin/settings` | `admin.settings.index` | All settings (More) | |

### My Data (folded at first)

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 20 | **Import from Excel** | Bring in parts, stock, customers and suppliers. Also in Stock. | `/imports` | `imports.index` | Load from Excel | |
| 21 | **Backups** | Copies of your data, and when the last one was made. | `/admin/backups` | `admin.backups.index` | Backups (More) | |
| 22 | **My Data** | Take everything with you at any time. | `/my-business/data` | `my-business.data` | My data (More) | |
| 23 | **Integrations** | Let a webshop or accounting program work together with SparesPro. | `/my-business/connections` | `my-business.connections.index` | Connections (More) | |

### System (folded at first)

| # | Entry | What it is for | Address | Route | On 8002 today | Your wish |
|---|---|---|---|---|---|---|
| 24 | **Notifications** | Who gets which message, and what was sent. | `/admin/notifications-centre` | `admin.notifications-centre.index` | Messages sent (More) | |
| 25 | **Email and SMS** | The mail and SMS accounts that messages go through. | `/admin/comms` | `admin.comms.index` | Email and SMS (More) | |
| 26 | **Audit Logs** | Who changed what, and when. | `/admin/audit-log` | `admin.audit-log.index` | Who changed what (More) | |
| 27 | **System Check** | Green means the books and stock agree. | `/admin/health` | `admin.health` | System check | |
| 28 | **Technical Log** | Technical messages for whoever looks after the system. | `/system/logs` | `system.logs` | Technical log (More) | |
| 29 | **My Plan** | What you pay for SparesPro, and your invoices. | `/my-business/plan` | `my-business.plan` | My plan | |
| 30 | **Licence** | Your licence, when SparesPro runs on your own PC. | `/my-business/licence` | `my-business.licence` | Licence (More) | |
| 31 | **Let SparesPro Help** | Nobody from SparesPro can come in unless you say yes here. | `/my-business/support` | `my-business.support` | Let SparesPro help (More) | |

**No longer in this menu**

- Approvals (`my-business.approvals.index`): now in Home, as *Pending Approvals*
- Alerts (`my-business.alerts.index`): now in Home, as *Alerts*

## 4. Screens that open from these

They are not in the menu. You reach them with a button or by opening a line.

| From | Screen | Address | Route |
|---|---|---|---|
| Branches & Locations | Open a branch | `/admin/branches/create` | `admin.branches.create` |
| Branches & Locations | One branch: details, stock source, close | `/admin/branches/{branch}` | `admin.branches.show` |
| Companies | New company | `/admin/companies/new` | `admin.companies.create` |
| Companies | One company | `/admin/companies/{company}` | `admin.companies.show` |
| Departments | New department | `/admin/departments/create` | `admin.departments.create` |
| Departments | Change a department | `/admin/departments/{department}/edit` | `admin.departments.edit` |
| Employees | New employee | `/admin/employees/create` | `admin.employees.create` |
| Employees | One employee | `/admin/employees/{employee}` | `admin.employees.show` |
| Roles & Permissions | What one role may do | `/auth/roles/{role}` | `auth.roles.show` |
| Users | New user | `/auth/users/create` | `auth.users.create` |
| Users | One user: role, branches, sign-in | `/auth/users/{user}` | `auth.users.show` |
| Integrations | Try the connection for other programs | `/my-business/connections/try` | `my-business.connections.try` |

## 5. Connections with other modules

**It gives to**

| Module | What |
|---|---|
| All modules | Rights, switches and settings decide what each person sees and may do |
| Sell and Money | VAT, fiscal receipts, currencies, numbers, slip layout |

**It gets from**

| Module | What |
|---|---|
| All modules | Changes go into *Audit Logs*; *System Check* compares stock and books |
| Sell, Buy, Money | Figures for the owner’s *Overview* |

## 6. Who sees what at first

An owner can change this under My business, *Roles & Permissions*. *Superuser* sees everything.

| Role | Entries |
|---|---|
| Admin | all except Tax Configuration, Fiscal Receipts, My Data, My Plan, Licence, Let SparesPro Help |
| Manager | Branches & Approvals, Business Information, Users, Business Capabilities, Business Rules, Currencies & Payment Methods, Document Numbering, All Settings, Import from Excel, Backups, Audit Logs, System Check |
| Cashier | none |
| Buyer | Import from Excel |
| Accountant | Currencies & Payment Methods, Document Numbering, Audit Logs, System Check |
| Workshop | none |
| Inventory Clerk | Import from Excel |
| Branch manager | Branches & Approvals |
| Mechanic | none |
| Outside accountant | none |
| Workshop tablet | none |

**Switches.** These entries only show when the business says yes under My business, *Business Capabilities*:

| Switch | At first | Entries |
|---|---|---|
| We have more than one company | off | Companies |
| Our receipts go to the tax office by themselves (fiscal receipts) | off | Fiscal Receipts |
| Other programs work together with SparesPro (webshop, accounting, reports) | off | Integrations |

## 7. Worth knowing when you rearrange

- The three look-alike overviews are now *Business Dashboard* (Home), *Business Today* (Reports) and *Branches & Approvals* (here).
- Approvals and Alerts live in Home.

## 8. All other routes

Buttons, files and lookups behind the screens. They never need a menu entry.

| Belongs to | Kind | Address | Route |
|---|---|---|---|
| Backups | save or do | `/admin/backups` | `admin.backups.store` |
| Backups | file or print | `/admin/backups/{file}/download` | `admin.backups.download` |
| Branches & Locations | save or do | `/admin/branches` | `admin.branches.store` |
| Branches & Locations | change | `/admin/branches/{branch}` | `admin.branches.update` |
| Branches & Locations | save or do | `/admin/branches/{branch}/main` | `admin.branches.main` |
| Branches & Locations | change | `/admin/branches/{branch}/toggle-status` | `admin.branches.toggle-status` |
| Email and SMS | change | `/admin/comms` | `admin.comms.update` |
| Companies | save or do | `/admin/companies` | `admin.companies.store` |
| Companies | change | `/admin/companies/{company}` | `admin.companies.update` |
| Companies | save or do | `/admin/companies/{company}/logo` | `admin.companies.logo` |
| Business Information | save or do | `/admin/company` | `admin.company.store` |
| Business Information | save or do | `/admin/company/logo` | `admin.company.logo` |
| Currencies & Payment Methods | save or do | `/admin/currencies/rates` | `admin.currencies.rates.store` |
| Currencies & Payment Methods | change | `/admin/currencies/ways` | `admin.currencies.ways.toggle` |
| Currencies & Payment Methods | save or do | `/admin/currencies/ways` | `admin.currencies.ways.store` |
| Currencies & Payment Methods | change | `/admin/currencies/{currency}/toggle` | `admin.currencies.toggle` |
| Departments | save or do | `/admin/departments` | `admin.departments.store` |
| Departments | goes on to another page | `/admin/departments/{department}` | `admin.departments.show` |
| Departments | change | `/admin/departments/{department}` | `admin.departments.update` |
| Departments | remove | `/admin/departments/{department}` | `admin.departments.destroy` |
| Departments | change | `/admin/departments/{department}/toggle-status` | `admin.departments.toggle-status` |
| Employees | save or do | `/admin/employees` | `admin.employees.store` |
| Employees | change | `/admin/employees/{employee}` | `admin.employees.update` |
| Employees | goes on to another page | `/admin/employees/{employee}/create-user` | `admin.employees.create-user` |
| Employees | goes on to another page | `/admin/employees/{employee}/edit` | `admin.employees.edit` |
| Employees | change | `/admin/employees/{employee}/toggle-status` | `admin.employees.toggle-status` |
| System Check | save or do | `/admin/health/post-opening-stock` | `admin.health.post-opening-stock` |
| System Check | save or do | `/admin/health/run` | `admin.health.run` |
| Sign-in and Safety | change | `/admin/password-policy` | `admin.password-policy.update` |
| Sign-in and Safety | change | `/admin/password-policy/work-account` | `admin.password-policy.work-account` |
| Sign-in and Safety | remove | `/admin/password-policy/work-account` | `admin.password-policy.work-account.destroy` |
| Sign-in and Safety | save or do | `/admin/password-policy/would-go` | `admin.password-policy.would-go` |
| Slip and Invoice Layout | change | `/admin/print-templates` | `admin.print-templates.update` |
| Other | file or print | `/admin/print/proof` | `admin.print.proof` |
| Other | other | `/system/settings` | `system.settings` |
| Sections | save or do | `/admin/sections` | `admin.sections.store` |
| Sections | change | `/admin/sections/{section}` | `admin.sections.update` |
| Sections | remove | `/admin/sections/{section}` | `admin.sections.destroy` |
| Document Numbering | change | `/admin/sequences/{sequence}` | `admin.sequences.update` |
| All Settings | change | `/admin/settings` | `admin.settings.update` |
| All Settings | remove | `/admin/settings/override` | `admin.settings.revert` |
| Business Capabilities | change | `/admin/what-we-do` | `admin.business-profile.update` |
| Roles & Permissions | save or do | `/auth/roles` | `auth.roles.store` |
| Roles & Permissions | change | `/auth/roles/{role}` | `auth.roles.update` |
| Roles & Permissions | remove | `/auth/roles/{role}` | `auth.roles.destroy` |
| Users | save or do | `/auth/users` | `auth.users.store` |
| Users | change | `/auth/users/{user}` | `auth.users.update` |
| Users | save or do | `/auth/users/{user}/let-in` | `auth.users.let-in` |
| Users | save or do | `/auth/users/{user}/sign-out` | `auth.users.sign-out` |
| Users | change | `/auth/users/{user}/toggle-status` | `auth.users.toggle-status` |
| Users | save or do | `/auth/users/{user}/two-step-off` | `auth.users.two-step-off` |
| Users | save or do | `/auth/users/{user}/unlock` | `auth.users.unlock` |
| Integrations | save or do | `/my-business/connections/files` | `my-business.connections.files.store` |
| Integrations | save or do | `/my-business/connections/files/look` | `my-business.connections.files.look` |
| Integrations | save or do | `/my-business/connections/files/{file}/run` | `my-business.connections.files.run` |
| Integrations | save or do | `/my-business/connections/files/{file}/switch` | `my-business.connections.files.switch` |
| Integrations | save or do | `/my-business/connections/keys` | `my-business.connections.keys.store` |
| Integrations | save or do | `/my-business/connections/keys/{key}/stop` | `my-business.connections.keys.stop` |
| Integrations | save or do | `/my-business/connections/messages` | `my-business.connections.messages.store` |
| Integrations | save or do | `/my-business/connections/messages/{hook}/switch` | `my-business.connections.messages.switch` |
| Integrations | save or do | `/my-business/connections/messages/{hook}/test` | `my-business.connections.messages.test` |
| Integrations | save or do | `/my-business/connections/sent/{delivery}/again` | `my-business.connections.messages.again` |
| My Data | save or do | `/my-business/data` | `my-business.data.download` |
| Fiscal Receipts | save or do | `/my-business/fiscal/connect` | `my-business.fiscal.connect` |
| Fiscal Receipts | save or do | `/my-business/fiscal/retry` | `my-business.fiscal.retry` |
| Fiscal Receipts | file or print | `/my-business/fiscal/sample` | `my-business.fiscal.sample` |
| Fiscal Receipts | save or do | `/my-business/fiscal/start` | `my-business.fiscal.start` |
| Fiscal Receipts | save or do | `/my-business/fiscal/who` | `my-business.fiscal.who` |
| Licence | save or do | `/my-business/licence` | `my-business.licence.store` |
| My Plan | save or do | `/my-business/plan` | `my-business.plan.change` |
| My Plan | save or do | `/my-business/plan/addons` | `my-business.plan.addon` |
| My Plan | remove | `/my-business/plan/addons/{item}` | `my-business.plan.addon-remove` |
| My Plan | save or do | `/my-business/plan/cancel` | `my-business.plan.cancel` |
| My Plan | save or do | `/my-business/plan/code` | `my-business.plan.code` |
| My Plan | file or print | `/my-business/plan/invoices/{invoice}` | `my-business.plan.invoice` |
| My Plan | save or do | `/my-business/plan/keep` | `my-business.plan.keep` |
| Business Rules | change | `/my-business/rules` | `my-business.rules.update` |
| Business Rules | save or do | `/my-business/rules/steps` | `my-business.rules.steps.store` |
| Business Rules | remove | `/my-business/rules/steps/{step}` | `my-business.rules.steps.destroy` |
| First Steps | save or do | `/my-business/setup` | `my-business.setup.later` |
| Let SparesPro Help | save or do | `/my-business/support` | `my-business.support.allow` |
| Let SparesPro Help | remove | `/my-business/support/{visit}` | `my-business.support.stop` |
