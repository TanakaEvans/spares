# Loading Your Data

Instead of typing thousands of parts by hand, load them from a spreadsheet. One sheet can carry your parts, prices, quantities, costs, bins and suppliers all at once.

Find it at [**My business → Load from Excel**](route:imports.index). It's also a card on the module dashboard.

## The golden rule

Every upload matches rows on their **number** (part number, supplier number, customer number). So if you upload a corrected sheet later, it **fixes** the existing records — it never makes duplicates. Upload as often as you like.

## What you can load

| Sheet                   | What it does |
|-------------------------|--------------|
| **Parts & Stock**       | Create parts, set prices, post opening stock, put parts on shelves, link suppliers — all in one pass |
| **Suppliers**           | Your supplier list with contact and terms |
| **Customers**           | Your customer list with terms, credit limit, price list |
| **Supplier Catalogue**  | A wholesaler's whole parts listing under one supplier (no prices/costs expected) |

## 1. Parts & Stock (do this one first)

This single sheet creates each part, prices it, loads its opening stock, puts it in a shelf and links its supplier.

1. On the page, find the **Parts & Stock** card and click **Download template**.
2. Open the template in Excel. One row per part. The columns:
   - **Part Number** and **Description** are required.
   - **Cost Price (excl VAT)** — needed if you're loading a quantity.
   - **Selling Price** — fill either the incl-VAT or excl-VAT column. Leave both blank and the till prices it **automatically** at *cost × (1 + default markup)*.
   - **Qty On Hand** — how many you have right now.
   - **Shelf**, **Lowest quantity**, **Reorder Qty**, **Supplier** — optional but useful.
3. Save (Excel .xlsx or CSV both work).
4. Back on the Load from Excel page, click **Upload Parts & Stock** and drop your file in.
5. The system shows **which column maps to which field** — check, fix anything wrong, **Upload**.
6. You land on a **results page** — created, updated, skipped. Any skipped row lists its reason; fix the sheet and upload again.

## 2. Post opening stock to the books

Loading quantities puts stock on the shelf. One more click records its **value** in the accounts so the books match the shelf.

1. On the page, read the **Opening stock** banner — shelf value vs the Inventory account.
2. If they differ, click **Post opening stock to the books**. System check stays green.

## 3. Suppliers and Customers

Same three steps (download template → fill in Excel → upload). Leave the number blank and the system assigns one.

## 4. Supplier catalogue

Use this for a wholesaler's whole product list — thousands of lines, usually no prices or costs. The wizard matches their category labels to our part types through a translation file and reports anything it couldn't classify.

> Export back out: any list (Customers, Parts, Suppliers, Stock) → **Export** button, top right, CSV or PDF.

## What happens next

- Parts loaded → search them at the till ([sales guide](guide:sales)) and in [Stock](route:inventory.parts.index).
- Opening stock posted → System check 9/9 green ([system-admin guide](guide:system-admin)).
- Suppliers loaded → order from them under [purchasing guide](guide:purchasing).
- Customers loaded → sell to them on account ([customers guide](guide:customers)).
