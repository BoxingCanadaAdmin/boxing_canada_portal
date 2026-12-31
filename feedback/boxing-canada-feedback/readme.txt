=== Boxing Canada Feedback ===
Contributors: boxingcanada
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 0.5.0
License: GPL-2.0-or-later

Feedback forms in English and French, with graphs of the answers for any page or plugin.

== Description ==

* Every kind of question Google Forms has: multiple choice, checkboxes, drop-down, linear scale, rating, grids, short answer, paragraph, date, time and file upload, with pictures, videos and text between them, sections, and sections that depend on an answer.
* English and French in one form: every text side by side, automatic translation, a spreadsheet for a translator, and no publishing before the French is complete. English and French answers are counted together.
* Ready-made forms for competitions, tours, training camps, coach evaluations, coaching and officials courses, online courses, the Member Portal, governance and other programs.
* Sending: a link or QR code, a form in a page, personal links by email or as a Member Portal message, or by itself when a coach passes an evaluation, a course ends or a competition is over.
* Anonymous or with names, one answer per person, opening and closing dates, and people who may only see results.
* Graphs that follow the answers: on this website with a shortcode, in other plugins, or on other websites. Public graphs leave out small groups and never have names or written answers.

The app is at /feedback/ on the website. NSO Administrators of the Member Portal and WordPress administrators manage forms.

== For developers ==

* `bcfb_graph( $key, $lang )` gives a graph as HTML; `bcfb_graph_data( $key )` its numbers.
* `/wp-json/bcfb/v1/graph/KEY` gives the numbers as JSON, `?format=csv` as a spreadsheet.
* `do_action( 'bcfb_ask', $trigger, $person, $about )` asks a person for feedback when something happens in your plugin; add your trigger with the filter `bcfb_triggers`.
* `bcfb_form_url( $name, $about )` gives a form's address; `bcfb_answered` (action) runs after each answer.

Bundled: qrcode-generator (MIT); its licence is in assets.

== Changelog ==

= 0.5.0 =
* On phones, one bar holds the menu, the name of the page, notifications and the account. Under it, at most one row of drop-down choices replaces the tabs and filters.
* On phones, the list of forms shows as cards.

= 0.4.0 =
* A graph can show several questions together, as bars side by side or as lines.
* Results can be compared year over year, for one question, several questions, or one theme across all forms.

= 0.3.0 =
* Answers collected earlier with other forms can be brought in from a file. They count in the results and graphs of the matching form.

= 0.2.0 =
* On a phone, buttons are easier to tap and fields no longer make the page zoom in.

= 0.1.0 =
* First version.
