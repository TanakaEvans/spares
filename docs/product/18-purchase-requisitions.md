# 18. Purchase requisitions

> **Approved by the owner on 2026-12-23, with the advised answers of §18.11, and built the same day.** Tasks: [tasks/26](../tasks/26-purchase-requisitions.md). This replaces spec [3.1](../modules/03-purchasing-procurement/3.1-purchase-requisitions.md) where the two differ (§18.10).

## 18.1 What was missing
Under Buy, *Purchase Requisitions* was a list the system worked out by itself: parts that a workshop job or a customer order waits for. Nobody could write a requisition, so a storeman or cashier who saw that something must be bought had nowhere to say it.

## 18.2 What we make
Somebody asks, somebody with authority says yes, the buyer orders, the goods come in, and the person who asked can see where it is.

```
Requisition ──► Approval ──► What to Order ──► Purchase order(s) ──► Goods received ──► Invoice, payment
 PR-…            yes / no     choose supplier    one per supplier      (as today)          (as today)
```

**One list, three sources.** *Purchase Requisitions* shows everything somebody asked for. *Asked by* says where it comes from:

| Source | How it gets there | Changes? |
|---|---|---|
| Workshop job | a part the job misses | stays as it is, by itself |
| Customer order | a part the customer ordered and we do not have | stays as it is, by itself |
| **Requisition** | a person writes it: *New requisition* | **new** |

We make no second document for jobs and customer orders: the job card or order is already the request, and typing it again would order it twice. Parts that run low stay on *What to Order* and do not become requisitions by themselves.

## 18.3 Who may do what

| Role | Ask | See | Say yes | Order |
|---|---|---|---|---|
| Cashier, Workshop | yes | their own | no | no |
| Inventory Clerk | yes | their own | no | yes, on *What to Order* (they could already) |
| Buyer | yes | all of their branches | no (decision 1) | yes |
| Manager, Branch manager, Superuser | yes | all of their branches | yes | yes |

Two new lines on the roles page: *Ask for parts to be bought, and see what they asked for* and *Approve purchase requisitions*. Everybody's requisitions (`purchasing.requisitions.all`) come with *See orders and deliveries*. Costs are shown only to people who may see cost. A draft is seen only by who wrote it.

## 18.4 Screens

**The list** (`purchasing.requisitions.index`, same place in the menu). Views: *To order* · *Waiting for approval* · *Ordered, still to come* · *Done* · *All*. Search, dates and CSV as on every list. Who sees only their own starts at *All of mine*. Main button: **New requisition**. The menu entry shows how many approved requisitions wait to be ordered.

**New requisition.** Branch, *Needed by* (optional), *Urgent* (tick), *What is it for?* (short text), and lines: part and how many. While typing, a line says what is on the shelf, and warns when the part is **already on order or already asked for**. *Send* or *Save for later*. A part that is not in the parts list must be added there first.

**The requisition.** Number, status, who asked, lines, and per line: asked, ordered, received, and a link to the order. Also who said yes or no, when and why. Buttons by status: *Send*, *Take back*, *Order these*, *Cancel*, *Print*.

**What to Order** gets a third block, *Staff asked for these*, beside cars and customers. Supplier, cost and quantity are chosen there, as today. This stays the one place where needs become orders.

**Home.** *Ask for parts* becomes a button for Cashier, Workshop and Inventory Clerk.

## 18.5 Statuses

| On the screen | Means | Next |
|---|---|---|
| Saved for later | not sent | send, change, cancel |
| Waiting for approval | sent | yes, no, take back |
| Not approved | no, with a reason | change and send again, or cancel |
| Approved | may be ordered | order, cancel |
| Partly ordered / Ordered | on supplier orders | receive |
| Done | everything came in, or the rest was cancelled | – |
| Cancelled | stopped before anything was ordered | – |

