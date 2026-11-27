# Changelog

## 1.0.0 — 2026-11-27

First release.

- `OemCatalogClient` for the six steps of `/v1/oem/sessions`: VIN lookup, session state,
  modification, tree of nodes, loading nodes, results.
- `waitForState()`, `openModification()` and `loadAndWait()`: they long-poll the session,
  so nothing waits for a blocking call.
- Typed exceptions: `SessionNotFoundException`, `InsufficientTokensException`,
  `UnauthenticatedException`, `SessionFailedException` (with `vinNotFound()`), and `ApiException`
  carrying `errorCode()`, `status()`, `fields()` and `requestId()`.
- A web catalog at `/oem-catalog`: enter a VIN, choose the modification, open the assembly
  tree, then see the exploded diagram with clickable hotspots and the parts table.
  Blade views can be published.
- Tests: the client and the pages run against real API answers (fixtures), and a live
  test runs against the API with the free example VIN.
