=== Boxing Canada Athlete Review ===
Contributors: boxingcanada
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 0.10.0
License: GPL-2.0-or-later

Bout reviews for coaches and boxers: the bout video and its ring-map animation side by side, from one set of controls, with the statistics.

== Description ==

* The bout video from YouTube and the ring map side by side, in step. The map is drawn live from the positions the analysis saved. One set of controls for both: play, pause, 5 seconds back or forward, speed (quarter, half, full), a bar to jump anywhere, a button for each round, full screen.
* On the bar: a band for each round, a tick for every punch counted (red above, blue below) and a marker where the referee stepped in.
* Under the players: punches and combinations for each boxer by round, the distance between the boxers and the punches per minute at each distance, and the referee's step-ins. Pressing a step-in plays it.
* Tag punches: the page goes through the punches one at a time. A digit says which punch it was, by the number coaches call it (1 jab, 2 cross, 3 lead hook, 4 rear hook, 5 lead uppercut, 6 rear uppercut), and a letter says what came of it (landed, didn't land, a punch that can't be told, a feint, not a punch). Punches the analysis missed are added by hand, and clinches are marked by their start and end. Each person's tags are their own. The analysis learns from them.
* Tag the referee: the same videos and controls, with tools only for the referee's interventions: what the referee did, for which boxer and why. Done by people with a list of their own, who see every shown bout but not the boxers' statistics or the punches' tags.
* The bouts come from the private bout-analysis repository on GitHub, which the analysis agent fills. The plugin looks there every hour. The only thing it ever writes there is a request for an analysis, when a manager asks for one. The videos stay on YouTube.
* Everyone signs in. NSO Administrators of the Member Portal and WordPress administrators manage it and see every bout; they choose who else may see the reviews.
* In English and French.

Athlete review is at /athlete-review/ on the website, its management at /athlete-review/manage/. In a page of the website: [boxing_canada_athlete_review], or [boxing_canada_athlete_review bout="bout-…"] for one bout.

== Setting up ==

1. Plugins > Add New > Upload Plugin, choose boxing-canada-athlete-review.zip, activate.
2. On GitHub, make a fine-grained personal access token: "Only select repositories" > bout-analysis, Repository permissions > Contents: Read-only. To ask for analyses from the Manage page as well, also give it Issues: Read and write.
3. Open /athlete-review/manage/, paste the token under Connection, save, then Import now.
4. Under "Who can see the reviews", add the email addresses of the coaches' accounts on the website.
5. Under "Who tags the referee", add the email addresses of the people who do that.
6. Bouts analysed since January 2027 need nothing more: the page draws their ring map. For an older bout, upload its animation to YouTube as unlisted and paste the link on the bout's page, or beside the bout under Manage. Until then its video plays alone, with the statistics.

The token is kept in the website's database and is never shown again or sent to a browser. Deleting the plugin removes it.

== Changelog ==

= 0.10.0 =
* Rings differ by venue, so each bout asks the people who manage for the size of its ring, on the bout's page and under Manage. Once it is confirmed or corrected, the ring map and every distance are worked out for it. It can be changed again at any time.
* Everyone sees which size a bout uses, and whether it is confirmed.

= 0.9.0 =
* Buttons to move the bout video one picture back or forward, also with the keys , and . (while tagging, those keys still move a fifth of a second).
* Movement: about how many steps each boxer took in each round, and how many went toward and away from the opponent. When the video doesn't show the feet clearly enough, the page says so instead.

= 0.8.0 =
* The punch range round each boxer is half a circle, turned toward the other boxer.
* "Wireframe" under the ring map shows each person's body lines, seen from the camera, in place of the map. It can be switched while the video plays.
* The map shows the referee's distance to each boxer as the bout goes, and the line of sight while one boxer hides the other.
* Movement: how far each boxer travelled in each round, in metres, per minute and for each punch thrown.
* Referee: how often the referee crossed the line through both boxers (each can be played), how often and for how long one boxer hid the other, the usual distance to each boxer, and how far the referee moved.
* Bouts analysed before keep working without these until their data is published again.

= 0.7.0 =
* The ring map is drawn live beside the bout video, from the positions saved with the analysis, in the same layout as the animation videos. Nothing has to be uploaded to YouTube and no link pasted. It follows play, pause, jumps, slow motion and dragging the bar, is sharp at any size, and is in French when the page is.
* Bouts analysed before, without saved positions, still play their animation from YouTube.
* Someone who only tags the referee sees the three positions and the clock on the map, without the boxers' figures.

= 0.6.1 =
* The box for the animation's YouTube link is on the bout's own page too, for the people who manage, as long as the bout has no animation that plays in step.
* Manage: the bouts and their animation links come first, before the connection and the long list of Judging practice videos. On a phone the link's box shows without sliding the table sideways.

= 0.6.0 =
* Tag the referee: the start and the end of a step-in can be moved to the moment the video shows ("Starts here", key Y, and "Ends here", key Z), for those the analysis found and those added by hand. "Undo the new times" (Q) goes back. Buttons move the video a fifth of a second, for phones and tablets. Each person's times are their own, and are in the downloaded file as t_start and t_end.

= 0.5.0 =
* Referee review: the list of bouts and each bout opened only for the referee (/athlete-review/?for=referee). The Member Portal (0.42.0 or later) links to it from Officials Programs, for the people listed under "Who tags the referee".

= 0.4.0 =
* Tag the referee, on a bout's page. Each step-in the analysis found is played. The digits 1 to 9 say what the referee did, R, B or X for which boxer, and a letter why. Step-ins the analysis missed are added by hand.
* Who tags the referee is a list of its own under Manage. Someone only on that list opens every shown bout for the referee, without the boxers' statistics, the report or the tagging of punches.
* Manage counts the referee tags and gives them as a file.

= 0.3.0 =
* Tag punches, on a bout's page, for everyone who may see the reviews. Each punch the analysis found is played. The digits 1 to 6 say which punch it was, by the number coaches call it: 1 jab, 2 cross, 3 lead hook, 4 rear hook, 5 lead uppercut, 6 rear uppercut (odd numbers the lead hand, even numbers the rear hand). A letter says what came of it and goes to the next: H landed, M didn't land, T a punch that can't be told, F a feint, N not a punch. J and L go to the punch before and after, I plays it again, U removes the tag.
* R or B adds a punch the analysis missed, at the moment the video shows. G marks where a clinch starts, then where it ends; the panel counts the clinches and their time in each round.
* Each person's tags are kept for that person, so two people can tag the same bout. They are kept when the plugin is deleted.
* Manage > Tags: how much has been tagged, and "Download the tags", the file the analysis learns from (also at bcar/v1/tags/export for the people who manage).

= 0.2.0 =
* Between rounds, the animation's window is covered with the finished round's figures, the red boxer's bars beside the blue boxer's, with the judges' scores of the round. After the last round it shows the whole bout.
* Judges' scores on the bout's page, from Judging practice (the Competitions plugin), with warnings taken off the totals.
* Manage > Ask for an analysis: the Judging practice videos, each with a button that puts the bout in the analysis queue of the bout-analysis repository. For this the token also needs Issues: Read and write.
* A bout inside a longer video (a day of competition): the page keeps to the bout's part of the video, and its animation starts at the bout.

= 0.1.0 =
* First version: the import from bout-analysis, the list of bouts, the two players in step with one set of controls, the statistics, who may see the reviews.
