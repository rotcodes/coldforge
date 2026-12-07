# ColdForge session handoff

Last updated: 2026-12-07 18:00 (Asia/Karachi)

## Project and production scope

- Local project: `E:\chatgpt\email_outreach`
- Production SSH alias: `Eli-ssh`
- Production application: `/home/u105894521/coldforge-app`
- Public document root: `/home/u105894521/domains/digitelly.net/public_html/mail`
- Site: `https://mail.digitelly.net`
- Mailbox: `sameer@digitelly.net` through Hostinger SMTP/IMAP
- Production is Hostinger shared hosting. Docker is unavailable. Preserve `.env`, the separate public root's customized `index.php` and `.htaccess`, database, and hPanel cron jobs.
- UGC Jungle is not hosted on this account. Do not inspect or modify unrelated sites or accounts.
- The Codex CLI was explicitly uninstalled from the server on 2026-11-21. README references to a server-side Codex install are historical and stale.

## Approved active templates

Only these two templates should appear in active template pickers.

### Personal software-engineer outreach

- Name: `Personal cold outreach — software engineer`
- Sender display name: `Sameer`
- From address: `sameer@digitelly.net`
- Subject: `Contributing to {{company}}`
- Approved body:

```text
Hi {{first_name}},

I build and manage software platforms, including UGCJungle.com, where I lead both product and development.

I’d be interested in bringing that experience to {{company}} and contributing as a full-stack software engineer.

Is there someone on your team I should contact about engineering opportunities?

Best,
Sameer
```

- A resolved Urban Zoo test reached Gmail Primary.
- Do not include a link or attachment in the first personal-outreach email.

### USA distributor outreach

- Name: `USA distributor outreach — tailored software`
- Sender display name: `Digitelly`
- From address: `sameer@digitelly.net`
- Subject: `A software idea for {{company}}`
- Approved body:

```text
Hi {{first_name}},

We build tailored software that simplifies operations, connects business workflows, and creates a stronger digital foundation for growth.

Here’s a live distribution software example—the system can be adapted around {{company}}’s existing infrastructure, processes, and specific requirements:
https://distro.digitelly.net/

Would it be useful if I outlined how a similar system could support your business?

Best regards,
Sameer
Digitelly
```

- The AuerPAK test reached Gmail Primary.
- `https://distro.digitelly.net/` was live and returned HTTP 200 when verified.

## Template-history policy

- Unused seed templates may be deleted.
- Templates referenced by completed campaigns must not be deleted because that would erase or break historical campaign relationships.
- Historical templates are archived with `templates.is_archived = true` and hidden from Templates, Compose, Campaigns, Sequences, Dashboard, Intelligence, and ramp-command pickers.
- Production state since 2026-12-07 (deployed at `8a32d23`):
  - ID 5: `Personal cold outreach — software engineer` (active)
  - ID 6: `USA distributor outreach — tailored software` (active). Body copied from the Primary-tested AuerPAK message (mail_messages.id 307), with names replaced by `{{first_name}}` / `{{company}}`.
  - IDs 2, 3, 4: archived (still linked to 6, 1 and 1 historical campaigns)
  - ID 1: the unused seed template, deleted

## Per-template sender identity

- A single mailbox is used, but campaign/sequence/test messages now honor `templates.from_name` through `OutboundMailService`.
- Personal template: `Sameer`.
- Distributor template: `Digitelly`.
- The underlying From address stays `sameer@digitelly.net`.
- Personal compose messages without a template still fall back to the mailbox display name.

## Outreach history and safeguards

- Production daily allowance is 60.
- Campaign send spacing is supported through `campaigns.send_interval_seconds`.
- Wholesale ramp commands:
  - `outreach:import-wholesale`
  - `outreach:schedule-wholesale-ramp`
- The 8,980-row Amazon source file was filtered to 195 explicit wholesale/distributor matches; 192 new contacts were scheduled across 40, 50, 60, and 42-recipient campaigns. Mixed seller rows were rejected.
- Campaigns must re-check active status, permission, suppression, replies, mailbox readiness, daily allowance, and idempotency immediately before delivery.
- Never use `migrate:fresh` or `db:wipe` in production.

## Resend schedule (created 2026-12-07)

