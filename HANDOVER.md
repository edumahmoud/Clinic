# Handover

What the repo does not say. Written 2026-12-24 by the task agent that ran the API work, for whoever picks this up next. Repo is `/workspace/clinic4`, branch `main`, clone persists across sandbox restarts; `/tmp` does not.

## 1. The two Vercel projects

Both deploy from the same GitHub repo, `edumahmoud/Clinic`, branch main, Vercel account `migo16`.

`clinic` is the Laravel API, serving https://clinic-azure-eta.vercel.app. `clinic-web` is the Next console, serving https://clinic-web-alpha.vercel.app. They are separate projects with separate build windows, so one can deploy while the other is refused; that is exactly the state now.

Every push triggers both. What Vercel did is visible as commit statuses, contexts literally `Vercel – clinic` and `Vercel – clinic-web` with an en dash, so match loosely in jq. A rate-limit refusal is a status with state `failure` whose target_url is the build-rate-limit page; a real build failure has a deployment URL instead. Successful deployments are also listed at `gh api "repos/edumahmoud/Clinic/deployments?per_page=8"` with environment `Production – clinic` or `Production – clinic-web` and the sha.

## 2. The deploy attempt, exactly

```
export GH_TOKEN=$(cat /home/sandbox/.vault/github-token-edumahmoud-clinic-8bb72a/password)
cd /workspace/clinic4
git commit --allow-empty -m "API deploy attempt: no code change"
sha=$(git rev-parse HEAD); git push origin HEAD:main
sleep 40; gh api "repos/edumahmoud/Clinic/commits/$sha/statuses" --jq '.[] | "\(.context) \(.state) \(.created_at) \(.target_url)"'
```

Push `HEAD:main`, not plain push, and never force. If it is rejected as non-fast-forward, see item 3.

To know which sha the API is actually serving, read the newest `Production – clinic` deployment, not the push list. The live API is at `7991d8ad` right now.

## 3. The fetch landmine, this one cost me ten minutes

`git fetch` in this sandbox can serve a stale cached main: it told me main was `a0d3c7af` when it was really `c021f7fa`, which made it look as though 111 of my commits had been wiped off main. They had not. The push side sees the real tip, so a non-fast-forward rejection is real even when fetch insists you are up to date. Resolve it with:

```
gh api repos/edumahmoud/Clinic/commits/main --jq '.sha'
git fetch origin <that sha>; git reset --hard <that sha>
```

Check ancestry with `git merge-base --is-ancestor <sha> HEAD`, and cross-check anything important with `gh api "repos/edumahmoud/Clinic/compare/<sha>...main"` before reporting that work is lost or that main moved.

## 4. What green looks like

Three jobs per run: `PHP tests on MySQL 8.4`, `UI tests and production build`, `Flutter analyze, tests and release APK`. Only a run whose status is `completed` and conclusion `success` is green; quote the run id.

A `cancelled` run is the next push killing it under ci.yml concurrency. It is not a verdict, and it is easy to mistake for one: two of my runs were cancelled back to back and neither had ever produced a result. If you need a verdict on a sha, do not push anything until its run finishes.

`gh run view <id> --log-failed` refuses while the run is still going. Read a finished job's log with the job id:

```
gh run view <run> --json jobs          # take databaseId of the failed job
gh api --allow-escape-sequences "/repos/edumahmoud/Clinic/actions/jobs/<job_id>/logs" | sed 's/\x1b\[[0-9;]*m//g'
```

## 5. No compiler in the sandbox

There is no PHP and no Flutter here. Nothing compiles, no test runs, no golden renders. Every claim about PHP behaviour has to come from a CI run id; a reading of the code is a reading, not a proof. This is why the two defects I found today (a column that does not exist, unfilled `{placeholders}`) sat in code I had "verified" by reading it.

## 6. Production state that is not in the repo

Vercel does not run migrations. Schema is applied by hand against Aiven and a row written into `migrations`. Production is at `000084`, batch 43; `000083` also had to ALTER the CHECK constraint `provider_capability_assignments_capability_chk` to admit `calls`. Two call-centre memberships carry `calls` as role_default: `0ff786c5-cd3c-4d77-8d4a-eca7c32520ab` and `883a16cf-bc8b-494e-8feb-9d561f9613dd`. `doctor_profiles.license_number` is nullable, with one pending profile `7d701eba-0e5c-4dc3-924d-21bfb077beb1`. Aiven URI and CA are in the vault; `/tmp/mk.sh` rebuilds `/tmp/q.sh` in the workspace box after any restart.

Adding a capability in code is not enough: the vocabulary is also a CHECK constraint, so the ALTER is part of the change.

## 7. The confirmation message

The switch is `config clinic.booking_confirmation.enabled` and it is OFF, so the builder is exercised only by tests. The live API (`7991d8ad`) still carries two bugs that are fixed on main but not deployed: it selects `pv.name` from `providers`, which does not exist (`display_name` does), and it sends `{placeholders}` through untouched. Do not turn the switch on against that build; every booking would throw.

The catalogue lines use `{name}`-style placeholders on purpose so the console fills the same text by name. Laravel's `__()` fills only `:attributes`, so `BookingConfirmation::message()` fills the braces itself. Any new line added there needs the same treatment.

