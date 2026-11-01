# Introduction

Environmental concern reporting, MENRO response workflow, GIS, EcoPoints, and challenges.

<aside>
    <strong>Base URL</strong>: <code>http://localhost:8000</code>
</aside>

    Version 1 of the API is served at `/api/v1`. The same endpoints remain available at the unversioned `/api` prefix, which the EcoMap web app uses.

    Every response is JSON. Errors always carry a `message`; validation errors (422) add `errors`, keyed by field. Lists are paginated with `page` and `per_page` and return `data`, `links`, and `meta`.

    <aside>The API authenticates with Laravel Sanctum session cookies, not tokens: call <code>GET /sanctum/csrf-cookie</code>, sign in with <code>POST /api/v1/auth/login</code>, then send the session cookie and the <code>X-XSRF-TOKEN</code> header on every request.</aside>

