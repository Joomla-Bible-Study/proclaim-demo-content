# Proclaim Demo Content

Opt-in demo content for a fresh [Proclaim](https://github.com/Joomla-Bible-Study/Proclaim) install — a handful of teachers, two series, several messages, topics, a second location, and two credited YouTube videos on a YouTube server of the set's own. Offered from the setup wizard; nothing in a fresh install depends on it.

## Why this is a separate repository

Demo content needs real images, and a demo worth opting into is easily 1–2 MB. Proclaim's own repository — and the package downloaded by every existing site on every update — should not carry that. Content here is a **build/runtime input**, not shipped code: Proclaim pins one release of this repo by URL and checksum, with no submodule link added to the existing `lib_cwmscripture` → `CWMScriptureLinks` → `Proclaim` chain.

## Format

`content/manifest.json` is the exact payload [`Cwmcontentimporter`](https://github.com/Joomla-Bible-Study/Proclaim/blob/11.0.0-dev/admin/src/Lib/Cwmcontentimporter.php) accepts on Proclaim 11: the sections `servers`, `teachers`, `series`, `locations`, `messages`, `mediafiles` and `files`, each a list of plain objects. Entries refer to each other by a source `id` that only means something inside this file; the importer maps every one to a new row. Importing is additive and tracked: every row and file it creates is recorded in Proclaim's import-set manifest, so the set can be found again and removed cleanly.

`content/images/` holds the images that `files[]` entries copy into the site, the only binary content this repo ships. A teacher's or series' `image` names the `dest` of one of those entries; on import Proclaim copies it into the record's own folder and makes its thumbnail. Every image is drawn by `build/make-images.php` from plain shapes: original artwork, with no photographs and no fonts. The teachers are fictional, so their pictures are illustrated figures, never photos of a real person. Video is demonstrated by YouTube link, never bundled.

The set brings its own media server, "Demo YouTube", a YouTube server with no API key, and its media files use only that. It relies on no server the site already has, so nothing in the demo is a legacy server, and removing the set removes the server with it. Proclaim's setup wizard and legacy migration both leave the demo server out when they look for an existing YouTube server, so a site's own server and key are never mixed with it.

## Versioning

Releases have their own semantic version, starting at `v1.0.0`, independent of Proclaim's. Each Proclaim release pins exactly one release of this repository, by URL and sha256, in `Cwmdemocontentfetcher::PINNED_RELEASE`. The setup wizard downloads that release and nothing else, so a new release here reaches sites only when a Proclaim release pins it. Each release's notes say which Proclaim version it was checked against, because the payload follows that version's importer rules.

## Distribution

Released as a GitHub release asset and catalogued in Akeeba Release System (ARS) as a `type: link` item — exactly how `pkg_proclaim` itself is distributed. One artifact serves the setup-wizard fetch, CI/E2E fixtures, and manual review, all from the same bytes. The archive's checksum is published alongside the release and pinned in the Proclaim package at release time, not fetched at runtime from this repo's own host.

## Checking and building

```bash
php build/build-archive.php --check           # check content/manifest.json
php build/build-archive.php 1.2.0             # check, then build dist/proclaim-demo-content-1.2.0.zip
php build/make-images.php                     # redraw content/images/ (same bytes each run)
```

The checks mirror the rules of Proclaim 11's importer and setup-wizard fetcher, so content that passes is content a site accepts, apart from what only a live site can tell: a title, alias or server name it already has, or a topic it lacks. `--draft` builds with placeholder media, never for a release.

The archive holds `manifest.json` and a flat `images/` folder, nothing else, which is all the fetcher extracts. It's built the same way every time, so rebuilding a tag with the same PHP and libzip gives the same sha256 as the published asset. The script prints the `PINNED_RELEASE` lines to put in Proclaim's `Cwmdemocontentfetcher`.

## Status

See [Joomla-Bible-Study/Proclaim#2178](https://github.com/Joomla-Bible-Study/Proclaim/issues/2178) for the design discussion and [#2145](https://github.com/Joomla-Bible-Study/Proclaim/issues/2145) for the epic.

The content: three fictional teachers, two campuses, a four-message series and a two-message series on the Psalms, and a standalone message at the second campus. Together they show a co-taught message, an unpublished and an archived one, ten topics in use, and references that cross chapters.

Release 1.2.0:

- **Its own server.** The videos play from "Demo YouTube", a YouTube server the set creates and removes, instead of Proclaim's seeded "Legacy YouTube" server. Proclaim 11 accepts a `servers` section since [Proclaim#2191](https://github.com/Joomla-Bible-Study/Proclaim/issues/2191) and no longer imports media onto legacy servers, so this release needs a Proclaim that has that change; earlier 11.0.0-dev builds refuse it.
- **Images.** Each teacher and series has an illustrated image, linked on import (Proclaim 11 imports images since [Proclaim#2553](https://github.com/Joomla-Bible-Study/Proclaim/issues/2553)). Messages have none.
- **Video.** Two YouTube videos, playing inline: one on "The Foundation of Faith" and one on "A Life of Prayer". YouTube is the only media type this set demonstrates, by decision. Each carries its credit in the media file's own credit field, shown under the player. See [Credits](#credits).
- **Live-checked** on Proclaim 11 (11.0.0-dev), Joomla 6.1, with CWM Scripture library 1.1.33. The set imported, showed both credits under their players in simple mode, and was removed cleanly: rows, image folders and page views.
- **Listed in ARS** under [Proclaim Demo Content](https://www.christianwebministries.org/component/ars/releases/proclaim-demo-content.html) (category 8), as a link to the GitHub release asset. Earlier releases aren't listed: current Proclaim 11 can't import them.

Release 1.1.0 used Proclaim's seeded "Legacy YouTube" server. Release 1.0.0 had one video, its credit in the message text, and no images.

## Credits

Both credits are in the media files' credit field, so Proclaim shows them directly under the player in simple and full mode ([Proclaim#2554](https://github.com/Joomla-Bible-Study/Proclaim/issues/2554)).

- **"Amazing Grace"**, performed by "The President's Own" United States Marine Band on its 2016 tour. It's embedded from the band's official YouTube channel, not copied or re-hosted.
- **"The Lord's Prayer"**, a clip from *JESUS*, embedded from Jesus Film Project®'s official YouTube channel. Its [terms](https://www.jesusfilm.org/terms) allow embedding for ministry purposes, free of charge, with a clear notice next to the video that names Jesus Film as the source and links to www.jesusfilm.org. The credit does exactly that. They may ask for an embed to be removed, and a later release would drop it.

## License

GNU General Public License v2 or later — see [LICENSE](LICENSE). Demo content authored for this repository is original and fictional; it does not represent any real person, sermon, or organization. The embedded videos aren't part of this repository and belong to their publishers; see [Credits](#credits).
