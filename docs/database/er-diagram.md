# Database Entity Relationship Diagram

The diagram below covers the core Nirmal Greens business tables. Laravel framework tables and Spatie RBAC tables are omitted for readability.

```mermaid
erDiagram
    USERS ||--o{ CUSTOMER_ADDRESSES : has
    USERS ||--o{ SUBSCRIPTIONS : owns
    USERS ||--o| NOTIFICATION_PREFERENCES : configures

    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTIONS : selected
    SUBSCRIPTIONS ||--o{ SUBSCRIPTION_CYCLES : contains
    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTION_CYCLES : snapshots

    SUBSCRIPTION_CYCLES ||--|{ SUBSCRIPTION_CYCLE_VARIETIES : selects
    MICROGREENS ||--o{ SUBSCRIPTION_CYCLE_VARIETIES : selected_as

    SUBSCRIPTION_CYCLES ||--|{ DELIVERIES : generates
    DELIVERY_SLOTS ||--o{ DELIVERIES : reserves
    CUSTOMER_ADDRESSES ||--o{ DELIVERIES : snapshot_source
    USERS ||--o{ DELIVERIES : assigned_to

    DELIVERIES ||--|{ DELIVERY_ITEMS : contains
    SUBSCRIPTION_CYCLE_VARIETIES ||--o{ DELIVERY_ITEMS : fulfils
    CULTIVATION_BATCHES ||--o{ DELIVERY_ITEMS : supplies
    MICROGREENS ||--o{ CULTIVATION_BATCHES : grown_as

    DELIVERY_WINDOWS ||--o{ DELIVERY_SLOTS : defines

    USERS ||--o{ PAYMENT_TRANSACTIONS : pays
    SUBSCRIPTIONS ||--o{ PAYMENT_TRANSACTIONS : billed
    SUBSCRIPTION_CYCLES ||--o{ PAYMENT_TRANSACTIONS : charged_for
    PAYMENT_TRANSACTIONS ||--o{ PAYMENT_WEBHOOK_EVENTS : receives

    USERS ||--o{ NOTIFICATION_OUTBOX : receives
```

## Relationship cardinality and business meaning

| Relationship | Expected cardinality |
|---|---|
| User → customer addresses | One-to-many |
| User → subscriptions | One-to-many |
| Subscription plan → subscriptions | One-to-many |
| Subscription → cycles | One-to-many |
| Cycle → selected varieties | Exactly four for a valid paid cycle |
| Cycle → deliveries | Exactly four for a valid paid cycle |
| Delivery → delivery items | Exactly four for a valid delivery |
| Cycle variety → delivery items | One item per delivery; normally four per cycle |
| Delivery window → dated slots | One-to-many |
| Delivery slot → deliveries | One-to-many, bounded by capacity |
| Cycle → payment attempts | One-to-many |
| Payment transaction → webhook events | One-to-many (related webhook records) |

## Implementation notes

- The exact-four relationships are business invariants, not expressible as ordinary foreign keys alone. Enforce them in transactional application services and test them.
- `subscription_cycle_varieties` represents customer choices for the whole cycle. `delivery_items` represents each actual delivery instance.
- The delivery record contains an address snapshot, while `customer_address_id` is a nullable reference to the saved address used at booking.
- A successful payment activates the four pending delivery records. Duplicate payment webhooks must not generate additional deliveries.
