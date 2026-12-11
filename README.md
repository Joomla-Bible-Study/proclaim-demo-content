# Proclaim Demo Content

Opt-in demo content for a fresh [Proclaim](https://github.com/Joomla-Bible-Study/Proclaim) install — a handful of teachers, a series, several messages, topics, a second location, and media referencing each server type Proclaim supports. Offered from the setup wizard; nothing in a fresh install depends on it.

## Why this is a separate repository

Demo content needs real images, and a demo worth opting into is easily 1–2 MB. Proclaim's own repository — and the package downloaded by every existing site on every update — should not carry that. Content here is a **build/runtime input**, not shipped code: Proclaim references a release of this repo by version and checksum, with nothing pinned and no submodule link added to the existing `lib_cwmscripture` → `CWMScriptureLinks` → `Proclaim` chain.

## Format

`content/manifest.json` is the exact payload [`Cwmcontentimporter`](https://github.com/Joomla-Bible-Study/Proclaim/blob/11.0.0-dev/admin/src/Lib/Cwmcontentimporter.php) accepts on Proclaim 11: the sections `teachers`, `series`, `locations`, `messages`, `mediafiles` and `files`, each a list of plain objects. Entries refer to each other by a source `id` that only means something inside this file; the importer maps every one to a new row. Importing is additive and tracked: every row and file it creates is recorded in Proclaim's import-set manifest, so the set can be found again and removed cleanly.

`content/images/` holds the images that `files[]` entries copy into the site, the only binary content this repo ships. Video is demonstrated by YouTube link, never bundled.

## Versioning

Tagged against the Proclaim schema version it was authored against (e.g. `v11.0.0`), not a single moving "latest" — schema drift between what an archive expects and what an older Proclaim install has is the reason. The setup wizard requests the newest release compatible with the installed schema, not simply the newest tag.

## Distribution

Released as a GitHub release asset and catalogued in Akeeba Release System (ARS) as a `type: link` item — exactly how `pkg_proclaim` itself is distributed. One artifact serves the setup-wizard fetch, CI/E2E fixtures, and manual review, all from the same bytes. The archive's checksum is published alongside the release and pinned in the Proclaim package at release time, not fetched at runtime from this repo's own host.

## Checking and building

```bash
php build/build-archive.php --check           # check content/manifest.json
php build/build-archive.php 11.0.0            # check, then build dist/proclaim-demo-content-11.0.0.zip
```

The checks mirror the rules of Proclaim 11's importer and setup-wizard fetcher, so content that passes is content a site accepts, apart from what only a live site can tell: a title or alias it already has, or a topic or server it lacks. `--draft` builds with placeholder media, never for a release.

The archive holds `manifest.json` and a flat `images/` folder, nothing else, which is all the fetcher extracts. It's built the same way every time, so rebuilding a tag with the same PHP and libzip gives the same sha256 as the published asset. The script prints the `PINNED_RELEASE` lines to put in Proclaim's `Cwmdemocontentfetcher`.

## Status

See [Joomla-Bible-Study/Proclaim#2178](https://github.com/Joomla-Bible-Study/Proclaim/issues/2178) for the design discussion and [#2145](https://github.com/Joomla-Bible-Study/Proclaim/issues/2145) for the epic.

The content: three fictional teachers, two campuses, a four-message series and a two-message series on the Psalms, and a standalone message at the second campus. Together they show a co-taught message, an unpublished and an archived one, ten topics in use, and references that cross chapters.

Still open before the first release:

- **Video.** `mediafiles[0].params.filename` is a placeholder. YouTube is the only media type this set demonstrates, by decision, so it needs real, rights-clear public videos that will stay up.
- **Images.** Proclaim 11's importer copies `files[]` into the site but doesn't attach them to a teacher, series or message, so an image here wouldn't show anywhere yet.
- **A live check** of the grown content on a Proclaim 11 site: import, render every state, remove.
- **ARS cataloguing** comes after the first GitHub release. It needs a category and update stream created in the ARS admin, which has no API for them.

## License

GNU General Public License v2 or later — see [LICENSE](LICENSE). Demo content authored for this repository is original and fictional; it does not represent any real person, sermon, or organization.
