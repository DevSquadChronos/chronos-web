---
name: how-to-test
description: "Generate a 'How can it be tested?' section for the current change. Use whenever the user asks 'how to test', 'how can this be tested', 'write test steps', 'testing instructions', or wants to document how a recent feature or fix should be verified by a tester or reviewer. Also trigger after finishing implementation when the user asks for a summary or wants to share testing steps in a PR description or ticket comment."
---

## Goal

Produce a concise, numbered list of testing steps in English that a developer or QA can follow to verify the change — without needing to read the code.

## How to gather context

Use **whichever source is available**, in this priority order:

1. **Conversation history** — if the current session already describes what was implemented, use that as the primary source. This is usually the most complete and accurate.
2. **Git diff** — run `git diff HEAD~1 HEAD` (or `git diff --cached` if nothing is committed yet) to see what changed.
3. **Branch name + recent commits** — run `git log --oneline -5` for quick orientation.

You don't need all three. One good source is enough. Don't over-research — the goal is to understand the user-facing behavior that changed, not to audit every line.

## What to focus on

Think from the tester's perspective: what do they actually open, click, type, or observe to confirm this works?

Focus on:
- **Where to navigate** (URL, page, menu, component)
- **What action to take** (fill in a field, click a button, submit a form, make a request)
- **What to expect** (what appears, disappears, changes, or is returned)

Cover the happy path first. Add one or two edge cases if they're obvious and important (e.g. clearing a filter, empty state, reset button).

## Output format

Post the result directly in the chat. No files. No headers beyond the title.

```
**How can it be tested?**

1. Go to [page/URL/section].
2. [Action]. Expect [result].
3. [Action]. Expect [result].
...
```

**Rules:**
- 3–8 steps. Never more than 10.
- Every step starts with an imperative verb: Go, Open, Type, Click, Submit, Clear, Reload, etc.
- Each step says what to **do** AND what to **see** — don't separate them into two steps unless necessary.
- Plain English. No code references, no class names, no implementation details.
- Don't mention "the code", "the component", "the property", or anything internal.
- Don't add preamble ("Here are the steps...") or a closing summary. Just the numbered list with the bold title above it.

## Examples

**Example — search filter added to a table:**
```
**How can it be tested?**

1. Go to the Programs page.
2. A "Program Name" text field now appears at the top of the filter row — type a partial name (e.g. "Alpha"). The table filters live to show only matching programs.
3. Clear the field. All programs return.
4. Click **Reset**. The name field clears along with all other filters.
```

**Example — new API endpoint:**
```
**How can it be tested?**

1. Send a GET request to `/api/v1/users/{id}/summary`.
2. Expect a 200 response with `name`, `email`, and `created_at` fields.
3. Send a request with an invalid ID. Expect a 404 with `{"error": "Not found"}`.
```
