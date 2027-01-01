# boxing_canada_portal

Membership tools for Boxing Canada: the Boxing Canada National Portal, delivered as a WordPress plugin for portal.boxingcanada.org. It covers Digital Record Books, medical forms, sanctions, events, travel passes, coach relationships, club managers, Safe Sport, and NCCP coach certification and evaluations.

## Repository layout

| Folder | What it holds |
|---|---|
| `plugin/boxing-canada-portal/` | The WordPress plugin, ready to zip and install, including the compiled interface. `INSTALL.md` inside is the installation and operation guide. |
| `learning/boxing-canada-learning/` | Boxing Canada Learning, a plugin of its own: online courses at `/learning/` with quizzes, branching and live classes. Plain PHP and JavaScript, no build step. To release, change its version (header, `BCL_VERSION`, readme.txt) and merge. |
| `feedback/boxing-canada-feedback/` | Boxing Canada Feedback, a plugin of its own: bilingual feedback forms at `/feedback/` and graphs of the answers for any page or plugin. Plain PHP and JavaScript, no build step. To release, change its version (header, `BCFB_VERSION`, readme.txt) and merge. For use from other plugins: [docs/feedback.md](docs/feedback.md). |
| `hall-of-fame/boxing-canada-hall-of-fame/` | Boxing Canada Hall of Fame, a plugin of its own: members' profiles at `/hall-of-fame/`, in any page (shortcode) and on other websites, with suggestions from visitors that need approval. Plain PHP and JavaScript, no build step. To release, change its version (header, `BCHOF_VERSION`, readme.txt) and merge. The profiles and photos themselves are **not** in this repository. See [docs/hall-of-fame.md](docs/hall-of-fame.md). |
| `athlete-review/boxing-canada-athlete-review/` | Boxing Canada Athlete Review, a plugin of its own: bout reviews at `/athlete-review/` for coaches and boxers, with the bout video and its ring-map animation in two YouTube players kept in step from one set of controls, and the punch, distance and referee statistics. The bouts come from the private `bout-analysis` repository, read with a token. Plain PHP and JavaScript, no build step. To release, change its version (header, `BCAR_VERSION`, readme.txt) and merge. No bout data is in this repository: the test data is made up. See [docs/athlete-review.md](docs/athlete-review.md). |
| `source/` | The interface source (`portal-app.jsx`, React) and `coach-pathway.json`, the starting coaching pathway. `npm run build` compiles them into the plugin. |
| `tests/` | Server-rule tests and a browser walkthrough of the coach evaluation flow, run against a throwaway WordPress site. |
| `docs/` | Guides for developers of other apps, such as `membership-cards-api.md` for reading membership cards. |
| `scripts/` | `build-zip.sh` makes the installable zip; `bump-version.sh` sets the plugin version for a release. |
| `.github/workflows/` | `release.yml` publishes a release when a version tag is pushed; `ci.yml` checks pull requests. |

## Build

```
cd source
npm install
npm run build      # compiles portal-app.jsx and the CSS into the plugin, and copies coach-pathway.json to plugin data/
npm run seed       # only if the demo data in portal-app.jsx changed: regenerates plugin data/demo-seed.json
cd ..
scripts/build-zip.sh   # writes dist/boxing-canada-portal.zip
```

Commit the compiled files in `plugin/` along with the source change, so the plugin folder is always installable as-is.

## Test

The setup script needs PHP 8.1+ (with pdo_sqlite) and git. It builds a WordPress site on SQLite, with this repo's plugin linked in and activated.

