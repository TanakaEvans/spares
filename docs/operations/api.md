# API guide, version 1

For whoever connects another program with SparesPro. The owner makes a key under *My business › Connections*. Spec: [10.16](../modules/10-system-administration/10.16-connections.md).

## The basics
- Address: `https://<shop>/api/v1/…`. JSON in, JSON out.
- Send the key with every call: `Authorization: Bearer sp_…`. Never put it in a web page or an app: it belongs on your server.
- Amounts are text with two decimals in the currency of the books (`"1250.00"`), before VAT where the name says so. Days are `2026-12-23`; moments are ISO 8601.
- We may add fields at any time. We never rename or remove one in version 1. Ignore what you do not know.

```
curl -H "Authorization: Bearer sp_…" https://<shop>/api/v1/me
```

## Lists
Answer: `{"data": [...], "next_after": 812}`. Call again with `?after=812` until `next_after` is `null`.
`limit` (1 to 200, normally 50) and `changed_since=2026-12-23T08:00:00+02:00` work on every list: read everything once, then ask only for what changed.

## What there is

| Call | May | Also |
|------|-----|------|
| `GET me` | any key | which branches and rights the key has |
| `GET parts`, `parts/{id}` | `parts.read` | `number`, `barcode`, `search` |
| `GET stock` | `stock.read` | `part_id`, `part_number`, `branch`. `free` = on hand less kept aside |
| `GET prices` | `prices.read` | `customer_id`, `part_ids=1,2,3`, `branch`. The price this customer pays today; `from` is `price_list`, `cost_plus`, `special` or `no_price`. `changed_since` looks at the part, not the price: use the message `price.changed` |
| `PUT prices` | `prices.write` | `{"price_list": "Retail", "prices": [{"part_number": "…", "price_before_vat": 120}]}`, at most 500 |
| `GET customers`, `customers/{id}` | `customers.read` | `number`, `email` |
| `POST customers`, `PATCH customers/{id}` | `customers.write` | a high credit limit may wait for a yes: `credit_limit_waits` |
| `GET orders`, `orders/{id}` | `orders.read` | `customer_id`, `number`, `from`, `to`, `branch` |
| `POST orders` | `orders.write` | keeps the stock aside |
| `GET invoices`, `invoices/{id}` | `invoices.read` | returns too (`type: credit_note`) |
| `POST invoices` | `invoices.write` | takes the stock and posts to the books |
| `GET payments`, `POST payments` | `payments.read`, `payments.write` | without `invoices` the oldest are paid first |

`branch` is the code of a branch. Left out: when reading all branches of the key, when writing the first one.

## Making an order or invoice

```
POST /api/v1/orders
Idempotency-Key: WEB-1001

{"customer_id": 41, "order_number": "WEB-1001",
 "lines": [{"part_number": "GDB3425", "quantity": 2}]}
```

- **No price.** SparesPro works it out as the till does. Ask `GET prices` first to show it.
- **`Idempotency-Key` is needed** on every `POST`: your own number. Did the answer get lost? Send exactly the same again with the same key: you get the first answer (`Idempotent-Replay: true`) and nothing is made twice.
- An invoice goes on account, unless you send `"payments": [{"method": "eft", "amount": 230, "reference": "…"}]` (`card`, `eft` or `account`) that adds up to the total with VAT. No cash. An invoice cannot be changed afterwards.

## When it does not work
`{"error": {"code": "refused", "message": "…"}}`. The message is for people; use the code and the status.

| Status | Code | |
|---|---|---|
| 400 | `no_idempotency_key` | |
| 401 | `no_key` | unknown, stopped or too old |
| 403 | `not_allowed`, `shop_stopped` | |
| 404 | `not_found` | also when it belongs to a branch the key may not see |
| 409 | `idempotency_key_used` | same key, other content |
| 422 | `wrong_input` (with `fields`), `refused`, `unknown_part`, `unknown_branch` | nothing was made |
| 429 | `too_many_calls` | wait `Retry-After` seconds |
| 500 | `fault` | send the same again later |

## Messages to you (webhooks)
We `POST` to your address: `{"id", "event", "at", "branch", "data"}`. `data` looks as in the API.

- Answer with 2xx within 10 seconds; do the work afterwards. Otherwise we try again after 1, 5, 30 minutes, 2, 6, 12 and 24 hours.
- The same message can come twice, and messages can come in another order: look at `id`, and read the record again when order matters.
- Check that it is from us, with your secret:

```php
[$t, $v1] = sscanf($_SERVER['HTTP_SPARESPRO_SIGNATURE'], 't=%d,v1=%s');
$good = hash_equals(hash_hmac('sha256', $t.'.'.file_get_contents('php://input'), $secret), $v1) && abs(time() - $t) < 300;
```
