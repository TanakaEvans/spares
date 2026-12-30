# About this page

Load from Excel is where you load the business's real records from a spreadsheet instead of typing them one by one. Download a template, fill it in Excel, upload the file, check the columns, done.

## The steps
1. **Parts & Stock** — one row per part: number, description, cost, selling price, quantity on hand, bin, and supplier. This single sheet creates the parts, prices them on the Retail list, loads opening stock, places it in bins and links each part's preferred supplier.
2. **Parts (catalogue only)** — parts without quantities.
3. **Supplier Catalogue** — a wholesaler's whole product listing as they send it (item code, category, application, spec, unit). Every item becomes a searchable part linked to that supplier, filed in the right category, with its part type added to the description ("CONTROL ARM - HYU I10 09- LH"). Upload next month's list to update it; tick *full list* to flag lines they've dropped as discontinued. Then use Parts & Stock to add your quantities and prices to the same part numbers.
4. **Suppliers** — who you buy from. Leave the number blank and one is assigned.
5. **Customers** — account customers and regulars. Walk-in cash sales need no record.

## Good to know
- **Re-uploading corrects, never duplicates.** Rows match on part / supplier / customer number, so fix a sheet and upload it again.
- **Stock needs a cost.** A row with a quantity but no cost price is skipped and listed on the results page — the cost is what the stock is worth in your books.
- **Prices can be entered incl. or excl. VAT** — fill whichever column you have; the system stores the VAT-exclusive price.
- **Post opening stock to the books** after a stock upload: the banner on this page shows shelf value vs the Inventory account and posts the difference with one click.
- Every upload is logged under *Recent uploads* with who did it and which rows were skipped.

## Related
- [Stock on hand](route:inventory.stock.index) · [Parts](route:inventory.parts.index) · [Suppliers](route:suppliers.index) · [Customers](route:customers.index) · [System check](route:admin.health)
