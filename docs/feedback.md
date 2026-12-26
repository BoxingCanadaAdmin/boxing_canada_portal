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
* `label` is `null` when there is a single group. With `time: true` the labels are months (`2026-12`).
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
