# Subscription Business Rules

## 1. Plans

The initial business profile specifies three subscription models:

| Plan code | Plan name | Price per 30-day cycle* | Grams per delivery | Deliveries per cycle | Varieties per delivery |
|---|---|---:|---:|---:|---:|
| BASICS | Nirmal Basics | ₹1,499 | 50 g | 4 | 4 |
| HEALTH | Nirmal Health | ₹2,499 | 100 g | 4 | 4 |
| PERSONALIZED | Nirmal Personalized | ₹3,499 | 200 g | 4 | 4 |

`*` The listed price is the charge for one 30-day cycle. Whether it includes applicable taxes or delivery charges is **pending commercial confirmation**. Do not present the price as inclusive until confirmed.

## 2. Weight basis

**Confirmed:** Plan weight is per delivery.

Therefore, nominal cycle quantities are:

| Plan | Quantity per delivery | Four-delivery cycle total |
|---|---:|---:|
| Nirmal Basics | 50 g | 200 g |
| Nirmal Health | 100 g | 400 g |
| Nirmal Personalized | 200 g | 800 g |

The plan weight is modelled as the total quantity for a delivery across its four selected varieties. The allocation for each variety is stored separately in `subscription_cycle_varieties.grams_per_delivery`.

**Provisional implementation assumption (not owner-confirmed):** Split the plan total equally across the four varieties. For example, 100 g total means 25 g per variety. Keep the allocation strategy configurable so custom allocation can be added later. Validate that the four allocations sum exactly to the plan's total grams per delivery.

**Open decision:** Equal versus custom variety allocation. Equal allocation is only the provisional initial implementation.

## 3. Variety selection

**Confirmed:** Customer selects four distinct microgreens for a subscription cycle, and all four selected varieties are included in each of the four deliveries.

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

A customer should be able to choose a different set for a later subscription cycle. Existing cycle selections must not be overwritten when a subsequent cycle is created.

## 4. 30-day cycle and manual renewal

**Confirmed:** A subscription represents the ongoing customer relationship. Each cycle represents one separately paid entitlement.

- Each paid cycle has a fixed 30-day billing period.
- A cycle has a sequential `cycle_number` within its subscription.
- A cycle snapshots the plan name, price, currency, grams per delivery, number of deliveries and varieties.
- Each paid cycle includes exactly four deliveries, and each delivery contains the four varieties selected for that cycle.
- A fifth delivery is never included in the previous cycle. Additional deliveries require a new cycle.
- Different varieties can be selected for a subsequent cycle.
- The customer makes a separate payment for each new cycle.
- Do not create an automatic Razorpay subscription or mandate as part of the manual-billing model.
- A cycle row may exist in `awaiting_payment` for checkout. It becomes paid, and its 30-day period starts, only after its payment is verified by the backend.
- A renewal reminder may be sent before the next cycle is due, but the customer must initiate the payment.
- Preserve historical cycle selections and purchase-time snapshots when a subsequent cycle is created.

### 4.1 Fixed 30-day billing period

**Confirmed:** Billing uses exactly 30 consecutive local calendar dates in `Asia/Kolkata`. It does not use calendar-month addition or month-end clamping.

- The verified payment timestamp is stored in UTC as `paid_at`.
- Convert `paid_at` to `Asia/Kolkata` before deriving the billing date.
- `period_start_on` = successful payment date in `Asia/Kolkata`.
- `period_end_on` = `period_start_on` + 29 calendar days, inclusive.
- `next_cycle_due_on` = latest successful payment date + 30 calendar days.
- Each successful renewal payment establishes a fresh 30-day billing period.
- The date when the customer books or creates a checkout is not the billing reference. Only a successful verified payment is the reference.
- Each paid cycle keeps its own full 30-day nominal range. Early renewal may make successive nominal ranges overlap.

| Payment date | Period end (day 30) | Next cycle due |
|---|---|---|
| 2026-11-30 | 2026-12-29 | 2026-12-30 |
| 2027-01-31 | 2027-03-01 | 2027-03-02 |
| 2028-01-31 | 2028-02-29 | 2028-03-01 |
| 2027-03-31 | 2027-04-29 | 2027-04-30 |

A payment on 31 January is not special. It receives the same 30-day period as any other date.

### 4.2 Renewal eligibility

**Confirmed:** Cycle completion is determined by fulfilment of all four deliveries, not by reaching Day 30.

- The customer can renew immediately after the fourth delivery of the current cycle is completed, even before Day 30.
- Unused days are not carried forward, credited or added to the new cycle. The new cycle starts a fresh 30-day period from its own verified payment date.
- The previous cycle's `period_end_on` is never shortened. Successive cycles' nominal calendar date ranges may therefore overlap.
- That overlap is informational only. It does not create overlapping delivery entitlements or extend the previous cycle.
- Do not create a new cycle while any delivery from the preceding cycle remains incomplete.
- A delayed, already-paid delivery must still be fulfilled after Day 30. Do not expire an outstanding paid delivery because the billing period ended.
- `period_end_on` is informational. It does not determine entitlement completion and must not stop fulfilment.

Example: all four deliveries finish on 20 December and renewal payment succeeds the same day, while the previous cycle's day 30 is 25 December. The new cycle starts on 20 December and its day 30 is 18 January. The two nominal date ranges overlap from 20 December to 25 December. That overlap is informational; the new cycle adds no extra delivery entitlement, and the previous cycle still has exactly its four deliveries.

### 4.3 Cycle date semantics

