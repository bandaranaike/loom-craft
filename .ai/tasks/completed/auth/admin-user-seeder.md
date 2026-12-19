# Task: Seed the First Admin User

## Metadata

- Status: completed
- Created: 2026-12-18
- Updated: 2026-12-18
- Source: user request
- Priority: high

## Raw Request

> i need a admin user seeder. If there are no any admin users, the seeder should create one. Please update the .env and .env.example files to hold those credentials including the password. Please run databse container for get the user table structure

## Objective

Provide configurable admin credentials and an idempotent seeder that creates one admin account only when the database contains no users with the admin role.

## Acceptance Criteria

1. Seeder uses the live `users` table fields and the existing `admin` role value.
2. Seeder creates an admin only when no admin user exists and does not overwrite an existing admin.
3. Admin name, email, and password are configured in `.env` and `.env.example` and read through Laravel config.
4. The main database seeder invokes the admin seeder.

## Relevant Knowledge To Read

- `.ai/knowledge/core/guardrails.md`
- `.ai/knowledge/core/best-practices.md`
- `.ai/knowledge/core/db-schema.md`
- `.ai/knowledge/core/implementation-guide.md`

## Likely Implementation Areas

- `config/admin.php`
- `database/seeders/AdminUserSeeder.php`
- `database/seeders/DatabaseSeeder.php`
- `.env`
- `.env.example`
- `tests/Feature/AdminUserSeederTest.php`

## Risks Or Open Questions

- The example environment file contains a usable local-development password; production deployments must replace it.

## Test Plan

- Ran the seeder against the local MariaDB database.
- Verified with a read-only MariaDB query that one admin account exists at the configured email and stores a password hash.
- Automated tests were not run.

## Documentation Updates Required

- `.ai/knowledge/core/implementation-status.md`

## Completion Notes

- Queried the live MariaDB `users` table with `php artisan db:table users` before implementation.
- Added an idempotent first-admin seeder to `DatabaseSeeder` and configured credentials through `config/admin.php`.
- Ran Pint on the changed PHP files.