- Campaigns #9–#17, named `Resend — distributor — <date> — <n>`, all on template 6 (`A software idea for {{company}}`, sender `Digitelly`). No follow-up wording.
- 20 per weekday at 10:00 America/Chicago (21:00 PKT), one email every 360 s, so each batch takes about 1h54m. Dates: Dec 7, 8, 9, 10, 11, 14, 15, 16 (20 each) and Dec 17 (15). Total 175.
- Every recipient is tagged `resend-2026-12`. Do not resend to that tag again.
- Who was eligible: received at least one campaign email marked `sent`, contact `active`, permission consented/legitimate_interest, not suppressed, not unsubscribed, never replied, no reply from anyone at the same company domain, no bounce/complaint event, address not found in any delivery-failure notice body.
- Excluded: 23 addresses found in bounce notices, 12 unsubscribed, 1 replied, the owner's own test address, and 13 contacts with no first name or company (they would get "Hi ,"). Fix those 13 records before contacting them.
- 2026-12-07: cleaned 104 distributor company/first names before sending: kept the part of "Store/Legal Name" that matches the email domain, removed Llc/Inc/Ltd/Co/Corp, fixed capitals (HBG, JCD, USA, Casey's), plus 7 manual corrections. Originals are in `/home/u105894521/backups/resend-20261207/names-before.json` (script `clean-names.php`). `sales@sanillc.com` was removed from campaign #10, which now has 19 (send #264 cancelled, tag removed).
- Each batch is its own campaign: pause or cancel one day in the Campaigns UI without affecting the others. The send job re-checks status and suppression right before each email.
- Scripts, the eligible list and checksums are in `/home/u105894521/backups/resend-20261207/` (`analyze.php`, `schedule.php --commit`, `eligible.json`). `schedule.php` refuses to run if `Resend —` campaigns already exist.

## UK personal outreach (created 2026-12-07)

- Campaign #18 `Personal — UK — 2026-12-07 — 22` uses template 5 (sender `Sameer`). Starts 14:30 UK (19:30 PKT), one email every 250 s, finishing about 15:57 UK, before the 16:00 UK distributor resend.
- 22 new contacts tagged `uk-personal-2026-12`, `legitimate_interest`. The research angle for each company is in `contacts.notes`. Shared inboxes use first name `there` (renders "Hi there,"). Lusia (Calder Conferences) and Caroline Moody keep real names. Lead #01 uses the company name `ASI Vehicle Solutions`, which matches the email domain.
- UK Sport (`digital@`) and Creative Access (`tenders@`) are tender inboxes. The owner chose to include them in this send anyway.
- Address checks: all 22 domains have working mail servers (MX). Checked from the owner's PC without sending: ASI exists and Mitchell's server accepts any address. The other 20 couldn't be checked because the home IP is on Spamhaus blocklists, which says nothing about the addresses. Watch for bounce notices after the send.
- Script: `/home/u105894521/backups/uk-personal-20261207/schedule.php`. It refuses to run if a `Personal — UK —` campaign exists or any of the emails is already a contact.

## Known deliverability limitations

- ColdForge records SMTP acceptance as sent; it does not prove inbox placement.
- Since 2026-11-23, production recorded 24 delivery notices across 224 outgoing messages. Bounce reconciliation remains imperfect because several structured DSNs lose recipient/status details during mailbox synchronization.
- Campaign bounce counts can therefore under-report actual destination failures.
- Open and click events can be triggered by Gmail image proxies or corporate security scanners. Treat replies as the strongest engagement signal, then clicks, then opens.
- The unsubscribe GET endpoint can be visited by scanners and may create false opt-outs. Continue honoring existing suppressions, but fix the GET/POST confirmation behavior before scaling.
- Avoid rapid placement-test bursts. Old developer copy with `Any room for another developer?`, `international contractors`, or literal placeholders repeatedly landed in Spam.
- SPF covers Hostinger Mail, Hostinger Reach and Brevo, and each has DKIM CNAMEs (`hostingermail-a/b/c`, `reach-a/b`, `brevo1/2`). DMARC changed 2026-12-07 from `p=none` to `v=DMARC1; p=quarantine; rua=mailto:sameer@digitelly.net` through the Hostinger DNS API. Daily aggregate reports now arrive in the mailbox. Any new sending service must have DKIM/SPF set up for `digitelly.net` first, or its mail will be quarantined. Receiving-message headers are still the authority for an individual delivery.

## Recent recovery sets

- Wholesale-ramp deployment: `/home/u105894521/backups/coldforge-wholesale-ramp-20261124T143413Z`
- Direct distributor campaign DB snapshot: `/home/u105894521/backups/direct-distro-demo-20261203T170723Z`
- Template-archive predeployment snapshot: `/home/u105894521/backups/template-archive-20261207T124533Z`
- Template-sender/archive deployment (taken right before deploying `8a32d23` and the template cleanup; also holds the `template-cleanup.php` that was run): `/home/u105894521/backups/template-sender-20261207T125657Z`

Each listed recovery directory includes a SHA-256 manifest for its retained artifacts.

## Pending/local work

- The original checkout has an unfinished `codex/mail-workspace-layout` branch/worktree with a responsive mail-workspace redesign. It is not deployed. Preserve it; do not mix it into unrelated releases.
- Template archive and per-template sender names are deployed and verified (2026-12-07). No campaigns are running or scheduled. Nothing has been sent with template 6 yet.
- Campaign sends add click-tracking links, an unsubscribe footer and an open pixel, which the personal-compose Primary tests did not have. Send a small first batch before scaling template 6.
- 7 `SyncMailboxJob` failures from 2026-12-02 remain in `failed_jobs`. They came before this deploy and have not been investigated.
- `app/Services/IndustrySuggester.php` fails `pint --test`. This was already the case before this deploy.

## Standard verification before handoff

```bash
php artisan test
npx tsc --noEmit
npm run build
```

For production updates: backup first, fast-forward only, `composer install --no-dev --optimize-autoloader`, build assets when frontend files change, `php artisan migrate --force`, refresh caches, verify HTTP and Laravel logs, and retain a checksum-verified rollback set.