- `booking_at` — server-generated booking timestamp in UTC.
- `paid_at` — successful payment confirmation timestamp in UTC.
- `period_start_on` — successful payment date in `Asia/Kolkata`.
- `period_end_on` — `period_start_on` + 29 calendar days, inclusive. Informational only.
- `next_cycle_due_on` — latest successful payment date + 30 calendar days.
- Successive cycles' nominal date ranges may overlap after early renewal. Overlap is informational and creates no extra delivery entitlement.
- Renewal eligibility — completion of all four deliveries, not merely reaching `next_cycle_due_on`.
- A new cycle's verified payment date becomes its new billing reference.

## 5. 30-Day Subscription Lifecycle — Day-by-Day Journey

### 5.1 Two independent timelines

- **Billing timeline:** starts on successful verified payment and lasts 30 local calendar days.
- **Delivery timeline:** starts on the first scheduled delivery date and has four deliveries, each seven days apart.

The first delivery is not necessarily on billing Day 1. Delivery dates can extend beyond billing Day 30. Billing never shortens the delivery schedule, and the delivery schedule never extends billing.

### 5.2 Day-wise billing timeline

| Billing day | What happens |
|---|---|
| Day 1 | Successful payment is verified. The 30-day billing cycle begins and `period_start_on` is set. |
| Day 2 | Billing day 2 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 3 | Billing day 3 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 4 | Billing day 4 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 5 | Billing day 5 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 6 | Billing day 6 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 7 | Billing day 7 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 8 | Billing day 8 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 9 | Billing day 9 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 10 | Billing day 10 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 11 | Billing day 11 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 12 | Billing day 12 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 13 | Billing day 13 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 14 | Billing day 14 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 15 | Billing day 15 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 16 | Billing day 16 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 17 | Billing day 17 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 18 | Billing day 18 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 19 | Billing day 19 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 20 | Billing day 20 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 21 | Billing day 21 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 22 | Billing day 22 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 23 | Billing day 23 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 24 | Billing day 24 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 25 | Billing day 25 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 26 | Billing day 26 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 27 | Billing day 27 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 28 | Billing day 28 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 29 | Billing day 29 of 30. A delivery happens only if one of the four persisted delivery dates falls today. |
| Day 30 | Final day of the 30-day billing period. `period_end_on` is reached. Outstanding paid deliveries remain valid and must still be fulfilled. |

### 5.3 Independent delivery milestones

| Delivery | Scheduled date |
|---|---|
| Delivery 1 | First confirmed delivery date |
| Delivery 2 | Delivery 1 + 7 days |
| Delivery 3 | Delivery 1 + 14 days |
| Delivery 4 | Delivery 1 + 21 days |

These dates are delivery-relative, not fixed billing-day numbers. Delivery 1 may fall on any billing day, so later deliveries can extend beyond Day 30.

### 5.4 Subscription and renewal flow

```mermaid
flowchart TD
    A[Customer chooses plan and four distinct microgreens] --> B[Customer chooses Morning or Evening window]
    B --> C[Server generates booking timestamp]
    C --> D[First delivery date calculated from scheduling rules]
    D --> E[Delivery 2, 3 and 4 set at 7-day intervals]
    E --> R1[Check availability for all four date/window slots]
    R1 --> R2[Reserve all four slots transactionally]
    R2 --> R3[Create pending delivery placeholders]
    R3 --> F[Customer completes Razorpay checkout]
    F --> G{Backend verifies payment?}
    G -- No --> H[Cycle stays awaiting payment or expires; release pending placeholders]
    G -- Yes --> I[Successful payment starts the 30-day billing cycle]
    I --> ACT[Activate the four pending deliveries]
    ACT --> J[Four paid deliveries fulfilled on their saved dates]
    J --> K{All four deliveries completed?}
    K -- Yes --> L[Renewal eligible immediately, even before Day 30]
    K -- No --> M{Day 30 reached?}
    M -- No --> J
    M -- Yes --> N[Billing period ends; keep fulfilling outstanding paid deliveries and block renewal]
    N --> J
    L --> O[Customer pays for a new cycle manually]
    O --> P[Backend verifies the new payment]
    P --> Q[Fresh 30-day cycle starts from the new payment date]
```

The diagram shows one billing timeline and one delivery timeline. Renewal becomes possible when delivery four completes, not automatically on Day 31. A cycle with incomplete deliveries stays open for fulfilment and blocks renewal.

## 6. Subscription status guidance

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

Cycle completion is measured by fulfilled deliveries, not by Day 30. Do not move a subscription to `expired` while a paid delivery remains incomplete.

Keep subscription lifecycle and individual cycle lifecycle separate.

## 7. One-time orders

The business profile mentions one-time purchases as a planned part of the business model. They are not included in the initial subscription schema in this pack. Implement one-time orders as a separate order domain later, rather than forcing them into subscription-cycle tables.

## 8. Provisional implementation assumptions

These items are engineering assumptions, not owner-confirmed business rules:

- Plan weight is the total grams per delivery across the four varieties.
- Initial allocation splits the total equally across the four varieties. Keep the strategy configurable and validate that allocations sum to the plan total.
- Exactly 12:00 PM is treated as the after-cutoff branch in the initial implementation. See `delivery-scheduling.md`; owner confirmation is pending.
- Slot reservation expiry is configuration. The exact duration is an open decision.
- Taxes and delivery charges stay separate from the plan base price until commercial confirmation. Do not state that plan prices include them.
