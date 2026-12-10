---
name: pr-description-compact
description: Generate a pull request description that follows THIS repository's own pull request template (`.github/pull_request_template.md`), filled in from the git diff between two explicitly named branches. Only use this when the user invokes it as /pr-description-compact followed by a source branch name and a target branch name, both given explicitly — do not use it or guess branch names from a vague request like "write a PR description" or "describe my changes".
---

# PR Description (from the repo template)

Generates a pull request description that follows **this repository's own pull
request template**, filled in from the actual diff between two branches. The
output matches the template's section structure exactly, so it drops straight
into the PR body the reviewers already expect — no invented sections, nothing
dropped.

> This skill always uses the repo's `pull_request_template`. It no longer emits
> the old standalone Overview/Solution/Testing format; that shape only survives
> as the fallback when a repository has no template (see **Finding the template**).

## Invocation

This skill only runs when given exactly two branch names:

```
/pr-description-compact <source-branch> <target-branch>
```

Examples:

```
/pr-description-compact develop feature/123
/pr-description-compact feature/DTT-2 develop
```

The first argument is the source branch, the second is the target branch. If the
user invokes this without exactly two branches, ask for the missing one — never
default to `develop`, `main`, `master`, or infer a branch from the current
checkout. A wrong guess here produces a description for the wrong diff, which is
worse than asking.

## Finding the template

Locate the repository's PR template, in GitHub's own precedence order, and read
it verbatim:

1. `.github/pull_request_template.md` (or `.github/PULL_REQUEST_TEMPLATE.md`)
2. `.github/PULL_REQUEST_TEMPLATE/*.md` — if several exist, use the one the user
   named, else the default/first, else ask which
3. root `pull_request_template.md`, or `docs/pull_request_template.md`

The description you produce MUST use that file's exact section headers, in the
same order, with nothing added and nothing removed. Only the content under each
header (and the state of its checkboxes) changes.

If the repository has **no** template, fall back to the three-section
`## Overview` / `## Solution` / `## Testing` format, and say in your reply that
no template was found so the compact fallback was used.

## Gathering the diff

Confirm both branches exist before doing anything else:

```bash
git rev-parse --verify <source-branch>
git rev-parse --verify <target-branch>
```

Then inspect the actual change set:

```bash
git diff --name-status <source-branch>...<target-branch>
git diff <source-branch>...<target-branch>
git log <target-branch> --not <source-branch> --oneline
```

Read the changed files in the working tree when the diff alone doesn't make the
intent clear. Commit messages and the branch name often carry the intent (a
ticket key, a feature name) that the code alone doesn't state — but the
description must primarily reflect the actual changes in the diff, not what the
branch name implies.

## Filling each section

Keep every section header and its order exactly as the template has them. Then:

- **Task / "What?" section** — state what this PR changes and why, in 1–2 short
  paragraphs. Link the related Jira issue when it can be identified from the
  branch name (e.g. `feature/DTT-123`), a commit message, or other repo context,
  as a markdown link. If you don't know the real Jira base URL for this project,
  keep `https://example.com/` and say in your response it needs swapping in —
  don't invent a domain. Avoid throat-clearing ("This PR aims to…").
- **Checklists** — tick ONLY boxes you can back with the diff or with evidence
  from this session. Tick, when true:
  - "new migrations" → a migration file is added/changed
  - "commands to run" (seeders, custom commands) → one is added or required
  - "new dependencies" → `composer.json` / `package.json` (or lockfiles) changed
  - "new environment variables" → `.env.example` / config changed
  - "corresponding changes to the documentation" → docs/constitution/README changed
  - "I have added tests" → test files are added or updated in the diff
  - "code follows the style guidelines" → only if a formatter/linter actually ran
    green in this session (e.g. Pint, ESLint); otherwise leave it
  Leave the rest **unchecked** for the human author — these are attestations only
  they can make: self-review, "I ran the feature", "I tested the main flow", "no
  new warnings/errors", "tests pass locally" (unless repo evidence supports it),
  "I merged the source branch", responsivity tests. Never tick a box you can't
  back; an over-ticked checklist is worse than an honest one.
- **How can it be tested? / Testing** — always the steps from the `how-to-test`
  skill (invoke it via the Skill tool and follow its rules). Put them under the
  template's own testing header; drop how-to-test's own `**How can it be
  tested?**` title so two titles don't stack. Keep its plain-English, tester-facing
  voice (no class names, file paths or internals for anything with a UI surface);
  a test command belongs in the list only when the change has no UI surface at
  all. Its step budget wins: 3–8 steps, never more than 10, each an imperative
  that states the action and what the tester should see.
- **Evidence** — leave the template's placeholder/comment in place. Claude cannot
  produce screenshots or video, so the author supplies them; say in your reply
  that Evidence is still required from the author.
- **Side effects / scope** — tick based on the real diff scope ("only changes what
  the task requires" vs "also changes other parts"); if the second, list what and
  why, from the diff.

## Evidence rules

Every statement must be traceable to the diff, a changed file's content, a commit
message, the branch name, or other repo context — never invented. If something
can't be determined this way, omit it rather than guessing. This applies
especially to:

- Jira issues — include one only with reasonable confidence, never a guessed
  ticket number or domain.
- Testing claims — describe what a reviewer should check, not what you assert
  already passed. Never claim tests were run or pass unless repo evidence (a
  report, a CI log referenced in commits) actually supports it.
- Checklist boxes and Solution/What points — each ticked box and each claim must
  map to something actually visible in the diff or this session's evidence.

## Output

The output is meant to be pasted straight into GitHub's PR description field, so
deliver it as **raw markdown inside one fenced code block** — nothing before it,
nothing after it. No preamble ("Here's the PR description"), no summary; put
caveats inline instead (e.g. next to an uncertain Jira link, or a note that
Evidence is still needed).

Use a ```markdown fence so the reader copies the source, not rendered text. Do
not split the description across several blocks, and do not render any part of it
outside the fence. The section headers must match the repo template exactly; only
the content under each — and the checkbox states — change. Keep the template's
HTML comments only where they still guide the author (e.g. the Evidence
placeholder); drop a comment once you've answered what it asks.