*Partly ordered*, *Ordered* and *Done* are worked out from the orders, never typed, so they cannot be wrong. When an order is cancelled, its lines go back to *To order* by themselves.

## 18.6 Rules
1. **Approval** is a new rule on the Rules page: *A purchase requisition above {value} waits for approval.* It uses the same approvals, steps and stand-ins as supplier orders. The value starts at 0, so every requisition waits, except from somebody who may say yes themselves.
2. A line whose cost is not known always waits for approval, whatever the value. The approver is told. A no needs a reason.
3. **A yes to a requisition is not a yes to a large order.** The rule for supplier orders is still asked when it is ordered (`PlaceOrder`).
4. After *Send* it cannot be changed. *Take back* makes it a draft again and stops the question.
5. The buyer may order less, or from several suppliers. What is left stays open. A line is never ordered above what was approved, except to fill a whole box or drum.
6. Only approved lines reach *What to Order*. The server checks this, not only the screen.
7. An inactive part cannot be sent or ordered; a replaced part offers its new number.
8. The person who asked gets a message on yes, no, ordered and arrived. Goods go to the shelf; they are not kept aside.
9. Every change is in *Who changed what*. Nothing here posts to the books: stock and accounts change only when goods come in.

## 18.7 Must every order start with a requisition?
A second new rule: *Orders to suppliers are made only from a requisition, a job, a customer order or a part that runs low.* When it is on, *New order* is hidden and refused, and the screen sends people to *What to Order*. **Starts off** (decision 2).

## 18.8 How it is built
- Tables `purchase_requisitions` (number, branch, asked by, needed by, urgent, what for, status, sent at, estimated total, who answered) and `purchase_requisition_lines` (part, quantity, estimated cost). `status` holds only what a person decided (draft, waiting, declined, approved, closed, cancelled); `PurchaseRequisition::state()` works out the rest. New column `purchase_order_lines.requisition_line_id`, beside `job_part_id` and `customer_line_id`. Numbers come from the series `purchase_requisition` (PR), which exists already.
- `RequisitionService` does all the work: save, send, take back, cancel, and what is still to order. `ReorderService::forRequests()` feeds *What to Order*; `createOrders()` keeps making the orders.
- Rule `requisition` in `config/business_rules.php`; `ApprovalService::carryOut()` approves it.
- What was asked for by staff counts once: on the way for *What to Order* and *Top up branches* when it is ordered (`BranchNeeds`).
- Two buyers at once: `idsBehind()` runs before the transaction, so the lock is its first read; otherwise MySQL shows the orders as they were before the wait.
- A part that runs low counts what staff asked for (`staff_asked`), so it is not bought twice.
- Without *We keep parts on our own shelves* there is no *What to Order*, so *New requisition* is hidden too.
- Branch scope, permissions, guide, search and the many-businesses rules as for every feature.

## 18.9 Left for later
Asking for a part that is not in the parts list · requests from a phone · an order for another branch to send it instead of buying · a report on how long requests take · comparing prices inside the requisition.

## 18.10 What changes against the old spec 3.1
- Requisitions from parts that run low are **not** made by themselves: that was removed on purpose on 2026-12-22, because *What to Order* does it.
- Job and customer needs keep their own record; 3.1 wanted a copy as a requisition.
- *Normal / urgent / critical* becomes one tick, *Urgent*.
- [17 §17.4](17-inner-menus.md) stays true for jobs. Its words "not a second purchasing system" still hold: there is one list and one place to order.

## 18.11 Decisions of the owner (2026-12-23: as advised)

| # | Question | Our advice |
|---|---|---|
| 1 | Who says yes to a requisition? | **Managers and the owner.** A buyer who approves and orders alone is no control. The owner can still give a buyer the permission. |
| 2 | Must every order start with a requisition? | **Not at first.** Leave the switch off, and turn it on when staff are used to requisitions. |
| 3 | Does every requisition wait, or only above an amount? | **Every one** (value 0). Raise it when that is too slow. |
