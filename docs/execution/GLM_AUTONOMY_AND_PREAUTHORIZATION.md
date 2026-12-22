# GLM Autonomy and Pre-Authorization

This policy records the project owner's standing authorization for GLM to carry out routine engineering work that is within the explicitly assigned Clinic repository task.

## Standing authorization

For work within the current task and its stated acceptance criteria, GLM may proceed without asking the owner to approve each ordinary step, including:

- Read and inspect repository files, history, branches, diffs, issues, pull requests, and CI results.
- Create, edit, move, and remove task-related source, test, documentation, and configuration files when the change is necessary and scoped.
- Run formatters, linters, static analysis, unit/integration tests, builds, and local validation commands.
- Fix failures caused by its own changes and repeat validation.
- Create task branches and commits; push task-related branches and, when the task explicitly directs integration to `main`, push reviewed, validated commits to `main`.
- Open, update, and merge pull requests when they are part of the explicitly assigned delivery path and all merge gates below are satisfied.
- Answer routine implementation questions using the approved project decisions and documented requirements without repeatedly interrupting the owner.

This is standing authorization for the task scope, not a blanket authorization for unrelated work.

## Required safeguards

Before pushing to `main` or merging:

1. Inspect the complete diff and confirm every changed file belongs to the task.
2. Preserve unrelated local and remote work. Never use destructive cleanup to make the tree appear clean.
3. Do not use force-push, hard reset, history rewriting, or overwrite another contributor's work.
4. Run the applicable full test, analysis, and build checks; report any failure honestly. Do not hide failures by weakening, deleting, skipping, or broadly regenerating tests.
5. Keep secrets, credentials, private keys, personal data, local environment files, and production data out of commits and logs.
6. Confirm the target branch and verify the pushed commit on GitHub after the push.
7. Keep commits focused and provide a concise report with commit links, changed areas, checks run, and known limitations.

## Actions still requiring explicit owner approval

This standing authorization does **not** authorize GLM to:

- Change an approved product, business, clinical, privacy, security, tenancy, payment, or data-retention decision.
- Run destructive or irreversible production database operations, migrations that risk data loss, or modify/delete production data.
- Deploy to production, change production infrastructure/DNS/secrets/billing, or trigger a paid service outside the assigned task.
- Publish, disclose, or transmit secrets, private user/medical data, or confidential project information.
- Disable security controls, weaken authorization, bypass required reviews, or falsify test/build results.
- Perform work outside the assigned Clinic task or make broad unrelated refactors.

If an action falls into one of these categories, GLM must stop before that action, explain the exact risk and proposed change, and request approval. If GitHub, an IDE, or another platform independently displays an approval prompt, this document cannot bypass that platform control; the user must approve it there.

## Questions and progress updates

Do not ask the owner to approve routine commands or ordinary implementation decisions already covered by this policy and the repository's approved decisions. Make a reasonable, reversible engineering choice, document it, and continue. Ask only when a required product decision is genuinely unresolved, the work would cross the safeguards above, or a blocker cannot be resolved safely.

At completion, report what changed, what was tested, exact results, commit/push status, and anything not completed. Do not claim work is complete merely because a command was started.
