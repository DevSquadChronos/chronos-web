# Docs authoring

Documentation is organised in **collections**: independent doc sets, each a folder of markdown
pages served below its own URL path. Collections are declared in `config/docs.php`:

```php
'collections' => [
    'system' => ['title' => 'Documentation', 'path' => 'docs'],
    'api'    => ['title' => 'API Reference', 'path' => 'docs/api'],
],
```

| Key           | Required | Notes                                                                    |
| ------------- | -------- | ------------------------------------------------------------------------ |
| `title`       | yes      | Header title, and the heading in `llms.txt`.                             |
| `path`        | yes      | URL path, e.g. `docs` (system docs) or `docs/api`. Collections may nest. |
| `directory`   | no       | Defaults to `resources/docs/<key>`.                                      |
| `description` | no       | Used in `llms.txt`.                                                      |

To add a doc set (self-hosting, usage examples, desktop install, ...): add an entry to
`config/docs.php` and put its pages in `resources/docs/<key>/`. Routes, sidebar, header switcher
(shown once there are two or more collections), markdown endpoints, the search index (`<path>/search-index.json`, read by the header search box), `llms.txt` and the sitemap
all pick it up. A collection at `docs` can sit next to one at `docs/api`; the deeper path wins, so
do not give an outer page the slug of an inner path segment (a test guards this).

There is no navigation file: the sidebar, ordering and previous/next links are discovered
from the files themselves. To add a page, create one `.md` file. Nothing else needs editing.

## Layout

```
resources/docs/<collection>/
  01-getting-started/        # section folder: NN-name
    introduction.md          # page
  02-authentication/
    api-keys.md
```

- Pages live exactly one folder deep: `resources/docs/<collection>/<NN-section>/<slug>.md`.
- The numeric prefix of the folder orders the sections (`2` before `10`). Keep the prefix unique per section.
- The page slug is the file name without `.md`, becomes the URL (`/<collection path>/<slug>`, `/docs/api/<slug>` for the API),
  must match `[a-z0-9-]+` and must be unique across all sections of its collection.

## System docs layout

The `system` collection (`resources/docs/system/`, served at `/docs`) has reserved section folders so
parallel content work never collides. Use exactly these folder names and `section` labels:

| Folder               | `section` label | Owner                                 |
| -------------------- | --------------- | ------------------------------------- |
| `01-getting-started` | Getting Started | Foundation (`introduction.md`)        |
| `02-using-chronos`   | Using Chronos   | Content task: using the web app       |
| `03-desktop-app`     | Desktop App     | Content task: install and use the app |
| `04-self-hosting`    | Self-Hosting    | Content task: initialize self-hosted  |

Never give a system page the slug `api`: `/docs/api` belongs to the API collection and hides it.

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

Images live under `public/images/docs/`. For dark theme support, keep each screenshot in a `light/`
and a `dark/` folder with the same file name and reference the light one; the dark twin is shown
automatically in dark mode:

```
![Settings page](/images/docs/external-api/light/01-settings.png)   # also needs dark/01-settings.png
```

Callouts use blockquotes with a marker on the first line: `[!NOTE]`, `[!TIP]` or `[!WARNING]`.

```
> [!WARNING]
> Keep API keys out of client-side code.
```

## Keeping docs in sync

Docs change in the same commit or PR as the behavior they describe (constitution, Principle I).

- A change to the External API updates the matching page in `api/`.
- A change to a workflow a person sees or does updates `system/`: `02-using-chronos` for web app
  screens and flows, `03-desktop-app` for what the desktop app shows, records or needs from the
  server, `04-self-hosting` for install, `.env`, queue, scheduler, storage and update steps.
- Explain the new flow in the reader's terms (what to do, in what order, what they will see, who is
  allowed), and rename or remove anything that no longer exists.
- Internal refactors need no docs change; say so in the PR description.

## Guard

`tests/Feature/Docs` renders every page. A broken front matter block, a duplicate slug
or mixed section labels in one folder fails that test and names the offending file.
