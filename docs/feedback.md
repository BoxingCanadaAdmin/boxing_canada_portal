# Using Boxing Canada Feedback from other plugins and websites

A graph has a key of 12 characters. Find it, with everything below ready to copy, in **Feedback › Graphs › Change or share**. The graph must be ticked **Public**.

## Showing a graph

| Where | How |
| --- | --- |
| A page or post on this website | `[boxing_canada_feedback_graph id="KEY"]` (add `lang="fr"` to fix the language) |
| Another plugin on this website | `if ( function_exists( 'bcfb_graph' ) ) { echo bcfb_graph( 'KEY' ); }` |
| Another website | `<div data-bc-feedback-graph="https://SITE/wp-json/bcfb/v1/graph/KEY" data-lang="en"></div>` and `<script async src="https://SITE/wp-content/plugins/boxing-canada-feedback/assets/graph.js"></script>` |
| Another website that doesn't accept scripts | `<iframe src="https://SITE/feedback/?graph=KEY&lang=en" …></iframe>` |
| Content that a script adds later | `BCFeedbackGraph.all(element)` draws every graph inside it |

## The numbers

`bcfb_graph_data( 'KEY' )` in PHP, or `GET /wp-json/bcfb/v1/graph/KEY` (open to all websites, kept for five minutes). `?format=csv&lang=en` gives a spreadsheet.

```json
{ "id": "…", "title": { "en": "…", "fr": "…" }, "note": { "en": "", "fr": "" },
  "type": "score", "unit": "score", "min": 1, "max": 5, "n": 42, "few": false, "left_out": 0, "cols": [],
  "rows": [ { "label": { "en": "Coach", "fr": "Entraîneur ou entraîneuse" }, "n": 18, "value": 4.33 } ] }
```

* `type`: `bars` (each answer: `value` in %), `score` (averages), `stack` (`cols` are the answers, `parts` how many people per row chose each), `count` (number of answers).
* `multi`: several questions, or one question with groups side by side (for example years). `series` has the labels of the bars or lines, and each row has `cells`: one `{ n, value }` per series, or `null` when there are too few answers. `view` is `bars` or `line`. `unit` is `score`, or `percent` when the scales differ or shares are shown. Example: `"series": [ { "en": "2025", "fr": "2025" }, … ], "rows": [ { "label": …, "cells": [ { "n": 18, "value": 4.33 }, null ] } ]`.
* In `stack`, rows can have a `group` label (the question) above their own label (the year).
* `n` is `null` when a group was left out and the total would give it away.
* `label` is `null` when there is a single group. With `time: true` the labels are months (`2026-12`) or years (`2026`).
* `few`: there are fewer answers than the form's minimum (5 unless changed), so nothing is given. `left_out`: how many groups were too small to show.

## Asking for feedback when something happens

```php
// makes "A club audit is finished" a choice under Settings › Send it automatically
add_filter( 'bcfb_triggers', function ( $t ) {
	$t['club_audit'] = array( 'A club audit is finished', 'Un audit de club est terminé', true );
	return $t;
} );
// when it happens; does nothing without the plugin, or without a published form for it
do_action( 'bcfb_ask', 'club_audit',
	array( 'portal_id' => $id ),   // or user_id, or email with name and lang
	array( 'key' => 'audit-2026', 'en' => 'Club audit 2026', 'fr' => 'Audit de club 2026', 'once' => 'audit:' . $audit_id )
);
```

`key` is what the feedback is about: results can be filtered and compared by it. `once` keeps the same person from being asked twice about the same thing. `bcfb_ask( … )` as a function returns the person's own link, to put in an email of yours.

A link to a form without inviting anyone: `bcfb_form_url( 'competition-feedback', array( 'key' => 'nationals-2026', 'en' => '…', 'fr' => '…' ) )`.

## Earlier answers

Answers collected elsewhere, for example with Google Forms, can be added to the results and graphs under **Feedback › Forms › Bring in earlier answers** (staff only). It takes one JSON file:

```json
{ "bcfb_import": 1,
  "forms": [ {
    "template": "event",
    "map": { "sections": [ { "id": "s1", "title": "", "title_fr": "", "items": [ { "id": "q4", "kind": "scale", "text": "…", "text_fr": "…", "min": 1, "max": 5, "measure": "overall" } ] } ] },
    "subjects": [ { "key": "cup-2024", "en": "2024 Cup", "fr": "Coupe 2024" } ],
    "responses": [ { "ref": "sheet-1|0", "about": "cup-2024", "at": "2024-03-26", "lang": "", "answers": { "q4": 5 } } ]
  } ] }
```

- `template` is the `key` of a starter form in `data/templates.json`; the answers go to that form. For anything else give `"settings": { "title", "title_fr", "program" }` instead: a closed form is made to hold the answers.
- `map` holds the old questions, in the same shape as the starter forms. They are never asked again. An old question with the id of one of the form's own questions adds up with it, so give it that id only when it asks the same thing. If the kind or the scale differs, it is kept as a question of its own.
- `ref` identifies an answer. Bringing in the same `ref` again changes nothing, so a file can be brought in twice.
- Only the day is kept. Leave names and contact details out of the file. **Never put such a file in this repository: it is public.**
