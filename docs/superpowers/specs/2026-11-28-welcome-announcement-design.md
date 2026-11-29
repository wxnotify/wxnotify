# Welcome announcement for new users

## Intent

Greet people who have just signed up and suggest what to do next. Hosted and self-hosted installs both get it, and administrators can change the wording.

## Goals and non-goals

- New users see a greeting with suggested next steps on the web dashboard until they dismiss it.
- People who already had an account do not see it.
- Administrators edit it, turn it off or delete it on the existing Announcements page.
- A later release never overwrites an administrator's wording.
- Not included: a progress checklist, the mobile app, a welcome email, a "restore default" button.

## Approaches

- **A. A "New subscribers" audience on Announcements (chosen).** Reuses the dashboard card, dismiss button, dismissal record and admin page. A deleted welcome announcement does not come back.
- **B. A separate welcome feature** with its own settings page and card. It could offer a restore button, but repeats most of what Announcements does.
- A copy per new user was ruled out: edits would not reach existing copies, and the admin list would fill up.

## Design

**Audience.** `AnnouncementScope` gains "New subscribers". Such an announcement is visible to a user whose account was created at or after the announcement's own creation time. It needs no new column. This also holds if an older announcement is switched to this audience. The form's help text explains the rule. The other audiences are unchanged. The audience is offered with and without tiers.

**Links and name.** Only for this audience:

- The body is Markdown. Raw HTML is stripped and unsafe links (such as `javascript:`) are not allowed. Single line breaks still show as line breaks.
- `{name}` in the title or body becomes the user's name. A name is always shown as plain text: it can never add formatting, links or HTML.
- The form says that both are supported.

Announcements for other audiences display exactly as they do now.

**Default announcement.** A migration adds it once: active, dismissible, type Success, no start or expiry date. Links are relative, so they work on any domain.

- Title: `Welcome to <app name>, {name}!` (the app name is filled in when the migration runs)
- Body:

```markdown
Thanks for signing up. Here is how to start getting alerts:

1. [Add a location](/dashboard/locations/create)
2. [Connect a notification channel](/dashboard/connect-channel)
3. [Create your first alert](/dashboard/alert-rules/create)
```

**Who counts as new.** Any account created after the upgrade, however it was created (sign-up form, Google or an administrator). On a new install that includes the first account. Factory reset already leaves announcements alone.

## Testing

Feature tests cover: an account older than the announcement does not see it and a newer one does; dismissing it; links render; HTML and unsafe links do not; a hostile name stays plain text; other audiences stay plain text; the admin form offers the audience; the migration adds the default. The migration also puts this announcement into every test database, so existing announcement tests must still pass with it there.

## Left to the builder

How the dashboard card renders the Markdown (the card's view comes from the announcements package, so only change what this needs) and the exact help text.
