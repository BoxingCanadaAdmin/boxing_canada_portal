# Boxing Canada Athlete Review

Pages: `/athlete-review/` (the bouts), `/athlete-review/bout-<YouTube video ID>/` (one bout) and `/athlete-review/manage/`.
In a page of the website: `[boxing_canada_athlete_review]`, with `bout="bout-…"` for one bout and `lang="fr"` when wanted.

A bout page shows the bout video (YouTube) and its ring map side by side, with one set of
controls for both, and under them the punch, distance and referee statistics of the analysis. "Tag punches" on that
page is where people say what each punch was (see Tagging).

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

## Tagging

The analysis finds punch-like movements from how the arms move. It cannot tell a punch from a feint, which punch it
was, nor whether it landed, and it misses some. People can: "Tag punches" is how they say it, while reviewing a bout they would watch
anyway. Their tags are at once a coach's own count of the bout, and the examples the analysis learns from.

**On the page** (`assets/tagging.js`, a panel under the controls, for everyone who may see the reviews):

- The punches of the analysis are gone through one at a time. Each is played from 1.2 s before it to 0.7 s after it, in
  both players, then the video waits. The panel's heading lights up at the moment of the punch itself.
- A digit says which punch it was, by the number coaches call it:

  | 1 | 2 | 3 | 4 | 5 | 6 |
  |---|---|---|---|---|---|
  | jab | cross | lead hook | rear hook | lead uppercut | rear uppercut |

  The odd numbers are the lead hand and the even ones the rear hand, whatever the boxer's stance, so a southpaw's 1 is
  the right hand. Numbers above 6 (punches to the body) differ from one gym to the next and are not used. The digit
  stays on the punch: the same digit again takes it back. On a punch without a tag it makes a punch that can't be
  told yet. The digits are read by their place on the keyboard, and the number pad works too.
- A letter says what came of it and goes to the next: `H` landed (a hit), `M` didn't land (missed or blocked), `T` a
  punch, but the camera doesn't show whether it landed (can't tell), `F` a feint (not meant to hit), `N` not a punch
  (the analysis was wrong). So a cross that landed is `2` `H`. The number is not needed: `H` alone is a tag.
  `J` / `L` previous and next, `I` play it again, `U` remove the tag.
- `R` or `B` adds a punch of the red or blue boxer the analysis missed, at the moment the video shows (pause there;
  `,` and `.` move 0.2 s). It counts as a punch; the digits and `H`, `M` and `F` then say more. Within 0.15 s of a
  punch that is already there, it goes to that punch instead.
- The panel counts the person's tags for each boxer: what came of the punches, and the punches by their number.
- `G` marks where a clinch starts, then where it ends. The panel counts the clinches, their time in each round and
  their average length. A clinch is kept when it lasts 0.3 s to 3 minutes and doesn't overlap another of the same person.
- The bar shows each tag on its tick, the punches added by hand, the clinches and the punch being tagged. Tagging
  takes up at the first punch without a tag. "Stop tagging" puts the page back as it was.

