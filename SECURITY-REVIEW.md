# Backend Security Audit

**Project:** `the-gunners`  
**Scope:** Laravel backend, routes through middleware, controllers, services, repositories, models, configuration, Docker, and Composer dependencies  
**Assessment type:** Read-only source audit  
**Date:** 2026-12-25

## Executive summary

The highest-risk issues are broken authorization and tenant isolation. A user can potentially combine a JWT selected for one business with a request `business_id` for another business, causing permissions to be evaluated against the wrong membership. Managers can also assign owner-level membership fields without a dedicated ownership authorization check. Warehouse document updates accept related record IDs validated globally rather than within the active tenant.

These issues should be fixed and regression-tested before production deployment. Dependency advisories and error disclosure also require remediation before exposing the application publicly.

## Findings

| # | Severity | Status | Location | Finding |
|---|---|---|---|---|
| 1 | High | Confirmed by source trace | `app/Http/Middleware/CheckPermission.php:27-30`; `app/Support/BusinessContext.php:101-114` | Permission checks use the JWT-selected membership while the request tenant can be changed to another active membership. |
| 2 | High | Confirmed by source trace | `app/Http/Requests/UpdateUserRequest.php:53-65`; `app/Services/UserService.php:150-168`; `app/Models/User.php:95-97`; `routes/api.php:27-32` | Users with `users.update` can set `role=owner` or `is_owner=true`, potentially granting owner privileges. |
| 3 | High | Confirmed by source trace | `app/Http/Requests/UpdateWarehouseDocumentRequest.php:19,31,33`; `app/Services/WarehouseDocumentService.php:108-129`; `app/Repositories/WarehouseDocumentRepository.php:95-111` | Warehouse, product, and unit IDs are validated globally and persisted without confirming ownership by the active business. |
| 4 | Medium | Confirmed by source trace | `app/Http/Middleware/JwtMiddleware.php:38-55` | Authentication checks token and membership state but not `users.is_active`; disabled users may retain access until token expiry or blacklist. |
| 5 | Medium | Confirmed by source trace | `bootstrap/app.php:34-62`; `app/Http/Middleware/JwtMiddleware.php:73-76` | Exception messages, file paths, line numbers, and JWT parser details are returned to clients regardless of production debug state. |
| 6 | Medium | Confirmed by audit command; exploitability path-dependent | `composer.lock` / Composer dependency tree | `composer audit --format=plain` reported 140 advisories affecting 22 packages, including installed versions of `firebase/php-jwt`, Guzzle packages, and Laravel framework. |
| 7 | Low | Potential risk | `routes/api.php:100` | Unauthenticated `/api/test` endpoint is exposed. Its current response is static and no material impact was confirmed. |
| 8 | Low | Potential deployment risk | `docker-compose.yml:12,23,32-33,55-82`; `Dockerfile:51` | Development configuration exposes debug logging, weak credentials, database/phpMyAdmin ports, and may copy `.env.example` with debug enabled or a placeholder JWT secret. |

## Detailed analysis

### 1. Tenant context and permission mismatch — High

`BusinessContext::resolveBusinessId()` accepts a client-supplied `business_id` when the user belongs to that business. `CheckPermission` then calls `User::hasPermission()` without passing the resolved business ID, so `User::resolveScopedMembership()` can use the membership selected by the JWT instead of the tenant used by the request.

**Exploit scenario:** A user who is an owner or manager in Business A and a lower-privilege member of Business B authenticates with a token selecting A, then supplies `business_id=B`. Business B operations can be authorized using A's stronger privileges. This can expose or modify data in a tenant where the user should not have equivalent rights.

**Impact:** Cross-tenant privilege escalation and unauthorized data modification.

**Remediation:** Resolve one effective business context per request. Pass that ID to every permission and policy check, repository query, and service operation. Reject tenant switching unless it is explicitly allowed and ensure JWT membership, request tenant, authorization, and data scope all agree.

### 2. Unauthorized owner assignment — High

`UpdateUserRequest` accepts owner-related fields, and `UserService` persists them for callers with the relevant update permission. `User` treats owner membership as full access. The route is available through the user management API without a separate ownership-grant policy.

**Exploit scenario:** A manager submits `role=owner` and/or `is_owner=true` when updating a user, or creates an owner membership, then obtains full tenant control.

**Impact:** Tenant-wide privilege escalation, including potential user, inventory, and business administration.