```
tests/setup-wordpress.sh
php -S localhost:8080 -t tests/.wordpress/site tests/router.php    # leave running
python3 tests/api_test.py    # access rules for Square intake, shared evaluations and files
python3 tests/ui_test.py     # needs Playwright: walks the evaluation flow as admin, evaluator and coach
python3 tests/memory_test.py  # memory at the live site's size under a 256 MB PHP limit
python3 tests/scale_test.py  # speed at real size (10,000 members): imports and data loading
python3 tests/multi_role_test.py  # members with several roles: switching, coach lists, who may change roles
python3 tests/boxing_books_test.py  # boxing books: the camera, reading (with a stand-in service), checking, verifying, access
python3 tests/trackie_sync_test.py  # automatic Trackie import: schedule, fetching, importing, the screen
python3 tests/cards_test.py  # membership cards: issuing, who sees what, app keys, replacing, scan log, rate limit
python3 tests/cards_ui_test.py   # needs Playwright and ffmpeg: My card, camera scanning, printing
python3 tests/screening_test.py  # Screening Policy: who sees records and files, what members may change
python3 tests/screening_ui_test.py  # needs Playwright: sign-in reminder, uploading a document, approving it
python3 tests/club_audits_test.py  # needs Playwright: Club Audits: auditors, filling in, review, certification, who can read
python3 tests/bout_finder_test.py  # needs Playwright: Bout Finder: requests, matching, what coaches see of each other, contact details, ratings
python3 tests/connections_test.py  # needs Playwright: Connections: the flow chart, recording facilitators, the flags
python3 tests/facilitator_import_test.py  # needs Playwright and openpyxl: Connections: filling in facilitators from a spreadsheet
python3 tests/leaders_photos_test.py  # needs Playwright: boards from a file, photos, who sees what on the Boxing Canada & PTSOs pages
python3 tests/push_test.py   # needs Playwright: notifications on phones: encryption, who gets what, the number on the icon, turning it on and off
python3 tests/passkeys_test.py   # needs Playwright: Face ID and passkeys: adding, signing in, removing, what is refused
php tests/learning_logic_test.php  # Learning: paths, quizzes and scores (no site needed)
python3 tests/learning_test.py   # needs Playwright: Learning, from import to a live class
php tests/feedback_logic_test.php  # Feedback: form rules and the numbers in graphs (no site needed)
python3 tests/feedback_test.py   # needs Playwright: Feedback, from making a form to a graph on another website
python3 tests/hall_of_fame_test.py   # needs Playwright: Hall of Fame, from the list to suggestions, approval and another website
node tests/athlete_review_sync_test.js   # Athlete Review: the two players stay in step, with stand-in players on a made-up clock (no site needed)
python3 tests/athlete_review_test.py   # needs Playwright: Athlete Review, from the connection and the import to the two players, French and a phone
python3 tests/athlete_review_tagging_test.py   # needs Playwright: Athlete Review's tagging, with two coaches, the keys, a clinch and the export
python3 tests/hof_portal_test.py      # needs Playwright: the Hall of Fame as a section of the portal, and the access grid
php tests/wpcli.php 'require "tests/parse_test.php";'   # reads the Square order emails in tests/fixtures
```

- **Login throttle:** both tests reset the demo data. The portal locks an account after 8 sign-ins in 15 minutes, so running the tests repeatedly can lock the demo accounts. To clear the lock: `php tests/wpcli.php 'global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \"_transient%bcp_login%\"");'`
- **Screenshots** go to `tests/screenshots/`.
- **Fixtures** in `tests/fixtures/` are made-up copies of real Square order layouts. Never commit real member details: this repository is public.

## Release

Sites running the plugin update themselves from this repository's GitHub releases. Releases are published automatically: bump the version with `scripts/bump-version.sh X.Y.Z` and merge it to `main`. The **Release** workflow then checks and builds the plugin, and publishes release `vX.Y.Z` with `boxing-canada-portal.zip` attached. Versions with a hyphen become pre-releases, which only test sites install. The **CI** workflow runs the same checks on every pull request.

Details are in section 7 of [`plugin/boxing-canada-portal/INSTALL.md`](plugin/boxing-canada-portal/INSTALL.md).

## Install

See [`plugin/boxing-canada-portal/INSTALL.md`](plugin/boxing-canada-portal/INSTALL.md). Section 6 covers coach evaluations and the Square email intake.
