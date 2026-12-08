# API Conventions

## 1. Base URL and versioning

Production base URL: `https://api.nirmalgreens.com/api/v1`.

Use REST endpoints and JSON request/response bodies. Version the API path (`/api/v1`) and avoid breaking existing clients without introducing a new version or migration window.

## 2. Authentication and authorization

- Use Laravel Sanctum stateful SPA authentication for the first-party React admin and, if configured appropriately, the first-party storefront.
- Use session cookies, CSRF protection and HTTPS.
- Configure exact stateful domains, CORS origins and session cookie domain for development and production.
- Enforce permissions in Laravel middleware, policies and application services.
- React route protection is not a security boundary.
- Add bearer-token authentication only for a future client that requires it, such as a mobile application.

## 3. Response conventions

Successful single-resource response:

```json
{
  "data": {
    "id": 123,
    "status": "active"
  }
}
```

Validation error response should use a consistent HTTP 422 format:

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "plan_id": ["The selected plan is unavailable."]
  }
}
```

Use appropriate HTTP statuses: 200, 201, 202, 204, 400, 401, 403, 404, 409, 422, 429 and 500. Do not return HTTP 200 for failed operations.

## 4. Initial endpoint catalogue

### Public catalogue

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/microgreens` | List available microgreens |
| GET | `/subscription-plans` | List active plans |
| GET | `/delivery-windows` | List delivery windows |
| GET | `/delivery-availability` | Check date/window capacity |

### Authentication

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/auth/send-otp` | Request OTP |
| POST | `/auth/verify-otp` | Verify OTP/sign in |
| POST | `/auth/logout` | End authenticated session |
| GET | `/me` | Current authenticated user |

### Customer and subscription

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/customer/addresses` | List saved addresses |
| POST | `/customer/addresses` | Create address |
| PATCH | `/customer/addresses/{id}` | Update address |
| POST | `/subscriptions` | Create subscription/first-cycle checkout intent |
| GET | `/subscriptions` | List current user's subscriptions |
| GET | `/subscriptions/{id}` | Subscription detail |
| POST | `/subscriptions/{id}/cycles` | Start a cycle through the approved payment flow |
| GET | `/subscription-cycles/{id}` | Cycle detail/status |
| POST | `/subscription-cycles/{id}/renewal` | Initiate renewal through the approved payment flow |

### Payment

Payment method is pending confirmation. The Razorpay-specific endpoints below are candidates only and must not be implemented until the payment flow is approved. AutoPay is not confirmed for the current launch and may be considered in the future.

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/payments/razorpay/orders` | Candidate: create a Razorpay Order for a cycle |
| POST | `/payments/razorpay/verify` | Candidate: verify checkout result server-side |
| POST | `/webhooks/razorpay` | Candidate: receive Razorpay events |
| GET | `/payments/{id}` | Payment status (authorised user only) |

### Deliveries

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/deliveries` | Current user's delivery history |
| GET | `/deliveries/{id}` | Delivery detail |
| PATCH | `/deliveries/{id}/slot` | Change an eligible future delivery slot before Packed |

Delivery sequence maps to the customer's selection order: delivery 1 uses variety 1, delivery 2 uses variety 2, and so on. Each delivery contains only its assigned microgreen. Delivery OTP has no time expiry and allows five incorrect attempts.

Admin endpoints should use a separate route group/prefix (for example `/admin/...`) protected by appropriate roles and policies.

## 5. API implementation conventions

- Use Form Request classes for input validation.
- Use API Resources for response shaping; do not expose Eloquent models directly.
- Use pagination for list endpoints.
- Whitelist sort/filter fields; do not interpolate user-supplied SQL fragments.
- Use explicit transactions for cycle creation, slot reservation and payment activation.
- Use idempotency keys for payment-order creation and webhook processing.
- Return stable machine-readable error codes where clients need to distinguish business conflicts (for example, `DELIVERY_SLOT_FULL` or `SCHEDULE_RULE_UNCONFIGURED`).
- Add request IDs/correlation IDs to logs.
- Avoid logging OTPs, payment secrets, full card/UPI information or unnecessary personal data.

## 6. API documentation

Maintain an OpenAPI specification as endpoints are implemented. Generate/update it from Laravel route/request/resource definitions or maintain a reviewed contract in `docs/api/openapi.yaml`. The API contract must document authentication, request validation, response schemas, error codes and webhook behaviour.