**Remediation:** Remove owner fields from general user update input. Use a dedicated policy/gate allowing only an existing authorized owner or administrator to grant/revoke ownership. Prevent self-escalation and enforce owner-count and protected-owner invariants.

### 3. Cross-tenant foreign-key references — High

Warehouse document validation checks that related IDs exist, but does not constrain them to the active `business_id`. The service and repository persist the values without a second tenant-ownership check.

**Exploit scenario:** A user authorized for Business A updates a draft document in A with a warehouse, product, or unit ID from Business B. Eager-loaded responses may disclose B's names/details, and later inventory processing may operate on cross-tenant records.

**Impact:** Cross-tenant data disclosure, data integrity corruption, and potentially incorrect inventory accounting.

**Remediation:** Scope every foreign-key validation rule by the resolved business, for example `Rule::exists(...)->where(...)`. Repeat ownership checks in the service/repository and apply the same invariant to all detail rows before persistence.

### 4. Disabled users retain JWT access — Medium

`JwtMiddleware` validates the token and active membership but does not reject a user whose `is_active` flag is false.

**Exploit scenario:** An administrator disables an account, but the account continues using an already-issued token until expiry or explicit revocation.

**Impact:** Continued unauthorized access after account deactivation.

**Remediation:** Reject inactive users with HTTP 401 in the JWT middleware. Revoke tokens or use a token-version/session-version check when a user is disabled.

### 5. Detailed exception disclosure — Medium

The global exception response includes exception messages, source file paths, and line numbers. JWT failures also concatenate parser exception details.

**Exploit scenario:** An unauthenticated attacker sends malformed input or tokens and receives filesystem paths, SQL/runtime details, framework internals, or parser behavior.

**Impact:** Information disclosure that can improve exploitation of other defects.

**Remediation:** Return generic production error responses. Log detailed exceptions server-side with appropriate redaction. Expose diagnostic details only when `config('app.debug')` is explicitly enabled in a controlled non-production environment.

### 6. Dependency advisories — Medium

`composer audit --format=plain` reported 140 advisories affecting 22 packages. The audit identified installed versions including `firebase/php-jwt` 6.11.1, `guzzlehttp/guzzle` 7.10.0, `guzzlehttp/psr7` 2.8.0, and Laravel framework 12.34.0 against advisories with newer fixed versions.

The repository did not demonstrate application-controlled Guzzle request paths for every advisory, so exploitability is not fully confirmed.

**Remediation:** Review each advisory against the application call graph, upgrade to compatible fixed versions, run the complete test suite, and repeat `composer audit` in CI and before release.

## Areas reviewed without a confirmed vulnerability

- No confirmed SQL injection was found. Dynamic `whereRaw` usage reviewed in `BaseBusinessCrudService` uses fixed column names and bound values.
- No confirmed stored XSS was found in the reviewed backend paths.
- API routes use bearer JWTs rather than cookie authentication; no CSRF vulnerability was confirmed in the reviewed flows.
- Public login/register routes did not show an application throttle in the reviewed source. Effective edge or infrastructure rate limiting could not be verified.

## Production configuration risks

The repository did not include enough evidence to verify production deployment, reverse-proxy configuration, WAF, external rate limiting, secret management, or real database authorization. `docker-compose.yml` is marked for local development, but using it directly in production would expose unnecessary services and weak development settings. The image build must inject production secrets and must not rely on `.env.example`.

## Priority before production

1. Fix tenant-context consistency in authorization and add cross-tenant regression tests.
2. Restrict owner assignment/revocation to a dedicated policy and prevent self-escalation.
3. Enforce tenant-scoped ownership for every warehouse-document foreign key and detail row.
4. Reject inactive users and revoke/version existing JWT sessions on deactivation.
5. Remove exception and JWT parser detail from client responses.
6. Upgrade or formally risk-accept every Composer advisory, then rerun `composer audit`.
7. Verify production secrets, `APP_DEBUG=false`, CORS, network exposure, rate limiting, and deployment configuration.

## Validation and limitations

Checks performed included route inspection, repository-wide searches for authorization, tenant scoping, validation, raw queries, secrets, debug settings, Docker configuration, and logging; PHP syntax checks for application/configuration/routes; dependency version inspection; and `composer audit --format=plain`.

No files were modified during the audit. No live database, authenticated tenant accounts, production deployment manifests, or external security controls were available, so exploitability requiring those systems could not be independently demonstrated.
