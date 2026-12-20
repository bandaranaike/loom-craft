# Task: Deployment Release Archive Integrity Checks

## Metadata

- Status: completed
- Created: 2026-12-20
- Updated: 2026-12-20
- Source: user request
- Priority: high

## Raw Request

Investigate the `gzip: stdin: invalid compressed data--format violated` and `tar: Unexpected EOF in archive` errors while deploying through `.github/workflows/deploy-loomcraft.yml`.

## Objective

Validate the release archive at build and deploy stages, then verify its integrity after transfer to the VPS before extracting it.

## Acceptance Criteria

1. Invalid archives fail validation before upload or extraction.
2. The downloaded Actions artifact is checked and hashed on the deploy runner.
3. The VPS verifies the uploaded archive checksum before extraction.
4. The archive is uploaded to a temporary path and promoted only after verification.

## Relevant Knowledge To Read

- `.ai/knowledge/core/deployment.md`

## Likely Implementation Areas

- `.github/workflows/deploy-loomcraft.yml`

## Risks Or Open Questions

- The supplied log identifies archive corruption during extraction but does not establish whether corruption occurred during artifact creation, Actions artifact transfer, or SCP. Checks at each boundary localize any recurrence.

## Test Plan

- Parse the workflow YAML and run `bash -n` on the remote deployment script.
- Run `git diff --check`.
- Confirm future Actions deployment validates archive integrity before extraction.

## Documentation Updates Required

- `.ai/knowledge/core/deployment.md`

## Completion Notes

- Added gzip/tar validation immediately after archive creation and again after downloading the Actions artifact.
- Added SHA-256 verification on the VPS and changed SCP to upload to a temporary path that is renamed only after verification.
- Workflow YAML parsing, `bash -n` on the deployment script, and `git diff --check` passed. A live GitHub Actions run was not available during this change.
