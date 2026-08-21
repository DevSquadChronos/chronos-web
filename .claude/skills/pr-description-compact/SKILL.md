---
name: pr-description-compact
description: Generate a concise pull request description (Overview / Solution / Testing only) from the git diff between two explicitly named branches, for projects that use this shorter PR format instead of the full template. Only use this when the user invokes it as /pr-description-compact followed by a source branch name and a target branch name, both given explicitly — do not use it or guess branch names from a vague request like "write a PR description" or "describe my changes".
---

# PR Description (Compact)

Generates a concise pull request description from the actual diff between two branches. This is the short three-section format some projects use instead of the full template (see the sibling `pr-description` skill for that one) — same evidence discipline, much less ceremony.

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

The first argument is the source branch, the second is the target branch. If the user invokes this without exactly two branches, ask for the missing one — never default to `develop`, `main`, `master`, or infer a branch from the current checkout. A wrong guess here produces a description for the wrong diff, which is worse than asking.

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
```

Read the changed files in the working tree when the diff alone doesn't make the intent clear — e.g. a renamed variable is obvious from the diff, but a new controller method's purpose usually isn't until you see how it's called elsewhere. Also check commit messages and the branch name itself:

```bash
git log <target-branch> --not <source-branch> --oneline
```

They often carry the intent (a ticket key, a feature name) that the code alone doesn't state — but the description must primarily reflect the actual changes in the diff, not what the branch name implies.

## Writing the description

The description contains exactly three sections, nothing more:

```markdown
## Overview

## Solution

## Testing
```

Keep the whole thing scannable in under a minute — this format exists specifically so reviewers don't have to wade through a checklist to find out what changed.

- **Overview** — 1-2 short paragraphs on what this PR changes and why it matters. Include the related Jira issue when it can be identified from the branch name (e.g. `feature/DTT-123`), a commit message, or other repo context — as a markdown link, `Related issue: [DTT-123](https://example.com/)`. If you don't know the real Jira base URL for this project, keep `https://example.com/` as the link and say in your response that the URL needs to be swapped in — don't invent a domain. Avoid throat-clearing like "This PR aims to..." or "The goal of this PR is to..." — just state what changed.
- **Solution** — 3-6 bullets summarizing the main implementation changes. Focus on meaningful architectural or user-facing changes, not a file-by-file listing. Skip implementation details that don't help a reviewer understand the change.
- **Testing** — 3-6 concrete steps a reviewer can follow, derived from the actual routes/pages/commands touched (e.g. "Go to Settings > Security" if that's the page changed, or a specific `php artisan test --filter=...` for backend-only changes with no UI surface). Never claim tests were run or pass unless the repo evidence (a report, a CI log referenced in commits) actually supports that — describe what *should* be verified, not what already was, unless you have real proof it was.

## Evidence rules

Every statement must be traceable to the diff, a changed file's content, a commit message, the branch name, or other repo context — never invented. If something can't be determined this way, omit it rather than guessing or writing something plausible-sounding. This applies especially to:

- Jira issues — include one only with reasonable confidence, never a guessed ticket number or domain.
- Testing claims — describe what a reviewer should check, not what you're asserting already passed.
- The Solution bullets — each one should map to something actually visible in the diff, not an inferred side effect you didn't check.

## What this format deliberately omits

Do not add a checklist, and do not add `Why?`, `How?`, `How can it be tested?`, `Screenshot/Video`, or `Anything else?` sections — those belong to the full template, not this one. Do not repeat the same point across Overview and Solution. Do not enumerate every changed file. Prefer concrete language over generic statements.

## Output

Reply with **only** the completed description — no preamble ("Here's the PR description"), no summary after it, no explanation of what you inferred (put caveats inline, e.g. next to an uncertain Jira link). The section headers must stay exactly `## Overview`, `## Solution`, `## Testing` — only the content under each changes.

```markdown
## Overview

<1-2 concise paragraphs, plus a related-issue link if one was identified>

## Solution

- <main change>
- <main change>
- <main change>

## Testing

1. <testing step>
2. <testing step>
3. <testing step>
```
