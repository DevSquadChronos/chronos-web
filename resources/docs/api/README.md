# API docs authoring

The API documentation at `/docs/api` is built from the markdown files in this folder.
There is no navigation file: the sidebar, ordering and previous/next links are discovered
from the files themselves. To add a page, create one `.md` file. Nothing else needs editing.

## Layout

```
resources/docs/api/
  README.md                  # this file, not a page
  01-getting-started/        # section folder: NN-name
    introduction.md          # page
  02-authentication/
    api-keys.md
```

- Pages live exactly one folder deep: `resources/docs/api/<NN-section>/<slug>.md`.
- The numeric prefix of the folder orders the sections (`2` before `10`). Keep the prefix unique per section.
- The page slug is the file name without `.md`, becomes the URL (`/docs/api/<slug>`),
  must match `[a-z0-9-]+` and must be unique across all sections.

## Front matter

Every page starts with a front matter block:

```
---
title: Introduction
section: Getting Started
order: 1
description: Optional one-line summary, used as the meta description and the page lead.
---
```

| Key           | Required | Notes                                                                  |
| ------------- | -------- | ---------------------------------------------------------------------- |
| `title`       | yes      | Page title and sidebar label.                                          |
| `section`     | yes      | Sidebar group label. Every page in one folder must use the same value. |
| `order`       | yes      | Integer. Position inside the section, ties broken by `title`.          |
| `description` | no       | One line.                                                              |

The page title is rendered as the page heading, so start the body with `##` headings.
`##` and `###` headings get anchors and feed the "On this page" list.

## Markdown

GitHub-flavored markdown: tables, task lists, strikethrough, autolinks. Raw HTML is stripped.

Fenced code blocks get a language label and a copy button, so always state the language:

````
```bash
curl https://example.com/api/external/users
```
````

Callouts use blockquotes with a marker on the first line: `[!NOTE]`, `[!TIP]` or `[!WARNING]`.

```
> [!WARNING]
> Keep API keys out of client-side code.
```

## Guard

`tests/Feature/Docs` renders every page. A broken front matter block, a duplicate slug
or mixed section labels in one folder fails that test and names the offending file.
