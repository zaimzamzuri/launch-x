# Contributing

Thanks for helping. LaunchX stays small and fast on purpose, so a few rules come first.

1. **No new dependencies.** Plain PHP, plain JavaScript and CSS. No frameworks, no Composer or npm packages, no scripts, fonts or styles loaded from other servers. If something needs a library, write the small part you need.
2. **Schema changes are migrations.** A new numbered file in `database/migrations/`, applied with `php migrate.php`. See [.agents/rules/db-changes.md](.agents/rules/db-changes.md).
3. **Readable in both themes, usable on a phone.** Sentence case, labels on every field, 4.5:1 text contrast in light and dark, no sideways scrolling at 390 px.
4. **Tests pass.** Run the groups your change touches: [tests/README.md](tests/README.md). Add a check for what you fixed or built.

How the code fits together is in [AGENTS.md](AGENTS.md).

## Pull requests

- One change per pull request, with a short note on what it does and why.
- Sign off your commits (`git commit -s`): it says you wrote the change, or have the right to send it, under the [MIT license](LICENSE).
- For anything big, open an issue first so we can agree on the shape before you spend the time.

Found a security problem? See [SECURITY.md](SECURITY.md) instead of opening an issue.
