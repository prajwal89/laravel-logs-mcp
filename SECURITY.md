# Security Policy

## Supported versions

The latest 0.x release receives security fixes. Once 1.0 is tagged, the latest major
release receives fixes and older majors do not.

## Reporting a vulnerability

Use GitHub's private vulnerability reporting on
[prajwal89/laravel-logs-mcp](https://github.com/prajwal89/laravel-logs-mcp/security/advisories/new).
If that is not available, email prajwalhallale89@gmail.com.

Please do not open a public issue for a vulnerability. Include the version, a
reproduction, and the impact you believe it has. You will get an acknowledgement when
the report is read. There is no paid bounty and no guaranteed response time.

## Scope

Reports are in scope when they show a way to:

- read a file outside the configured directories, including through symlinks, path
  traversal, or a crafted cursor;
- reach log data without a valid bearer key when the web transport is enabled;
- bypass the throttle before authentication;
- return data that the redaction rules should have masked;
- make one request consume unbounded time or memory.

## Out of scope

- The content of your log files. Logs are written by your application and are treated
  as untrusted data by design.
- Business identifiers such as order IDs or customer IDs. They cannot be recognized by
  pattern, and the README says so.
- A deliberately public deployment, for example enabling the endpoint and publishing
  the key.
- Vulnerabilities in `laravel/mcp`. Report those to the upstream project.

## Design guarantees

- The web route is registered only when `LARAVEL_LOGS_MCP_ENABLED=true` and
  `laravel/mcp` is installed.
- The route lists the throttle before the bearer check.
- Only SHA-256 hashes of keys are stored, and comparison uses `hash_equals`.
- The body size, content type, and accept checks run only after authentication.
- File resolution requires an allowlisted directory, rejects symlinks, and requires the
  resolved path to stay inside that directory.
- Redaction runs before an entry is serialized.
