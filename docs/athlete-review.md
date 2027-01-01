# Boxing Canada Athlete Review

Pages: `/athlete-review/` (the bouts), `/athlete-review/bout-<YouTube video ID>/` (one bout) and `/athlete-review/manage/`.
In a page of the website: `[boxing_canada_athlete_review]`, with `bout="bout-…"` for one bout and `lang="fr"` when wanted.

A bout page shows two YouTube players side by side, the bout video and its ring-map animation, with one set of
controls for both, and under them the punch, distance and referee statistics of the analysis.

## Where the bouts come from

The analysis agent publishes each bout to the private repository `BoxingCanadaAdmin/bout-analysis`:

- `bouts/index.json`: one entry per bout (`tag`, `title`, `event`, `red`, `blue`, `referee`, `result`, `source_video_id`,
  `analysed`, `animation_timeline`, `animation_video_id`, `data_sha256`).
- `bouts/<tag>/bout-data.json`: the statistics, each punch's time, the referee's step-ins and where each round sits in
  the video. All times are seconds of the bout video.
- `bouts/<tag>/report.pdf`: the report with the heat maps and charts.

`BCAR_Source::import()` reads the index and fetches the data of every bout that is new or whose `data_sha256` changed
(without one, whose `analysed` date changed). It runs every hour (`bcar_import`) and from Manage > Import now.
"Import everything again" fetches every bout whatever its hash. A bout that leaves the index stays on the website: hide
it under Manage.

The import only reads. It asks `api.github.com/repos/<repo>/contents/<path>` with the token of the settings and never
follows a redirect with it. The token needs Contents: Read-only on that one repository, and Issues: Read and write if
analyses are asked for from the Manage page (below): a request is the one thing the plugin writes there. It is kept in the option `bcar_settings` (not loaded with every page), is never sent to a browser, and is
removed when the plugin is deleted.

No bout data is in this public repository. `tests/athlete_review_data/` is one bout with made-up names and a made-up
video ID.

## Judging practice

Judging practice (the Competitions plugin, `BTM_Remote`) keeps training videos: bouts on YouTube with the time each
round starts and ends in the video, every judge's scores and the warnings. `BCAR_Judging` reads its table
(`btm_training_videos`) and writes nothing to it. Without the Competitions plugin, all of this is absent.

- **Manage > Ask for an analysis** lists those videos. The button adds an issue labelled `queue` to the repository, with
  a JSON block for the analysis agent: `tag`, `youtube_id`, `rounds` (start and end in the video), `scores`, `warnings`,
  names. The request is remembered in the option `bcar_queue` until the bout arrives.
- One YouTube video can hold a whole day of bouts, so a bout asked for from here is tagged
  `bout-<YouTube video ID>-<second its first round starts at>`. Its `bout-data.json` then carries `video_span_s`
  (the part of the video that is this bout) and `animation_offset_s` (the video time at which its animation starts).
  The page keeps to that part of the video and plays the animation shifted by the offset.
- **Judges' scores** show on a bout's page when Judging practice has the bout: the video with the bout's tag, else the
  one in the same YouTube video whose rounds overlap the bout's. Everyone who may see the review sees them, also
  someone who has not yet scored that bout in Judging practice.

## Between rounds

While the bout video is between two rounds, the animation's window is covered by the figures of the round that just
ended: one row for each measure, the red boxer's bar to the left and the blue boxer's to the right, each row on its own
scale, and the judges' scores of that round when they are known. After the last round it shows the whole bout. The page
draws this from the bout's data (`panels` in `BCAR_View`); nothing of it is in the animation video.

## The two players

`assets/sync.js` keeps the animation in step with the bout video; `assets/review.js` is the page around it.

The animation must run on the bout video's own clock (`animation_timeline` = `source`): the same length, second N of one
is second N of the other. The analysis makes it so. An older, shorter animation (`rounds`) is not played beside the video.

What a page can know about a YouTube player is coarse: `getCurrentTime()` answers the last time the player's frame
reported, which can be a quarter of a second old, and commands take effect a little later. So `sync.js`:

- estimates each player's time from when its report last changed;
- judges the difference on the middle of three fresh reports;
- corrects a small difference by letting the animation play a little slower or faster for exactly as long as it takes
  (at the slowest speed it stands still instead), and a difference of more than 2 seconds by jumping;
- lets the animation wait whenever the bout video's time stands still: paused, loading, an advert, the end;
- follows the bout video's own controls too: pausing, jumping or changing speed there takes the animation along.

`tol` (0.12 s) is the difference it leaves alone. With stand-in players that report four times a second, the two stay
within about 0.05 s of each other. With real YouTube players this is still to be measured.

The animation's player has no controls and is covered (`.bcar-shield`), so it is driven from the page only. If a browser
refuses to start it from a script, YouTube says so (`onAutoplayBlocked`) and the page uncovers it and asks for one press.
If the animation can't play at all, the bout video carries on alone. If the bout video can't be embedded (YouTube errors
101 and 150), the page says so and links to YouTube.

## Who sees what

Everyone signs in. NSO Administrators of the Member Portal, Competitions' NSO staff and WordPress administrators manage
Athlete Review and see every bout (`BCAR_Access::settings()`). Others see the bouts that are shown if their account's
email address is listed under Manage, or if the settings open the reviews to everyone with an account
(`BCAR_Access::views()`). Filters: `bcar_settings_access`, `bcar_views_access`.

Every viewer sees every shown bout. Showing a boxer only their own bouts, and a coach only their boxers', needs the
bouts linked to members of the Portal: not built yet.

## The animation's link

The two players show once the bout has the YouTube ID of its animation. Two ways:

- by hand: upload the animation to YouTube as unlisted and paste its link beside the bout under Manage;
- from the repository: an `animation_video_id` in the index fills an empty link at the next import. A link typed by hand
  is never overwritten.

Uploading the animation from the website itself (from the repository's `incoming/<tag>` branch, then deleting the
branch) is not built yet.

## Tests

```
node tests/athlete_review_sync_test.js    # the two players in step: stand-in players on a made-up clock, no site needed
python3 tests/athlete_review_test.py      # the whole plugin in a browser; GitHub and YouTube are stand-ins
```

The second needs the test site (`tests/setup-wordpress.sh`, then `sh tests/sync-plugin.sh`, served on localhost:8080)
and Playwright. `SHOTS=/some/folder` keeps screenshots.
