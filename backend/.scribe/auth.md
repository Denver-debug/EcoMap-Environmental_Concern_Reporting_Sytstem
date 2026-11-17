# Authenticating requests

To authenticate requests, include a **`X-XSRF-TOKEN`** header with the value **`"{XSRF-TOKEN cookie value}"`**.

All authenticated endpoints are marked with a `requires authentication` badge in the documentation below.

Call <code>GET /sanctum/csrf-cookie</code>, then sign in with <code>POST /api/v1/auth/login</code>. The browser keeps the session cookie; send the <code>XSRF-TOKEN</code> cookie value back as the <code>X-XSRF-TOKEN</code> header. Try It Out does this for you.
