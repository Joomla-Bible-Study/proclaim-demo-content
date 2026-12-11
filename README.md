# Proclaim Demo Content

Opt-in demo content for a fresh [Proclaim](https://github.com/Joomla-Bible-Study/Proclaim) install — a handful of teachers, a series, several messages, topics, a second location, and media referencing each server type Proclaim supports. Offered from the setup wizard; nothing in a fresh install depends on it.

## Why this is a separate repository

Demo content needs real images, and a demo worth opting into is easily 1–2 MB. Proclaim's own repository — and the package downloaded by every existing site on every update — should not carry that. Content here is a **build/runtime input**, not shipped code: Proclaim pins one release of this repo by URL and checksum, with no submodule link added to the existing `lib_cwmscripture` → `CWMScriptureLinks` → `Proclaim` chain.

## Format

`content/manifest.json` is the exact payload [`Cwmcontentimporter`](https://github.com/Joomla-Bible-Study/Proclaim/blob/11.0.0-dev/admin/src/Lib/Cwmcontentimporter.php) accepts on Proclaim 11: the sections `teachers`, `series`, `locations`, `messages`, `mediafiles` and `files`, each a list of plain objects. Entries refer to each other by a source `id` that only means something inside this file; the importer maps every one to a new row. Importing is additive and tracked: every row and file it creates is recorded in Proclaim's import-set manifest, so the set can be found again and removed cleanly.

`content/images/` holds the images that `files[]` entries copy into the site, the only binary content this repo ships. Video is demonstrated by YouTube link, never bundled.

## Versioning

Releases have their own semantic version, starting at `v1.0.0`, independent of Proclaim's. Each Proclaim release pins exactly one release of this repository, by URL and sha256, in `Cwmdemocontentfetcher::PINNED_RELEASE`. The setup wizard downloads that release and nothing else, so a new release here reaches sites only when a Proclaim release pins it. Each release's notes say which Proclaim version it was checked against, because the payload follows that version's importer rules.

## Distribution

Released as a GitHub release asset and catalogued in Akeeba Release System (ARS) as a `type: link` item — exactly how `pkg_proclaim` itself is distributed. One artifact serves the setup-wizard fetch, CI/E2E fixtures, and manual review, all from the same bytes. The archive's checksum is published alongside the release and pinned in the Proclaim package at release time, not fetched at runtime from this repo's own host.

## Checking and building

```bash
php build/build-archive.php --check           # check content/manifest.json
php build/build-archive.php 1.0.0             # check, then build dist/proclaim-demo-content-1.0.0.zip
```

The checks mirror the rules of Proclaim 11's importer and setup-wizard fetcher, so content that passes is content a site accepts, apart from what only a live site can tell: a title or alias it already has, or a topic or server it lacks. `--draft` builds with placeholder media, never for a release.

The archive holds `manifest.json` and a flat `images/` folder, nothing else, which is all the fetcher extracts. It's built the same way every time, so rebuilding a tag with the same PHP and libzip gives the same sha256 as the published asset. The script prints the `PINNED_RELEASE` lines to put in Proclaim's `Cwmdemocontentfetcher`.

## Status

See [Joomla-Bible-Study/Proclaim#2178](https://github.com/Joomla-Bible-Study/Proclaim/issues/2178) for the design discussion and [#2145](https://github.com/Joomla-Bible-Study/Proclaim/issues/2145) for the epic.

The content: three fictional teachers, two campuses, a four-message series and a two-message series on the Psalms, and a standalone message at the second campus. Together they show a co-taught message, an unpublished and an archived one, ten topics in use, and references that cross chapters.

For the first release:

- **Video.** One YouTube video, on "The Foundation of Faith", playing inline. YouTube is the only media type this set demonstrates, by decision. See [Credits](#credits).
- **No images.** Proclaim 11's importer copies `files[]` into the site but doesn't attach them to a teacher, series or message ([Proclaim#2553](https://github.com/Joomla-Bible-Study/Proclaim/issues/2553)), so this release ships none.
- **Live-checked** on Proclaim 11 (11.0.0-dev), Joomla 6.1.4, with CWM Scripture library 1.1.33. The set imported, rendered and was removed cleanly. References that cross chapters show correctly.
- **ARS cataloguing** comes after the first GitHub release. It needs a category and update stream created in the ARS admin, which has no API for them.

## Credits

**Video:** "Amazing Grace", performed by "The President's Own" United States Marine Band on its 2016 tour. It's embedded from the band's official YouTube channel, not copied or re-hosted.

The credit is the first paragraph of the message's text, because Proclaim's media records have no credit field yet ([Proclaim#2554](https://github.com/Joomla-Bible-Study/Proclaim/issues/2554)). Proclaim's simple mode doesn't show message text, so on a simple-mode site the credit isn't visible.

For the same reason, this release leaves out a clip whose terms require a notice next to the player.

## License

GNU General Public License v2 or later — see [LICENSE](LICENSE). Demo content authored for this repository is original and fictional; it does not represent any real person, sermon, or organization. The embedded video isn't part of this repository and belongs to its publisher; see [Credits](#credits).
