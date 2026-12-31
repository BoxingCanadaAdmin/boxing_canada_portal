=== Boxing Canada Learning ===
Contributors: boxingcanada
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 0.8.0
License: GPL-2.0-or-later

Online courses for coaches, judges and officials.

== Description ==

* Slides from PowerPoint, PDF or a Google Slides link. They are turned into pictures in the browser, with their speaker notes.
* Quizzes and YouTube or Vimeo videos between slides. Pass marks, tries, and pass or fail for the course.
* Branching between slide sets: go on, let the learner choose, or decide by quiz score.
* Live classes: the instructor moves the slides for everyone, with a video call beside them, quizzes together and attendance.
* English and French in one course: every text side by side, French slides drawn from the English PowerPoint, and no publishing before the French is complete.
* Ready for payments: courses have a price, and people are enrolled as "unpaid" until marked as paid.

The app is at /learning/ on the website. NSO Administrators of the Member Portal and WordPress administrators manage courses.

== For developers ==

* `bcl_payment_url` (filter): give the checkout page for an unpaid enrolment.
* `BCL_Learners::paid( $course_id, $user_id, $cents, $reference )`: call when the payment has arrived.
* `bcl_feedback_url` (filter: '', course, user id): a button to a feedback form on the last page of a course.
* `bcl_enrolled`, `bcl_course_finished` (actions).

Bundled: PDF.js (Apache 2.0), @aiden0z/pptx-renderer (Apache 2.0, with ECharts and JSZip), JSZip (MIT). Licences are in assets/vendor.

== Changelog ==

= 0.8.0 =
* On phones, one bar holds the menu, the name of the page, notifications and the account. Under it, at most one row of drop-down choices replaces the tabs and filters.
* On phones, lists of courses and people show as cards.

= 0.7.0 =
* On a phone, buttons are easier to tap and fields no longer make the page zoom in. Course files are buttons.

= 0.6.0 =
* With the Boxing Canada Feedback plugin, the last page of a course has a button to give feedback about it.

= 0.5.0 =
* A quiz can show its answers in a random order.

= 0.4.1 =
* EN → FR button between every English quiz field and its French field.
* The button that copies a whole quiz always shows; it was missing on a new quiz until it was opened again.

= 0.4.0 =
* Copy a quiz's English into its empty French fields, to translate it in place. Copied English doesn't count as French until it is changed or confirmed.

= 0.3.0 =
* Files attached to a course: any number of uploads or links, each with a title, description and file in English and French.
* Ticking off a checked translation no longer counts as a change to publish.

= 0.2.1 =
* Previous and Next beside the slide being edited, always in reach, and the page stays still when another slide is opened.

= 0.2.0 =
* A course can't be published before its French version is complete, and says so when it is created.
* New French tab: every text of the course side by side, with automatic translation (the service set up in Governance), a spreadsheet for a translator, and French slides drawn from the English PowerPoint.
* A video can have a French version. Short answers have their French beside them.

= 0.1.0 =
* First version.
