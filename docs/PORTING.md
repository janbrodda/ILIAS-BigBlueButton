# Porting and verification

## Provenance and scope (2026-10-27)

- Original: https://github.com/Minervis-GmbH/BigBlueButton-Ilias-Plugin (`upstream`).
- Fork: git@github.com:janbrodda/ILIAS-BigBlueButton.git (`origin`, public: https://github.com/janbrodda/ILIAS-BigBlueButton).
- Full, non-shallow history and all eight upstream tags fetched, without rewriting commits.
- ILIAS 10 baseline: upstream `release_10`, `7ab8469763baa9d5b23570805d360512f0ce36c4` (2026-09-24).
  Newest dedicated upstream 10 branch; master is not the installation target.
- ILIAS 9 source: unmodified tag `release_9`, `b2053fe5837796a9b96e91cfeac569251b537d5d`, plugin 3.0.
- Plugin ID `xbbb`, tables, object IDs, meeting-ID formula and DB steps 1–10 retained.
- License.txt, copyright notices and vendored dependency licenses retained.
  No dependency version updates; no H5P dependency exists in this plugin.
  Minimal PHP 8.4 vendor type patches on release_11 are listed separately below.

## Reference core versus actual runtime

`C:\dev\projects\ILIAS` was read only; neither branch nor worktree was changed.
Reference branch heads: 10 = `2d8c4ed0319cbd4c8cdf08df9ca879c74962a3ec` (10.3),
11 = `85b3c366fb96246b267a5dffbad25e93d8afa0b3` (11.0 beta1),
9 = `f31924396ddf620f05233aad2f72487d970e7e58`.
Those are **not** the runtime versions. Tests use released srsolutions images,
pinned by digest in `dev/images.json`; version constants and PHP versions are
reported by the tests. Image digests, rather than an assumed Git commit for
the image contents, identify the runtime sources.

## ILIAS 10 changes (plugin 3.1.1)

- `ilObject2::cloneObject()` invokes `doCloneObject(ilObject2, int, ?int)`,
  not upstream's `doClone()`. Implement the actual hook, fix the misspelled
  session-limit setter and preserve duration, dial number and presentation URL.
  Failed regression on upstream: clone duration reset to zero.
- Initialize the typed session-limit message; cloning an unconfigured object
  previously passed null into a string setter.
- Cast optional numeric form inputs to integers. Real-browser save of blank
  duration/participant fields failed upstream; now persists zero.
- Preserve false in `getPublish()` rather than always returning true.
- Guest bootstrap locates the ILIAS root from the installed file location,
  not request SCRIPT_FILENAME or the current working directory.
- Guest form keeps the actual request scheme instead of forcing HTTPS.
  Attribute values and meeting title are escaped; nullable password comparison
  avoids `trim(null)`; absent reference parameters and non-BBB objects fail 404.
- Guest language starts from ILIAS's installed language instead of always German.
- Terms value zero no longer counts as acceptance; rejected session limits or
  failed guest login no longer lead to a join redirect.
- Compatibility metadata intentionally targets 10 only. Versions 8/9 have not
  been tested with the port; upstream version 3.0 remains the upgrade source.

## Completed ILIAS 10 tests

- ILIAS 10.12 (2026-10-06), PHP **8.2.35 and 8.3.36**, independent fresh DBs.
- Composer classmap build, CLI artifact build, plugin install/activation/update;
  all ten plugin classes load against real core classes.
- Synthetic object create/read/update, online flag, Unicode, stable meeting ID,
  clone and persisted settings; false publish flag.
- Signed synthetic BBB API: version, create, running, participant/moderator URL,
  end, empty recordings list. Apache guest GET/POST, scheme, escaping, consent,
  redirect and rejection of another object type tested on both PHP versions.
- Actual browser: login, content page, properties, save with empty numeric inputs;
  SQL confirmed Unicode welcome and zero numeric values persisted.
- Real BBB supplied by operator: API reachable, unique synthetic meeting created
  with recording disabled and 5-minute duration, info read, both join roles
  accepted by the real API, then meeting ended. No existing meetings or recordings
  changed. No credentials or signed join tokens committed.

## Upgrade 9 → 10 and rollback

- Dedicated source ILIAS **9.24 / PHP 8.2.35**, original upstream plugin 3.0.
  Two fixtures: online/offline, Unicode, duration 37, participant cap 13, sequence 4,
  dial number, presentation URL, guest/download flags and global limits.
- App stopped before transactional full DB dump and read-only tar archives of
  public data, private data and original plugin code. SHA-256 archives/manifests
  retained locally under ignored `dev/runtime/backups/ilias-bbb-9-source-20261027-140034`.
- Restored to new volumes/DB, moved public files/plugin to ILIAS 10 locations by
  mounting their copied volumes there, installed port code, rebuilt and ran
  core then plugin update; **never uninstalled**.
- Verified in a fresh replay `ilias-bbb-9to10-verified` **before edit tests**:
  exact ordered logical contents of both plugin tables, public/private source
  content-file SHA-256, both fixtures readable and subsequently editable.
- Separate rollback `ilias-bbb-9-restore`: original 9 image and plugin, both
  logical tables identical; all original plugin files and content files verified
  by SHA-256; both original fixtures readable.
- Checks exclude client.ini.php (environment-specific) and ilias.log (runtime).
  Complete archives still contain them. Root key_rotation.php changes when setup
  rotates keys; delivery_method.php gains the core's external-data-directory
  setting on 10. These two generated configs were inspected and are separately
  excluded from post-setup file equality, not mistaken for content loss.
- Early lab runs exposed wrong 9 CLI flags/autoload path and Windows CRLF in
  generated manifests. Scripts corrected. The first upgrade replay was used for
  exploratory writes; a new replay performed integrity verification first.

## ILIAS 11 (plugin 3.2.0)

Branch created directly from the published, checked release_10 commit
`a035a8e494602b634a872a7ecb1c94b2e222b636`. Historical upstream heads were
published unchanged, with the original upstream 10 tip additionally available
as `upstream-history/release_10`; no force or mirror push.

### Actual interface changes

- ILIAS 11 adds modern dependency bootstrapping. A direct call to
  `ilInitialisation::initILIAS()` from the guest endpoint fails with missing
  `ILIAS\Data\Factory`. Like the real 11 login endpoint, load
  `artifacts/bootstrap_default.php` and enter `ILIAS Legacy Initialisation Adapter`,
  retaining the existing guest/WebDAV context before entering the adapter.
- Core Composer discovery includes `GuestLink` from guest.php. Previously,
  classmap loading executed the guest request during `cli/setup.php build`,
  breaking LegalDocuments/DataProtection artifact construction with an array
  instead of a DI Container. Guard direct request execution by the actual script
  filename. `dev/tests/autoload.php` checks no output, cwd change or DIC creation
  when loading the class before ILIAS startup. Build passes without core patches.
- Repository object/plugin GUI signatures used by this plugin remain compatible
  in the reference branches and in the actual 11.5 runtime; all plugin classes
  load and the corrected 10 clone hook continues to work. No speculative API
  rewrites or unrelated dependency upgrades were made.
- Three tracked vendor constructors need explicit nullable parameters on PHP 8.4;
  see `VENDORED_PATCHES.md`. Full-tree strict scans (116 deployed PHP files)
  pass on both PHP 8.3 and 8.4, including otherwise-unused recording text-track
  and enum collection classes. No suppression was added to hide these warnings.

### Completed runtime tests

- Independent fresh installs: ILIAS **11.5 (2026-10-06)**, PHP **8.3.36 and 8.4.27**.
  Pinned image digests in `dev/images.json`, not the local 11 beta reference.
- CLI core artifacts, install/activation/update, classmap-side-effect regression,
  strict syntax/deprecation scan, object persistence/cloning and Apache guest
  GET/POST tests pass on both versions. Synthetic API also supplies a recording
  row and accepts publish/delete endpoints (a protocol stub, not real media).
- Real browser on PHP 8.4: login, room content, start, running-room view, end,
  synthetic recording row with presentation/download links, property form save
  of Unicode and blank numbers (SQL confirmed zeros), plugin administration,
  configuration open and save (success message confirmed).
  End command was also checked directly through the authenticated web controller;
  browser automation had intermittent click errors, not PHP exceptions.
- Real operator-provided BBB API under PHP 8.4: unique non-recorded temporary
  meeting, meeting info, viewer/moderator join acceptance, successful cleanup.

### Upgrade 10 → 11 / rollback to 10

- Consistent stopped-app backup of checked 10.12 / plugin 3.1.1, including
  unchanged 9-origin online/offline fixtures, full DB and both file volumes plus
  the exact original plugin tree. Retained under
  `dev/runtime/backups/ilias-bbb-9to10-verified-20261027-140839`.
- Separate `ilias-bbb-10to11` DB/volumes and pinned 11.5 / PHP 8.4 image:
  core then plugin update, no uninstall. **Before further write tests**, both
  complete plugin tables matched the backup's ordered logical contents and
  original public/private content files passed SHA-256 verification. Then both
  representative source objects were read, edited, reloaded and restored to their
  original fixture values; full synthetic smoke/Apache tests also passed.
- Separate `ilias-bbb-10-restore`: original 10 image and original 3.1.1 plugin
  restored. Both logical tables, original content files and original plugin files
  verified; both original fixtures readable under 10.12 / PHP 8.3.36.
- In addition to the generated-config exceptions above, root `base_dir.php` and
  `http_path.php` are rebuilt for the new installation path/URL. They are archived
  intact, but excluded from post-setup content equality. No learner/plugin file
  is excluded by these exact root-filename exceptions.
- Backups/volumes retained. Older completed BBB labs were stopped to conserve
  Docker resources; no H5P container was stopped, changed or removed by this work.

### Core/image observations

Initial 9-image CLI paths/options differ (`setup/setup.php`, `--plugin`,
`libs/composer/vendor/autoload.php`); scripts handle them. The misleading 11 build
DI failure was isolated to the plugin's entrypoint side effect and fixed there,
not worked around in core. The 11 image additionally serves a 404 for the core
asset `assets/js/moment-with-locales.min.js`; this did not block the tested forms
and is not patched in the plugin. No production or local ILIAS core changes.

## Limits and release conditions

- No production approval: synthetic small data sets, no load/security audit,
  no real learner migration and no full multi-user permission matrix.
- Real API acceptance is **not** an audiovisual browser conference test.
  Webcam/audio, real recording creation/playback/download, presentation fetch
  and optional Minervis video-export addon remain operator acceptance tests.
  Real recording publication/deletion was deliberately not exercised.
- Upstream has no functional XML export/import (`getXmlRepresentation()` returns
  empty; importer does nothing; supports_export disabled). This port preserves
  that limitation, does not advertise export/import or invent learner results.
  Recordings are stored on BBB, not in ILIAS file volumes, and require their own
  server-side backup. This lab does not back up the operator's BBB server.
- Existing H5P projects were not modified. No backups or named volumes deleted.

## Installation / upgrade

Back up the complete ILIAS DB, public/private data, configuration and old plugin
code consistently, and verify restore before upgrading. Do not uninstall xbbb.
Place `release_10` for ILIAS 10 or `release_11` for ILIAS 11 in
`public/Customizing/global/plugins/Services/Repository/RepositoryObject/BigBlueButton`.
From the ILIAS root run the normal supported Composer classmap/artifact build,
then core setup update and `php cli/setup.php update -y --legacy-plugin BigBlueButton`.
For a fresh plugin install use `install --legacy-plugin BigBlueButton` or the
plugin administration screen. Configure the BBB URL/salt in plugin administration.
Keep secrets out of Git. Never use lab passwords or the lab compose file in production.
