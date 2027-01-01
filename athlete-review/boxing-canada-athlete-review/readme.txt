=== Boxing Canada Athlete Review ===
Contributors: boxingcanada
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPL-2.0-or-later

Bout reviews for coaches and boxers: the bout video and its ring-map animation side by side, from one set of controls, with the statistics.

== Description ==

* Two YouTube players side by side, the bout video and the ring-map animation, kept in step. One set of controls for both: play, pause, 5 seconds back or forward, speed (quarter, half, full), a bar to jump anywhere, a button for each round, full screen.
* On the bar: a band for each round, a tick for every punch counted (red above, blue below) and a marker where the referee stepped in.
* Under the players: punches and combinations for each boxer by round, the distance between the boxers and the punches per minute at each distance, and the referee's step-ins. Pressing a step-in plays it.
* The bouts come from the private bout-analysis repository on GitHub, which the analysis agent fills. The plugin looks there every hour. The only thing it ever writes there is a request for an analysis, when a manager asks for one. The videos stay on YouTube.
* Everyone signs in. NSO Administrators of the Member Portal and WordPress administrators manage it and see every bout; they choose who else may see the reviews.
* In English and French.

Athlete review is at /athlete-review/ on the website, its management at /athlete-review/manage/. In a page of the website: [boxing_canada_athlete_review], or [boxing_canada_athlete_review bout="bout-…"] for one bout.

== Setting up ==

1. Plugins > Add New > Upload Plugin, choose boxing-canada-athlete-review.zip, activate.
2. On GitHub, make a fine-grained personal access token: "Only select repositories" > bout-analysis, Repository permissions > Contents: Read-only. To ask for analyses from the Manage page as well, also give it Issues: Read and write.
3. Open /athlete-review/manage/, paste the token under Connection, save, then Import now.
4. Under "Who can see the reviews", add the email addresses of the coaches' accounts on the website.
5. For each bout, upload its ring-map animation to YouTube as unlisted and paste the link beside the bout. Until then the bout video plays alone, with the statistics.

The token is kept in the website's database and is never shown again or sent to a browser. Deleting the plugin removes it.

== Changelog ==

= 0.2.0 =
* Between rounds, the animation's window is covered with the finished round's figures, the red boxer's bars beside the blue boxer's, with the judges' scores of the round. After the last round it shows the whole bout.
* Judges' scores on the bout's page, from Judging practice (the Competitions plugin), with warnings taken off the totals.
* Manage > Ask for an analysis: the Judging practice videos, each with a button that puts the bout in the analysis queue of the bout-analysis repository. For this the token also needs Issues: Read and write.
* A bout inside a longer video (a day of competition): the page keeps to the bout's part of the video, and its animation starts at the bout.

= 0.1.0 =
* First version: the import from bout-analysis, the list of bouts, the two players in step with one set of controls, the statistics, who may see the reviews.