The part of day is two words with a noon boundary, `صباحاً` and `مساءً`. `period_afternoon` was deliberately deleted from both language files; the console keeps its own copy of these keys and must not reintroduce a middle word.

The phone prints as one token of Western digits, protected from the Arabic-Indic digit translation by a `\x00phone\x00` marker. The stripping rule keys off the number's own prefix (four written forms of an Egyptian number all collapse to `0842610100`); a non-Egyptian number keeps international digits ungrouped. Do not add grouping back.

## 8. Things that will bite

`lang/ar` must be فصحى. `ArabicIsStandardTest` holds a dialect word list and matches whole words only, so a word that merely reads dialectal can pass; do not take a green run as proof the Arabic is standard.

Five test accounts exist at the centre, one per post, with vault entries (the durable copy; anything in workspace `/tmp` may be gone). Grants: call centre `booking,calls`, reception `booking,collection,operations`, accountant `finance,reports`, manager supervisor, doctor `clinical`. Capabilities are the real access control; the post only seeds the grant set.

The attachment upload answers 500 because B2 is half-configured. It needs the env vars and a redeploy, which is the parent's, and env changes on Vercel require a new deployment.

The console is live on `c021f7fa` while the API is on `7991d8ad`, so a console-side check can pass while the matching API-side check fails. That gap is the deploy window, not a code defect. The four checks waiting on the API build: the service name in the booking step, the `calls` grant arriving, the refusal sentences on every controller, the new WhatsApp text from the API side.

Ownership: `mobile/` and the Laravel app are this agent's; `ui/` belongs to the console agent, and a needed change there goes in the report, not in a commit. PR #1 is untouched by instruction.

Method rule the parent set and will hold you to: do not mint a token for the user's account without telling main first, and prove a write path on a record you created for the purpose, or by read and diff, never by sending a partial body to a real row.

## 9. The failure class to watch

A save that answers 200 and stores nothing, a PATCH that nulls the fields it did not mention, or a response built from request keys instead of the stored row. Verify writes against the row, not the status code.

## Start here tomorrow

Five commands, in order. The first two tell you what is true, the third puts your clone on it, the fourth is the thing worth doing first, the fifth tells you whether the tree is sound.

```
# 1. What main really is right now (never trust a bare git fetch here, see section 3)
export GH_TOKEN=$(cat /home/sandbox/.vault/github-token-edumahmoud-clinic-8bb72a/password)
cd /workspace/clinic4
gh api repos/edumahmoud/Clinic/commits/main --jq '.sha + "  " + (.commit.message | split("\n")[0])'

# 2. What each Vercel project is actually serving (the API has been stuck at 7991d8ad since 13:31Z on 24 Dec)
gh api "repos/edumahmoud/Clinic/deployments?per_page=6" --jq '.[] | "\(.environment)  \(.sha[0:8])  \(.created_at)"'

# 3. Put the clone on the real tip, past the stale fetch
tip=$(gh api repos/edumahmoud/Clinic/commits/main --jq '.sha'); git fetch origin "$tip" && git reset --hard "$tip"

# 4. The first thing worth doing: one deploy attempt for the API, then read what Vercel did (section 2)
git commit --allow-empty -m "API deploy attempt: no code change" && sha=$(git rev-parse HEAD) && git push origin HEAD:main && sleep 40 && gh api "repos/edumahmoud/Clinic/commits/$sha/statuses" --jq '.[] | "\(.context)  \(.state)  \(.target_url)"'

# 5. Whether the tree is sound, and what the last verdicts were (section 4)
gh run list --limit 5 --json databaseId,headSha,status,conclusion | jq -r '.[] | "\(.databaseId)  \(.headSha[0:8])  \(.status)  \(.conclusion // "-")"'
```

If step 4 builds, watch it to the end and report the deployed sha, then the four checks in section 8 become possible. If it is refused again, say so plainly with the status URL and leave it: the window opens roughly on the hour, and a retry costs nothing but should not be a loop.

## The phone confirmation rule, and the hole beside it

The rule is that a booking taken at the desk stays محجوز and cannot be made «مؤكد هاتفياً», because it was not a phone call; the phone confirmation belongs to bookings the phone line took or the patient made. It is tested on the desk posts, not on the phone post, and the direction matters: `App\Booking\BookingChannels` lists the channels that are NOT a desk booking (`web`, `api`, `app`, `call_center`) and treats everything else, including a post the code has never heard of, as a desk booking. Written the other way round, as "only `call_center` may be confirmed", it would refuse the ordinary case the whole queue exists for: a patient books in the app and the call centre rings to confirm. A new post must therefore stay a desk booking by default, so that adding one cannot silently unlock the phone confirmation.

Two facts that are easy to get wrong when picking this up. `BookingService` marks a booking مؤكد at creation when its channel is `call_center`, so the state is decided at booking time and not only by the button; the desk booking route writes the booker's post from `provider_memberships.post` into `booking_channel`, which is the only column that tells a desk booking from a phone one. And the hole that is still open: a staff reschedule sets the new visit مؤكد through `$movedByStaff`, so the desk can move a desk booking and get a confirmed visit that way. It is the same defect one route over, deliberately left for a fresh run because the API could not deploy that evening. Fix it the same way, on the channel, not on the role.
