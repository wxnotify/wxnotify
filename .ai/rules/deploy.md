---
paths:
  - 'deploy/**'
  - scripts/deploy.sh
---

# Deploy

## Self-hosted mail defaults to the bundled Mailpit; keep its variable names apart
deploy/single-server ships MAIL_MAILER=mailpit and a mailpit service (page on 127.0.0.1 only, SMTP never published; the page has no login and shows reset links). config/mail.php has a separate `mailpit` mailer so MailConfiguredCondition (Onboarding "Set up outgoing email") can exclude it by name; real mail is MAIL_MAILER=smtp. The compose file's MAILPIT_PORT/MAILPIT_BIND_ADDRESS reach the app through env_file, so the app-side mailer reads MAILPIT_SMTP_HOST/MAILPIT_SMTP_PORT instead: reusing MAILPIT_PORT broke SMTP when the page port was changed. The four-server compose still defaults to smtp and has no Mailpit.

## Production deploys go through scripts/deploy.sh <version>
It takes a released version (never `latest`), pulls everywhere first, and when migrations are pending stops the workers, scheduler and web app, backs up, migrates once from server A, then starts the new images. The pipeline API and feed clients keep running on the previous version during that migration (NWWS posts each product once, with no retry), so a migration must never stop the previous version from inserting into `ingested_products` or queuing `ProcessIngestedProduct`; split such a change over two releases. Destructive changes to other tables are fine. Servers' own /usr/local/bin/deploy.sh is not used. After a successful deploy it removes all but the four newest versions of each WxNotify image on A, C and D (server-c's disk filled with old images on 2026-12-29 and stopped a deploy).
