# Database Entity Relationship Diagram

The diagram below covers the core Nirmal Greens business tables. Laravel framework tables and Spatie RBAC tables are omitted for readability. Payment and notification tables remain planned until their domains are implemented.

```mermaid
erDiagram
    USERS ||--o{ CUSTOMER_ADDRESSES : has
    USERS ||--o{ SUBSCRIPTIONS : owns
    USERS ||--o{ DELIVERIES : assigned_to
    USERS ||--o{ DELIVERY_ATTEMPTS : performed_by
    USERS ||--o{ DELIVERY_CONFIRMATION_OTPS : generated_by
    USERS ||--o{ DELIVERY_AUDITS : actor
    USERS ||--o| NOTIFICATION_PREFERENCES : configures

    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTIONS : selected
    SUBSCRIPTIONS ||--o{ SUBSCRIPTION_CYCLES : contains
    SUBSCRIPTION_PLANS ||--o{ SUBSCRIPTION_CYCLES : snapshots

    SUBSCRIPTION_CYCLES ||--|{ SUBSCRIPTION_CYCLE_VARIETIES : selects
    MICROGREENS ||--o{ SUBSCRIPTION_CYCLE_VARIETIES : selected_as

    DELIVERY_WINDOWS ||--o{ SUBSCRIPTION_CYCLES : window
    DELIVERY_WINDOWS ||--o{ DELIVERY_SLOTS : defines

    SUBSCRIPTION_CYCLES ||--|{ DELIVERY_SLOT_RESERVATIONS : reserves
    DELIVERY_SLOTS ||--o{ DELIVERY_SLOT_RESERVATIONS : held_in
    SUBSCRIPTION_CYCLE_VARIETIES ||--o| DELIVERY_SLOT_RESERVATIONS : sequence

    SUBSCRIPTION_CYCLES ||--|{ DELIVERIES : generates
    DELIVERY_SLOT_RESERVATIONS ||--o| DELIVERIES : confirms
    MICROGREENS ||--o{ DELIVERIES : assigned
    CUSTOMER_ADDRESSES ||--o{ DELIVERIES : snapshot_source

    DELIVERIES ||--o{ DELIVERY_ATTEMPTS : attempts
    DELIVERY_SLOTS ||--o{ DELIVERY_ATTEMPTS : attempted_in
    DELIVERIES ||--o{ DELIVERY_CONFIRMATION_OTPS : otp
    DELIVERY_ATTEMPTS ||--o{ DELIVERY_CONFIRMATION_OTPS : attempt_otp
    DELIVERIES ||--o{ DELIVERY_AUDITS : audit
    DELIVERY_SLOT_RESERVATIONS ||--o{ DELIVERY_AUDITS : audit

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
| Delivery → assigned microgreen | Exactly one, matching the customer's selected variety for that sequence |
| Cycle variety → delivery slot reservation | One reservation per sequence |
| Delivery slot reservation → delivery | One delivery per reservation |
| Delivery → delivery attempts | One-to-many |
| Delivery → confirmation OTPs | One-to-many |
| Delivery → delivery audits | One-to-many |
| Slot reservation → delivery audits | One-to-many |
| Delivery window → dated slots | One-to-many |
| Delivery slot → slot reservations | One-to-many, bounded by capacity |
| Cycle → payment attempts | One-to-many |
| Payment transaction → webhook events | One-to-many |

## Implementation notes

- The exact-four relationships are business invariants, not expressible as ordinary foreign keys alone. Enforce them in transactional application services and test them.
- `subscription_cycle_varieties` represents the customer's four selected varieties for the cycle. Selection order maps to delivery sequence: variety 1 to delivery 1, variety 2 to delivery 2, and so on.
- Customer-specific produce allocation is reserved against each customer delivery before harvesting. Each delivery contains only its assigned microgreen and receives the full plan quantity.
- `delivery_items` is not part of the launch model.
- Cultivation and sourcing are handled by the client and are outside the backend scope. Do not add `cultivation_batches` or sourcing tables to the launch model.
- The delivery record contains an address snapshot, while `customer_address_id` is a nullable reference to the saved address used at booking.
- A successful payment activates the four pending delivery records. Duplicate payment webhooks must not generate additional deliveries.
- The assigned microgreen is editable until Packed, then locked. The delivery date and slot are locked after Packed. The delivery-person assignment is locked when status becomes Out for Delivery.
- Delivery audit records are append-only.
