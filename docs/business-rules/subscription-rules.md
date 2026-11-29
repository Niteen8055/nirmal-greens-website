# Subscription Business Rules

## 1. Plans

The initial business profile specifies three subscription models:

| Plan code | Plan name | Price per monthly cycle* | Grams per delivery | Deliveries per cycle | Varieties per delivery |
|---|---|---:|---:|---:|---:|
| BASICS | Nirmal Basics | ₹1,499 | 50 g | 4 | 4 |
| HEALTH | Nirmal Health | ₹2,499 | 100 g | 4 | 4 |
| PERSONALIZED | Nirmal Personalized | ₹3,499 | 200 g | 4 | 4 |

`*` The architecture treats the listed price as the charge for one monthly cycle. Confirm the commercial interpretation before activating checkout.

## 2. Weight basis

**Confirmed:** Plan weight is per delivery.

Therefore, nominal cycle quantities are:

| Plan | Quantity per delivery | Four-delivery cycle total |
|---|---:|---:|
| Nirmal Basics | 50 g | 200 g |
| Nirmal Health | 100 g | 400 g |
| Nirmal Personalized | 200 g | 800 g |

The plan weight is modelled as the total quantity for a delivery across its four selected varieties. The allocation for each variety is stored separately in `subscription_cycle_varieties.grams_per_delivery`.

**Pending confirmation:** Whether each variety receives an equal quantity or whether the customer/admin can specify a different split. The application must validate that the four allocations sum to the plan's total grams per delivery.

## 3. Variety selection

**Confirmed:** Customer selects four distinct microgreens for a monthly cycle, and all four selected varieties are included in each of the four deliveries.

Example:

- Broccoli
- Pink Radish
- Mustard
- Sunflower

This produces:

- Four selection records in `subscription_cycle_varieties`.
- Four delivery records in `deliveries`.
- Four `delivery_items` records per delivery.
- Sixteen delivery-item records across the cycle.

A customer should be able to choose a different set for a later monthly cycle. Existing cycle selections must not be overwritten when a subsequent cycle is created.

## 4. Monthly cycle and manual renewal

A subscription represents the ongoing customer relationship. A cycle represents one paid monthly entitlement.

- A cycle has a sequential `cycle_number` within its subscription.
- A cycle snapshots the plan name, price, currency, grams per delivery, number of deliveries and varieties.
- The customer makes a separate payment for each new cycle.
- Do not create an automatic Razorpay subscription or mandate as part of the manual-billing model.
- A new cycle moves to the paid/scheduled lifecycle only after backend-verified payment success.
- A renewal reminder may be sent before the next cycle is due, but the customer must initiate the payment.

**Pending confirmation:** Define the exact `period_start_on`, `period_end_on` and `next_cycle_due_at` policy. Options include anchoring the cycle to payment date or to its first delivery date. The selected policy must prevent overlapping cycles and must account for the four weekly deliveries.

## 5. Subscription status guidance

Suggested subscription statuses:

- `pending` — subscription created but the first cycle is not yet paid.
- `active` — at least one current paid cycle is being fulfilled.
- `payment_due` — the next manual renewal is due.
- `paused` — temporarily suspended by an authorised customer/admin workflow.
- `cancelled` — no future cycles should be created.
- `expired` — subscription has ended under the configured business policy.

Suggested cycle statuses:

- `awaiting_payment`
- `paid`
- `scheduled`
- `active`
- `completed`
- `cancelled`
- `payment_expired`

Keep subscription lifecycle and individual cycle lifecycle separate.

## 6. One-time orders

The business profile mentions one-time purchases as a planned part of the business model. They are not included in the initial subscription schema in this pack. Implement one-time orders as a separate order domain later, rather than forcing them into subscription-cycle tables.
