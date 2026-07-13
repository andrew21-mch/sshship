# Security policy

## Supported versions

Security fixes are applied to the default branch (`main`). Self-hosted installs should track `main` or tagged releases when available.

## Reporting a vulnerability

**Please do not open public GitHub issues for security vulnerabilities.**

Report security issues privately by email to the maintainers (see the contact address on [sshship.cloud](https://sshship.cloud) or the repository owner profile). Include:

- A description of the issue and its impact
- Steps to reproduce or a proof of concept
- Affected components (control plane, executor, deploy scripts, etc.)
- Your suggested fix, if any

We aim to acknowledge reports within a few business days and will coordinate disclosure once a fix is available.

## Scope

In scope:

- Authentication, authorization, and session handling in the control plane
- Secret storage and encryption (SSH keys, deploy keys, webhook secrets)
- Executor authentication, network exposure, and remote command execution
- Signed URLs and webhook signature verification
- SSH host key verification and related executor behavior

Out of scope (unless they directly compromise StackPilot):

- Misconfiguration on customer VPS instances
- Weak SSH keys or credentials chosen by users
- Third-party services (Stripe, OAuth providers, Git hosts)

## Self-hosting hardening

See the **Security notes** section in the [root README](README.md). At minimum:

- Bind the executor to loopback or a private interface
- Set `EXECUTOR_ALLOWED_SOURCE_CIDRS` when the executor is reachable beyond localhost
- Keep `EXECUTOR_EXEC_ENABLED=false` if you do not need metrics, file browser, or web terminal features
- Use per-server `ssh_known_hosts` for host key pinning