**What is kept** (`BCAR_Tags`, table `bcar_tags`): one row for each person, bout and moment. A punch: the boxer, the time
in hundredths of a second of the bout video, whether the analysis found it (`src` `analysis`) or it was added by hand
(`hand`), the verdict (`punch`, `feint`, `none`), for a punch whether it landed (`yes`, `no`, or nothing) and, for a punch
or a feint, its number (`ptype`, 1 to 6, or 0 while it hasn't been said). A clinch: its start and end. Tagging the same moment again replaces the tag. Each person reads and changes their own tags only
(`GET` and `POST bcar/v1/bouts/<tag>/tags`), so two people can tag the same bout without seeing each other's answers,
and where they agree says how far a tag can be trusted. A tag is tied to a boxer and a time, not to a place in the
analysis's list: when a bout is analysed again, a tag whose punch is still found at that time (within 0.03 s) stays
with it, and the others show as punches of their own. Deleting the plugin keeps the tags (`BCAR_REMOVE_ALL_DATA`
removes them with the bouts).

**What the analysis reads**: Manage > Tags > "Download the tags", or `GET bcar/v1/tags/export` (`?bout=<tag>` for one
bout), for the people who manage (`BCAR_Access::export()`, filter `bcar_export_access`):

```json
{ "format": "bcar-tags/1", "exported": "2027-01-01T06:00:00Z", "plugin": "0.3.0",
  "types": { "1": "jab", "2": "cross", "3": "lead hook", "4": "rear hook", "5": "lead uppercut", "6": "rear uppercut" },
  "bouts": [ { "tag": "bout-…", "source_video": "<YouTube ID>", "analysed": "2026-12-31", "data_sha": "…",
    "rounds":   [ { "round": 1, "video_start_s": 190.16, "video_end_s": 369.71 } ],
    "events":   [ { "who": "red", "t": 191.68, "round": 1, "clock": 178.03, "dist_ft": 5.24, "found": true,
                    "tags": [ { "tagger": 12, "verdict": "punch", "landed": true, "type": 2, "at": "2027-01-01T05:58:10Z" } ] } ],
    "clinches": [ { "tagger": 12, "t_start": 310.0, "t_end": 316.5, "round": 1 } ],
    "coverage": [ { "tagger": 12, "round": 1, "found": 69, "tagged": 69 } ] } ] }
```

`t` is the moment the arm is out, in seconds of the bout video. `found` is false for a punch added by hand. `landed` is
true, false or null (a feint, a "not a punch", or a punch the camera didn't show). `type` is the punch's number, or null
when it wasn't said. `clock` is the time left in the round
and `dist_ft` the distance between the boxers that the analysis measured for that punch. A `tagger` is the number of an
account on the website and nothing else about the person. `coverage` says how many of a round's punches each person
tagged: a round gone through entirely is one whose quiet stretches can be trusted as "nothing happened here".

How the things to learn are read from it:

| To learn | Examples of yes | Examples of no |
|---|---|---|
| Is this a punch-like movement? | verdict `punch` or `feint`, found or added by hand | verdict `none`; the stretches without a punch in a round a person went through entirely |
| A punch or a feint? | verdict `punch` | verdict `feint` |
| Did the punch land? | `landed` true | `landed` false (null is left out) |
| Which punch was it? | `type` 1 to 6, on a punch or a feint | (six kinds, not yes or no; null is left out) |

The clinches are the examples for finding clinches, and already the coach's own figures.

This is also the shape of the one public set of tagged boxing punches (BoxingWeb, with the paper "BoxMind",
arXiv:2601.11492), so the two can be put together: its `side` is `who`, its `effect` (effective or not) is `landed`, its
`frame_begin` and `frame_end` are a window around `t` at the video's frame rate, and its `distance` (long, medium, close)
is a band of `dist_ft`. Its `technique` (straight, hook or uppercut, with the hand) is the number: 1 and 2 are the
straights, 3 and 4 the hooks, 5 and 6 the uppercuts, odd for the lead hand and even for the rear one; which hand is the
lead one comes from the boxer's stance. Its `target` (head, chest, abdomen) is not tagged here.

**Not built yet**:

- The analysis fetching the file by itself. It would sign in with an application password, which gives the analysis's
  computer everything its account may do: an account that only the export is open to (the `bcar_export_access` filter)
  is better than a manager's.
- A person saying "I have gone through this round entirely" (today that is read from `coverage`).
- Seeing where two people's tags of a bout differ, and the tags' own figures on the bout's page for everyone.
- Tagging where a punch was aimed (head or body).

## Tagging the referee

The same page, players, bar and controls, with a panel (`assets/referee.js`) that tags only the referee's interventions.
"Tag the referee" opens it; only one of the two panels is open at a time. It goes through the step-ins the analysis
found, each played from 3 s before it to 1.5 s after it. For someone who only tags the referee, the panel is open when
the page opens (the video waits: browsers refuse to start one unasked).

| Keys | Say |
|---|---|
| `1` to `9` | what the referee did: the command "Break", stop only, a word with a boxer, caution, warning (point off), eight count, doctor called, ends the bout, something else |
| `R` `B` `X` | for the red boxer, the blue boxer, both ("Break" is for both until someone says otherwise) |
| a letter | why: `H` holding or clinch, `P` pushing or wrestling, `W` low blow, `E` use of the head, `C` back of the head or back, `S` open glove or slap, `D` ducking low, `V` passive, `A` hitting after break or stop, `F` hurt or knocked down, `T` injury or cut, `G` gumshield or equipment, `O` another reason |
| `J` `L` `I` | previous, next, play it again |
| `N` | not a step-in (the analysis was wrong), and on to the next |
| `M` | add a step-in the analysis missed, at the moment the video shows (within 1 s of another it goes to that one) |
| `Y` `Z` | the step-in starts, ends at the moment the video shows (one that passes the other takes it along, keeping the length) |
| `Q` | undo the new times |
| `,` `.` | move the video a fifth of a second |
| `U` | remove the tag, its times too |

The same key again takes an answer back. The actions and reasons are `BCAR_Referee::ACTIONS` and `REASONS`; the reasons
put the fouls of the World Boxing Competition Rules (March 2026, 8.5) in groups.

**What is kept** (`BCAR_Referee`, table `bcar_ref_tags`): one row for each person, bout and moment, apart from the
punches' tags. Each person reads and changes their own only (`GET` and `POST bcar/v1/bouts/<tag>/referee-tags`).
Manage > Referee tags, or `GET bcar/v1/referee-tags/export` (`?bout=<tag>`), gives everyone's for the people who manage:
format `bcar-referee-tags/1`, for each bout its `events` with `t`, `t_end`, `round`, `clock`, `found`, and `tags` with
`tagger`, `verdict` (`step` or `none`), `action`, `directed_at` and `reason` (null when not said), and `t_start` and
`t_end`: the times this person gave the step-in, null when they left them. The event's own `t` stays what the step-in is
known by (the analysis's start, or the moment it was added at), so where a tag has times of its own, use those.

**Referee review** is the same pages with `?for=referee`: named so, and showing only what is about the referee, whoever
opens them. `BCAR_Page::referee_link()` gives its address to the people who tag the referee and null to everyone else.
The Member Portal asks for it and shows it under Officials Programs (`refereeReview` in `class-bcp-frontend.php`,
`RefereeReviewSection` in `portal-app.jsx`). Someone on the list whose type of access doesn't include Officials Programs
gets that section with Referee review alone in it.

Not built: saying whether the referee was right, or where they should have stepped in and did not.

## The ring map, drawn live

`assets/ringmap.js` draws the map as vector graphics (SVG, 1280 x 720 units) for the time the bout video is at, from
`movement` in `bout-data.json`. A bout that has it needs no animation on YouTube; one that is linked is not played.

`movement`: `ring_ft`, `grid_ft`, `accuracy_ft`, `corners` (which pad is red and which blue: FL, FR, NR, NL as the main
camera sees the ring), `camera_side`, and per round `t` (milliseconds after the round's start, about six a second),
`zero_s` (the video time at which the broadcast's round clock reaches 0, when it could be read) and for `red`, `blue`
and `ref` the lists `x`, `y` (hundredths of a foot from the far left corner, null when unknown) and `m` ("1" measured,
"0" estimated). Between two samples the page draws a straight line. Punches, clear view, distances, punch range and
stoppages come from where the statistics already are. `BCAR_View::map()` picks out what the page needs, drops what does
not add up, and leaves the boxers' figures out for someone who only tags the referee.

The map keeps a clock of its own that runs at the video's speed and leans towards what the player reports, so it moves
smoothly although YouTube reports its time only a few times a second. A jump, or a difference over a third of a second,
is followed at once. With a stand-in player it stays within 0.15 s of the video.

Punch range is drawn as half-circles that always face the other boxer, because the ranges are measured along the line
between the two. They don't claim which way a head, shoulders or hips point.

Under "Referee" the map shows the distance to each boxer while all are measured, and a dashed line with "view blocked"
while one boxer hides the other from the referee.

## The size of the ring

The analysis places people between the ropes, so every distance depends on the ring it was told about, and rings differ
by venue. `bout-data.json` says which size was used (`ring_ft` and `movement.ring_ft`, feet inside the ropes, 20 when
missing) and whether a person gave it (`ring_ft_source`: `confirmed`, or `assumed`, also when missing).

While a size is not confirmed, the people who manage are asked for it on the bout's page and in the bouts' table under
Manage. The box offers the size confirmed for another bout of the same event, if there is one. The answer is kept in the
bout's row (`ring_ft`), stays when the bout is imported again and comes before the size in the file. It can be changed
later. Everyone else sees the size and whether it is confirmed.

`BCAR_Ring::scale()` then works the distances out again each time the bout is read: positions, feet, metres, and the
tables by distance, which are counted again from the distance at each moment. The imported data is not touched. Times,
punches, step-ins, crossings, hidden views and steps stay as they were, because their limits are real distances only a
new analysis can apply. The PDF report is a file of the analysis and keeps its size; the page says so when they differ.
Compared with a real second analysis of one bout (20 ft corrected to 18 ft), usual distances differed by 0.1 ft at most.

## One picture at a time

"−1 frame" and "+1 frame" (keys , and . unless someone is tagging) stop the video and aim at the middle of the picture
before or after, so that rounding doesn't land on its neighbour. YouTube has no command for this; the page uses `seekTo`.

## The wireframe

Buttons under the map switch it for the wireframe and back, also while playing. It shows each person's 17 body points
(COCO order) as the camera saw them, not from above, enlarged to where the people were in that camera shot. It has gaps
when somebody is hidden or a body could not be told apart, mostly in clinches.

`poses` in `bout-data.json`: `version`, `size` (the picture's width and height) and per round `t` (milliseconds after the
round's start, about fifteen a second), `cut` (samples at which the camera changed) and for `red`, `blue` and `ref`:
`on` ("1" seen, "0" not) and `xy`, the points of the seen samples packed in base-64 characters (`unpack()` in
`ringmap.js`; `____` is a point not seen). It is over 1 MB, so the page leaves it out and fetches it on the first press of
Wireframe: `GET bcar/v1/bouts/<tag>/poses`, for everyone who may open the bout.

## Movement, and the referee's view

`measures` in `bout-data.json`, worked out by the analysis (`measures.py`), with the limits it used in `params`:

- `movement`: metres travelled per round and in the bout for `red`, `blue` and `ref`, per minute and, for the boxers, per
  punch. Places averaged over one second, added up from second to second where the person was measured, then scaled up to
  the round's boxing time. Errors in the places add distance, so compare people within a bout rather than between events.
- `steps` (`steps.py`): for `red` and `blue`, per round and in the bout, `count` and its parts `toward`, `away` and `side`
  as seen, and `est_*`, that pace over the whole round, which the page shows to the nearest ten. A step is one foot coming
  to rest at least a foot (30 cm) from where it rested before, measured on the canvas; its direction is compared with the
  line between the two bodies (within 60 degrees). Two ankles found on one foot, which low-quality video often gives,
  count as one. No `est_*` (and `clear` false) when the feet were followed for under 45 s of the round or their places
  shake by more than 0.45 ft: the page then says the video is not clear enough.
- `video_fps`: pictures per second of the bout video, for the buttons that move one picture (30 when missing).
- `referee.crossings`: the referee ends up on the other side of the line through both boxers, whoever moved. It counts
  once the referee is 15 degrees off the line on the new side, with the boxers at least 2.5 ft apart. Side changes while
  somebody was out of view are in `not_followed` and are not counted.
- `referee.hidden`: the stretches in which the nearer boxer stands within 0.75 ft of the referee's line of sight to the
  other one; `hidden_share` is their share of the time all three were measured.
- the referee's distance to each boxer: lower quartile, median, upper quartile.

There is no single efficiency score for referees: one who stands still with a blocked view should not score well.
Someone who only tags the referee gets the referee's figures, not the boxers' (`BCAR_Rest::open()`, `BCAR_View`).

## The two players

This is for a bout without saved positions, whose ring map is an animation on YouTube.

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

Tagging the referee has a list of its own (Manage > "Who tags the referee", setting `referees`, `BCAR_Access::referee()`).
Someone on that list opens every shown bout. Unless they are also among the viewers they get only what is about the
referee: no punch or distance statistics, no judges' scores, no between-rounds figures, no report and no tagging of
punches (`BCAR_Access::athlete()` is false), on the page and from the server. That holds too when the reviews are open
to everyone with an account.

Every viewer sees every shown bout. Showing a boxer only their own bouts, and a coach only their boxers', needs the
bouts linked to members of the Portal: not built yet.

## The animation's link

Only for a bout without `movement` in its data. The two players show once the bout has the YouTube ID of its animation. Two ways:

- by hand: upload the animation to YouTube as unlisted and paste its link on the bout's page (the box shows to
  the people who manage, until there is an animation that plays in step) or beside the bout at the top of Manage;
- from the repository: an `animation_video_id` in the index fills an empty link at the next import. A link typed by hand
  is never overwritten.

Uploading the animation from the website itself (from the repository's `incoming/<tag>` branch, then deleting the
branch) is not built yet.

## Tests

```
node tests/athlete_review_sync_test.js    # the two players in step: stand-in players on a made-up clock, no site needed
python3 tests/athlete_review_test.py      # the whole plugin in a browser; GitHub and YouTube are stand-ins
python3 tests/athlete_review_tagging_test.py   # tagging in a browser: two coaches, the keys, the export; YouTube is a stand-in
python3 tests/athlete_review_referee_test.py   # tagging the referee: who may, the keys, what stays hidden, the export
```

All but the first need the test site (`tests/setup-wordpress.sh`, then `sh tests/sync-plugin.sh`, served on localhost:8080)
and Playwright. `SHOTS=/some/folder` keeps screenshots.
