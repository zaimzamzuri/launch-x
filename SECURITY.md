# Security

## Reporting a problem

Please don't open a public issue for a security problem. Report it privately on GitHub instead: the repository's **Security** tab, then **Report a vulnerability**. Only the maintainer sees it.

Say what you found, how to make it happen, and what someone could do with it. You'll get an answer within a few days, and a fix as soon as it's ready. You'll be credited in the changelog unless you'd rather not be.

## What counts

Anything that lets someone see or change what they shouldn't: another member's data, admin pages, payments marked paid that weren't, files on the server, signing in as someone else. Problems in a site's own changes to LaunchX are that site's to fix.

## Supported versions

Fixes go into the latest release. Update with `git pull` (or a new deploy) and `php migrate.php`.
