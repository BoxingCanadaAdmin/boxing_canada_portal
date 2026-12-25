=== Boxing Canada Learning ===
Contributors: boxingcanada
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPL-2.0-or-later

Online courses for coaches, judges and officials.

== Description ==

* Slides from PowerPoint, PDF or a Google Slides link. They are turned into pictures in the browser, with their speaker notes.
* Quizzes and YouTube or Vimeo videos between slides. Pass marks, tries, and pass or fail for the course.
* Branching between slide sets: go on, let the learner choose, or decide by quiz score.
* Live classes: the instructor moves the slides for everyone, with a video call beside them, quizzes together and attendance.
* English and French.
* Ready for payments: courses have a price, and people are enrolled as "unpaid" until marked as paid.

The app is at /learning/ on the website. NSO Administrators of the Member Portal and WordPress administrators manage courses.

== For developers ==

* `bcl_payment_url` (filter): give the checkout page for an unpaid enrolment.
* `BCL_Learners::paid( $course_id, $user_id, $cents, $reference )`: call when the payment has arrived.
* `bcl_enrolled`, `bcl_course_finished` (actions).

Bundled: PDF.js (Apache 2.0), @aiden0z/pptx-renderer (Apache 2.0, with ECharts and JSZip), JSZip (MIT). Licences are in assets/vendor.

== Changelog ==

= 0.1.0 =
* First version.
