REST API of the DholpurFresh dairy management system. The website and the Vendor / Supervisor mobile app use it.

### Try it out

1. Open **Sign-in: website** and run `POST /api/auth/signin-password` (or `signin`, then `verify-account`).
2. The token from the answer is filled in for you. You can also paste one with **Authorize**.
3. Open any endpoint and press **Try it out**.

**These calls change real data** on the server you are connected to.

### Rules for every call

- Send `Authorization: Bearer <token>` and `Accept: application/json`. A token lasts 30 days unless the server is set up differently.
- Records have a numeric `_id`. Dates are `YYYY-MM-DD`; times are ISO 8601 in UTC.
- Errors are `{message, error}`. Invalid input returns **400** (not 422) and adds `errors` by field.
- Records of other people return **404**, not 403.
- Admins can use the `/api/sub-admin/…` endpoints for a Sub Admin by sending `X-Sub-Admin-Id`.
- Every answer has an `X-Request-Id` header. Use it to find the request in the system logs.
