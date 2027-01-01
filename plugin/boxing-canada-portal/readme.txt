=== Boxing Canada Portal ===
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.42.0
License: GPLv2 or later

The Boxing Canada National Portal as a WordPress plugin: Digital Record Books, Annual Medicals, ringside checks, pre-bout forms, sanctions, events, travel passes, coach relationships, club managers, certification and Safe Sport.

== Description ==

The portal runs full-screen on its own page (it does not use the theme), and keeps all of its data in the WordPress database. Members sign in with WordPress accounts. The server checks every request: members only ever receive the records their role allows, and changes they aren't allowed to make are refused.

== Installation ==

1. Plugins › Add New › Upload Plugin, choose boxing-canada-portal.zip, then Activate.
2. On first activation the plugin creates a "Portal" page and loads the fictional demo data, with demo sign-in accounts (password Password123!).
3. Open Boxing Canada › Settings to change settings, load or clear data, and download backups.

Full instructions are in INSTALL.md inside the plugin folder.

== Changelog ==

= 0.42.0 =
* Officials Programs has a way into Referee review (Boxing Canada Athlete Review 0.5.0 or later), only for the people on its list under Athlete review › Manage › "Who tags the referee". Someone on that list whose type of access doesn't include Officials Programs gets the section with Referee review alone in it.

= 0.41.0 =
* National Overview has a new "Clubs" sub-tab after "Weekly, by province": every club with its registrations this season, most first, next to last season at the same week and in all, with a filter by province and a search. Choosing a club shows its registrations by week, each season over the others, and its registrations by category.
* My Club: a new section for the managers and named contacts of a club, with the club's own registrations by week and by season. The server sends numbers only, no names. "Sections by type of access" has a box to hide it.
* A club's earlier seasons appear once that season's full Trackie export has been imported again with Portal 0.33.0 or later.

= 0.40.1 =
* The footer reads "Online services for members" (French: "Services en ligne pour les membres"), with the current year.
* No footer on phones, in the portal and on the website's own pages (Events, Calendar, Governance).

= 0.40.0 =
* Notifications on phones: what shows under the bell also arrives as a notification on each phone or computer where the person turns it on, and the portal's icon on the Home Screen shows how many are unread. On an iPhone or iPad (iOS 16.4 or later), the portal first has to be added to the Home Screen and opened from there; an icon added before this version has to be removed and added again. The portal offers it on phones, and My profile has the switch, a test and the person's other devices.
* The portal can be added to the Home Screen as an app, named Boxing Canada.
* NSO Administrators are reminded under the bell when the last Trackie import is more than 7 days old, like the other weekly uploads.
* Updates of the portal no longer make notifications, and the earlier ones are gone from the bell. A failed update still shows under Settings › Updates.

= 0.39.0 =
* Bout Finder for PTSO Administrators, under Competition: the open requests and the reliability ratings that involve a coach or a boxer of their province or territory, with the reasons and notes. They can read them, not change them; removing a rating and closing a request stay with NSO Administrators. "Sections by type of access" has a box to hide it.
* Coaches are told, when they rate, that Boxing Canada and the PTSOs involved read the reasons and the note. Notes written before this version stay with Boxing Canada.

= 0.38.3 =
* On phones, the province and territory cards in National Overview fit the screen, with more room for their graphs. Each province’s numbers are under its name; on computers, only where they don’t fit beside it.

= 0.38.2 =
* On phones, Gender balance shows each category and province as a graph with the percentage of women. The other percentages and the counts, which left no room for the graphs, are on computers only.

= 0.38.1 =
* On phones, National Overview opens on the registered participants, without the tiles of numbers. The menu shows what is waiting in each section.

= 0.38.0 =
* On phones, one bar holds the menu, the name of the page, notifications and the account. Under it, at most one row of drop-down choices replaces the tabs and filters.
* The menu lists every section and the other Boxing Canada apps. English / Français is in the account menu, or in the bar for people who are not signed in.
* Pages shown inside the Portal, such as National champions and Judging practice, put their choices in the same row. Nothing changes on computers.

= 0.37.0 =
* New section for coaches, Bout Finder. A coach posts a request for one of their boxers: weight range, competition, sparring or training, where they can travel, and until when. Requests of different coaches that fit each other (gender, age group, weight, place, dates) are matched automatically, and both coaches accept or decline. Contact details are shared only when both accept, and boxers under 18 are shown without their name until then.
* Reliability: after the bout, each coach rates the other as highly reliable, somewhat reliable or unreliable. Coaches see each other's totals; NSO Administrators see every rating and can remove one.
* The section is off for coaches until it is ticked under "Sections by type of access". NSO Administrators have it under Competition.

= 0.36.0 =
* My Committees: a new tab for everyone who is named to a committee in the Boxing Canada Committees plugin (needs its 4.62.0), whatever their type of access. It shows each of their committees with its current projects, upcoming meetings and latest meetings; choosing one opens it in Governance. People who are on no committee don't have the tab.
* Settings › My Committees: untick the box to hide the tab for everyone. It shows by default.

= 0.35.0 =
* Emails in French: account activation (participants, administrators, evaluators), the parents' link, forgotten password (its subject too), sign-in codes and passkeys. Each person gets their own language: the one on their record, or the one they chose with the EN / FR button, which is now kept for their emails. When it isn't known, the email has both, French first in Québec.

= 0.34.0 =
* French: every screen and message of the portal shows in French when French is chosen. The texts that still showed in English were found by opening every tab as each type of user.
* French: the portal opens in French when French was chosen in Competitions, Committees or another part of the site.

= 0.33.0 =
* Boxing Canada & PTSOs: each PTSO's page shows its registrations by season: the number of registered participants, and the registrations in each category. The seasons from 2019 to 2026 come from Boxing Canada's Membership Report; Boxing Canada and the PTSO itself also see the season under way.
* Clubs: administrators see each club's registered participants by season from 2025, and by category. Trackie imports now keep the club of each season's registrations; seasons imported before this version have to be imported again to be counted by club.

= 0.32.1 =
* Boxing Canada & PTSOs: each PTSO's page shows its provincial or territorial flag in place of the placeholder graphic.

= 0.32.0 =
* Awards: the annual awards of Boxing Canada are a section of their own under Resources, next to the Hall of Fame and National champions (needs Hall of Fame 0.9.0). "Sections by type of access" has a column for it; at first it follows the Hall of Fame.

= 0.31.1 =
* The emoji for Boxing Canada (NSO) is now the Canadian flag instead of a maple leaf, everywhere in the portal. Windows computers, which don't have flag emoji, show it too.

= 0.31.0 =
* Boxing Canada & PTSOs: people on a page can have a photo. Administrators add one with "Edit this page".
* NSO Administrators: "Update boards from a file" fills in the boards of Boxing Canada and the PTSOs from a file, after a check of what changes and which participant each person is. A photo from the association's website, or else the profile photo that Trackie links to, is saved on the participant's record and shown on the page. The demo people and contacts on those pages are taken off.
* A past president is no longer featured as the president.
* Contact details that aren't marked "Public contact" are no longer sent to visitors who aren't signed in (they were hidden on the screen only).
= 0.30.2 =
* My Boxers (coaches): with no boxers yet, the note now says "Accept a coaching request after the boxer sends it to you." (it pointed to a form "below" that isn't there).

= 0.30.1 =
* Coaching Courses: the "My NCCP transcript" sub-tab is gone. A "View my NCCP record in The Locker" button at the bottom of the coaching pathway opens the coach's own page in The Locker (thelocker.coach.ca/account/detail/<NCCP #>). Coaches without an NCCP # on file are asked to add it to their profile.

= 0.30.0 =
* Clubs: "Clubs named in Trackie that aren’t listed yet" makes the club list from participants’ Trackie records. Spellings of the same club are counted together, possible doubles can be merged, names can be corrected, and all the ticked clubs are added at once. The list can also be downloaded as a spreadsheet.

= 0.29.3 =
* Coaches: the "Certification & Evaluations" tab is now called "Coaching Courses" (officials keep "Certification & Evaluations").
* The "Request an evaluation" sub-tab is gone for coaches. Instead, a "Request an Evaluation" button (it opens the Boxing Canada store) appears on a level of the coach's pathway once they are Trained, and next to the "Trained" row of their progress checklist once every other requirement is met. It doesn't show for a level that already has an evaluation under way.

= 0.29.2 =
* National Overview: the numbers in the row of totals at the top now line up at the top of each box, whether the label under them takes one line or two.

= 0.29.1 =
* NCCP Coaching Pathway: each level now shows the coach's status in colour: 🎓 Certified (green), 🥊 Trained (yellow) or 📚 In-Training (red). No level is labelled "Current level" any more; the line above the pathway says "Certified level".

= 0.29.0 =
* Boxing books: a batch can have all pages that wait. It comes as a file for every 15 photos, with one message for all of them, and shows which files are read.
* Boxing books: anyone on file can be chosen as the owner of a book, also a coach or an official. The Record Book of everyone with a paper book opens from the directory.
* Boxing books: "Add a former member" adds a boxer from an earlier season. They get no email, can’t sign in and don’t count as registered. If Trackie sends a new membership for them, the same record becomes their account.

= 0.28.1 =
* Shared emails: when two activated adults share an email (a child who has turned 18), the list keeps it with the parent.

= 0.28.0 =
* Participants under 18 can activate their portal account with a parent’s email. They sign in with their participant ID, which the activation page shows and an email confirms. The parent can activate before or after them. Two adults still can’t share an email.
* On a shared email, sign-in finds the person whose account uses it (it could say the account wasn’t activated), a new-code request sends each person their own code, and an under-18’s password link goes to the email on their record. A participant ID always means its current owner.
* An email changed in the portal is free for the next person, and password links follow the change.
* Registered Participants, Shared emails: the adults who need their own email, with a place to enter it and a download. PTSO Administrators see and change their own province.
* Edit account no longer refuses to save someone because their unchanged email is shared.

= 0.27.0 =
* Coach Programs, Connections, Record facilitators: one checkbox selects every course in the list, meaning all that match the search and filter, including those not shown yet.

= 0.26.0 =
* Course completion emails: when no registered participant is found for a coach, Find participant searches everyone in the portal, whatever they are registered as and including people who haven't renewed, and links them. Their email is filled in and the coach's NCCP record goes with them. The list shows who each coach was found as and whether their membership is in force. A match by name alone can be changed, and a link can be undone.
* Match to a Registered Participant shows what each person is registered as and whether they have renewed.

= 0.25.0 =
* Add past evaluations: rows with something in an optional Check column are compared with the NCCP records from The Locker. They count when the coach has an evaluation there around that date, or was certified at that level then. The others are listed with their NCCP status and left out unless selected.

= 0.24.1 =
* NSO Uploads, Merged records explains itself: what each record is (one record mixing two people, not a duplicate), what “Give to” does, and what happens to each person, including someone whose name comes off a record. It also says that a shared email is a separate problem, and it opens on the group that has records.

= 0.24.0 =
* National champions is a section of its own, next to the Hall of Fame (under Resources for administrators), with its own column in Sections by type of access. Everyone who had the Hall of Fame has it at first. Needs the Boxing Canada Hall of Fame plugin 0.5.0.

= 0.23.0 =
* Coach Programs, Connections, Record facilitators: Add past evaluations. An NSO Administrator chooses an Excel or CSV file with one row per evaluation (NCCP#, Level, Evaluator, Date Evaluation Completed), and the charts show who evaluated each coach. Only evaluations with a completion date are taken. One that is also in The Locker or was done in the portal is counted once. The list is checked before saving, and a mistake can be removed. Coaches only receive their own, and the file isn't uploaded or kept.

= 0.22.1 =
* Only NSO Administrators can print participant cards: from My card, a participant's card, Manage cards, the print queue and Print by purchase date. The card links file (CSV) for printing companies is theirs too. PTSO Administrators still issue and replace cards, and print Record Book stickers and mailing labels. Everyone can still show their card and save it as an image.

= 0.22.0 =
* Boxing books: NSO Administrators upload many photos at once (Approvals, Boxing books, Upload photos). One folder for each boxer, or a ZIP file of the folders. Boxers are matched by name, iPhone photos (HEIC) work, each photo is straightened, and a photo that is already there isn't added twice.
* Read with Claude is now always shown, also when no pages are waiting.

= 0.21.0 =
* Boxing books without a charge for each page: photos of bouts wait in a queue (Approvals, Boxing books). An NSO Administrator downloads a batch as one PDF, gives it to Claude in an ordinary Claude account with the message the portal prepares, and pastes the answer back. Each result goes to its own photo and boxer by the code printed under the photo.
* The same batch can be read a second time: whatever the two readings disagree on is marked.
* Photos taken at a competition of an athlete who wasn't found among the registered boxers are in the queue as well, and an NSO Administrator chooses the boxer.
* Automatic reading with a key from Anthropic remains possible, and is optional.

= 0.20.0 =
* Boxing book (Record Book): boxers and coaches photograph the paper boxing book. The camera checks the light, size, angle and steadiness, takes the photo by itself, and straightens the page. Medical pages, the annual medical, SCAT and other documents can be photographed too.
* The bouts pages can be read automatically (Approvals, Boxing books, Automatic reading: needs a key from Anthropic). Each page is read twice; whatever is doubtful is marked, and nothing becomes a result until a person confirms it next to the photo. Corrections improve later readings. Without a key, results are entered by hand next to the photo.
* Approvals, Boxing books: PTSO and NSO Administrators verify the results. Only verified results count in a boxer's wins and losses.
* Photos taken by officials at the document check of a competition arrive in the boxer's Boxing book (needs Competitions 1.351.0).

= 0.19.0 =
* Coach Programs, Connections, Record facilitators: Fill in from a spreadsheet. An NSO Administrator chooses an Excel or CSV file with one row per coach (Course Date, Course Name, LF/E, NCCP#), and each course from The Locker gets its facilitator from the coaches the two lists have in common. Matches that are uncertain are marked and not selected, names can be linked to registered participants, and nothing is saved before it is checked. Courses that already have somebody recorded are left as they are. The file itself isn't uploaded or kept.

= 0.18.1 =
* My connections: coaches and officials see their own chart of who facilitated their courses and who evaluated them, from My profile, and in the pathway page when they have it. They only receive their own records. PTSO Administrators (own province) and NSO Administrators see everyone's as before.

= 0.18.0 =
* Coach Programs and Officials Programs have a new Connections part: a flow chart for each participant showing their courses and evaluations and who facilitated or evaluated each one, and the same chart from the facilitator's or evaluator's side. Participants who had most of their courses and evaluations with one person are flagged, and so are those trained and evaluated by the same person. PTSO Administrators see their own province. The chart also opens from a participant's membership record.
* Coach Programs, Connections, Record facilitators: The Locker's report doesn't say who facilitated a course, so NSO Administrators record it here, once per course or for several courses at once.

= 0.17.0 =
* Officials Programs, Officials pathway: the pass marks of Judging practice are set here for each judge level: Pass (80%), Strong Pass (90%) and High Performance (95%) at first. They apply to all the training bouts of a level together, not to single bouts (needs Competitions 1.347.0).

= 0.16.4 =
* Fixed: Judging practice (the list, Edit training video, My scores, All judges) did not scroll when the mouse was over it. Other short pages of another app shown in the portal had the same problem.

= 0.16.3 =
* Judging practice: a training video covers the whole window, with one button back to the web view (with Competitions 1.345.0).
* Judging practice: the page scrolls as one and the footer comes at its end, instead of staying on screen. The same for the other sections that show a page of another app: the footer no longer stays in view under them.

= 0.16.2 =
* Registered Participants directory: the "Card printer (PDF)" button on a participant's card shows only for NSO Administrators. PTSO Administrators still have Save image and Print on paper.

= 0.16.1 =
* My card: the "Card printer (PDF)" button shows only for NSO Administrators. Everyone else still has Save image and Print.

= 0.16.0 =
* The Hall of Fame is a section of the portal, for the types of access ticked in Sections by type of access (everyone at first). Needs the Boxing Canada Hall of Fame plugin 0.2.0.

= 0.15.0 =
* On a phone, every section fits the width of the screen: nothing scrolls sideways, and a field never makes the page zoom in. Tables become cards, the parts of a page share one compact switch, and long texts and finished items start closed.
* Buttons look like buttons, in four levels: red for the main action of a screen, blue for the main action of a row, outlined for the others and grey for the smallest. Actions that were text links are now buttons.
* On a phone, the name, participant number and access are in the account menu at the top right, and the sign-in form comes before the livestreams.
* Windows open full screen on a phone, with their buttons always in reach.
* More of the portal is in French.

= 0.14.0 =
* Works with the new Boxing Canada Feedback plugin: a notification can open a feedback form, and emails to coaches after an evaluation or a course can carry the link to it.

= 0.13.0 =
* Sections by type of access: Judging practice has its own column, for every type. It starts ticked for Officials and NSO Administrators, who already had it, and unticked for everyone else. The page itself follows the boxes too.
* View as: Judging practice shows for someone who hasn't activated their account yet, and opens as that person, view only (needs Competitions 1.340.0).

= 0.12.1 =
* Sections by type of access: Coach Programs can now be shown to coaches, view only (the coaching pathway: levels, requirements and evaluation tasks). It stays hidden for them until you tick it.

= 0.12.0 =
* Sections by type of access: Coach Evaluator and Club Auditor are now user types with their own rows. They apply on top of a person's registration, whatever it is in Trackie, and someone with several types sees every section that any of their types allows.
* Nobody's access changes with the update: each new row starts with only its own section (My Evaluation Assignments, Club Audits), and only where that section wasn't hidden from any type.
* Coach Evaluators and Club Auditors can be given Coach Programs and Officials Programs, view only.

= 0.11.1 =
* Sections by type of access: Officials Programs can now be shown to Officials and Medical Officials. It stays hidden for them until you tick it.
* Officials and Medical Officials see it view only: their own officiating qualifications and the officials pathway (levels, requirements and evaluation tasks). Officials courses, evaluation requests and evaluators stay with administrators.

= 0.11.0 =
* Certified club certificate: a Letter-size PDF on the same template as the officials' certificates, in English and French, naming the club and its owner/operator, with the audit date, the date it is valid until and the Executive Director's signature. The club's manager and contacts, the PTSO of its province and NSO Administrators download it from Club Audits, only while the club is certified.
* Club audits ask for the club's owner/operator. A confirmed pass puts the name on the club; administrators can change it in Clubs. It isn't shown on the listing or shared publicly.

= 0.10.0 =
* Club Audits, a new section: club auditors fill in Boxing Canada's Club Audit Checklist online (19 items in five parts, each Compliant, Minor or Major Non-Compliance, with notes), on a phone, tablet or computer. Answers are saved as they go, then the audit is signed and submitted.
* Boxing Canada names the club auditors and the provinces they audit in. Auditors can't audit a club they manage, are a contact for, or are registered with.
* Boxing Canada reviews each submitted audit and confirms whether the club passed. A club that passed is a Boxing Canada Certified Club for 12 months from the audit date.
* A submitted audit can be read and printed by its auditor, NSO Administrators, the PTSO Administrators of the club's province, and the club's manager and contacts.
* Clubs: certified clubs are marked, with a "Certified clubs only" filter, and administrators can name a club's contacts. The public club list used by the Club Finder (1.1.0) says which clubs are certified.


= 0.9.0 =
* Calendar: when the website has the Boxing Canada Calendar plugin, the portal's Calendar tab, the public Events Calendar tab, calendar notifications and My Competitions open it. Its number is the events waiting for your approval. Without the plugin, the portal's own calendar stays.
* Links from the calendar open the right sanction request or event in the portal, after signing in if needed.
* Governance: committee chairs and secretaries who only have a portal account can save their meetings. They were sent back to the portal instead.

= 0.8.1 =
* Record Book: the "Run SCAT6 screening" button is red, with the same wording, whether Concussion Screenings is shown or hidden.

= 0.8.0 =
* View as: for testing before launch, an NSO Administrator can open the portal exactly as any registered participant sees it, from Registered Participants. It opens in its own tab, needs no password, and works for people who haven't activated their account yet, without activating it.
* It only looks, unless changes are turned on in the bar at the top of the page. Passwords, Face ID and other administrators' accounts stay out of reach.
* Boxing Canada Portal settings, "View as": the switch that turns it off for everyone, and a log of who viewed whom and what was changed.

= 0.7.1 =
* "Safe Sport Training" counts as a Safe Sport credential wherever The Locker lists it: NCCP modules (as before), professional development (non-NCCP) courses and events, in English or French. This applies to profiles, Coach Programs, Safe Sport Programs, club pages, travel passes, Screening and the coaching pathway's Safe Sport requirement.

= 0.7.0 =
* NSO Event Administrator is now separate from portal administrator access (needs Competitions 1.330.0 or later). NSO Administrators no longer manage every event in Competitions automatically: they manage the events they create or are added to. "Add an administrator" has an option, for NSO and PTSO Administrators, to also make the person an NSO Event Administrator, who manages every event.
* Registered Participants, Administrators: a box beside each name gives or removes this access. It is also in Edit account. Only NSO Administrators can change it.

= 0.6.10 =
* Searching for a registered participant ignores accents, both ways: Levesque finds Lévesque, and Lévesque finds Levesque. This covers the directory and every place where a participant, coach, official or traveller is looked up.

= 0.6.9 =
* Usage & replay (needs Competitions 1.327.0 or later): the Portal's screens are included in the usage figures, heatmaps and recordings that NSO staff can open from Competitions. Only signed-in people are recorded. Physicians' and clinical notes are hidden before anything leaves the device. Administrators see a notice that interactions are recorded.

= 0.6.8 =
* Imported records to match: "Match all to registered participants" matches many records at once. It asks whether to match only the records shown on screen or all found, lists who goes with whom so any can be unticked, and leaves doubtful ones in the list. Records matched together can be undone together under "Matched by hand".
* Undoing a match now puts back the NCCP link or Safe Sport status the participant had before it.

= 0.6.7 =
* Imported records to match: each record has a confidence score (0 to 100) for its closest registered participant, from how much of the name matches and how long it is, the same province, and the workshops, modules and PD courses on record. The list shows the highest confidence first (or by name), and the match window shows each person's score.
* Common short names (Mike/Michael, Bill/William) now count as potential matches.

= 0.6.6 =
* Imported records to match: when choosing the registered participant, details that are the same in the imported record (each part of the name, province, email, club) are highlighted in green. The Locker record's province is shown at the top of the window.

= 0.6.5 =
* NSO Uploads, Imported records to match: buttons to show only the records with potential matches, with the same last name only, or with no match. "Mark all as not a registered participant" marks every record in the filtered list at once, after a confirmation. Records marked together can be undone together under "Not registered participants".

= 0.6.4 =
* NSO Uploads, Imported records to match: a new Potential matches column counts the registered participants with the same or a very similar name, and shows how many others share the last name. The match window lists those people first, including when the last name is spelled slightly differently.

= 0.6.3 =
* Every approved sanction request now creates its event in the Competitions app, with the applicant as organizer (needs Competitions 1.322.0 or later). The request form no longer asks whether to use the tournament software; it asks only for the rings and the last day.

= 0.6.2 =
* Create New Event now opens the Competitions app, the one place to create events. NSO and PTSO Administrators can create events there and organize the ones they create (needs Competitions 1.321.0 or later).
* Age categories: Youth Men and Youth Women are now U19 Men and U19 Women; Junior Boys and Junior Girls are now U17 Men and U17 Women. Events and sanction requests saved before show the new names.
* New age categories on sanction requests and events: U23 Men and U23 Women (same weight classes as Elite), Para Men and Para Women, and "+ Add age category" for any other, with its own weight classes.
* Competitors aged 19 to 22 can be placed in Elite or U23.

= 0.6.1 =
* The black header's links now read Member Portal, Competitions and Governance (in French: Portail des membres, Compétitions, Gouvernance). They were Portal, Tournaments and Committees.
* On phones and small tablets the header keeps its logo, name and language switch on one line.

= 0.6.0 =
* My Competitions: boxers, coaches, officials and medical practitioners now see only the competitions they are registered in (it was called My Events, Competition Events or Assigned Events & Bouts). Administrators still see every event.
* Each competition shows the person's own schedule: every medical check and weigh-in, every bout with its time, ring, corner and opponent, a coach's boxers, and an official's assignments once the organizer publishes them.
* Pre-bout medical forms: a boxer is reminded under the bell and on the competition to complete theirs, and a coach to co-sign their boxers', with a button that opens the form.
* Schedule changes: a boxer, their coaches and the officials get one notification when their bouts are added, moved or taken off.
* The schedule, forms and notifications need Boxing Canada Tournaments 1.318.0 or later.

= 0.5.99 =
* Competition Events now shows the events of the Events app (Boxing Canada Tournaments): dates, venue, status, number of boxers, bouts and results, with links to each event's schedule, draw sheets, results and medalists. People who run an event also get "Manage in the Events app".
* An event made from an approved sanction request shows once: its Competition Event says it is run in the Events app and links there.
* Events that aren't published on the website are in their own "Not public yet" tab, seen only by NSO Administrators, the province's PTSO Administrators (for events made from that province's sanction requests) and the people who run them.
* Boxers see the events they are entered in under My Events, matched by membership number. Officials see the ones whose published officials list they are on.
* The Calendar, its exports and the overview's count of upcoming events include the published events too.

= 0.5.98 =
* Sign in with Face ID, Touch ID, a fingerprint, Windows Hello or any other passkey: a new button on the sign-in page, in English and French. Password and participant card sign-in work as before.
* Setting it up: after a password sign-in, a phone or computer that supports it offers "Set it up". Passkeys can also be added and removed under My profile. Adding one more than 15 minutes after signing in asks for the password again, and the person gets an email whenever a passkey is added (under the email settings).
* Faces and fingerprints never leave the person's device; the website keeps only a public key. Needs PHP 8 and https.
* After signing in, the portal opens at the top of the page.

= 0.5.97 =
* Every portal screen, signed in or not, now opens with Boxing Canada's dark site header, the same as in Tournaments and Committees: the logo and "Ring – Boxing Canada's Online Services" (back to the website's home page), links to Portal, Tournaments and Committees with Portal underlined, and the English / Français switch. It replaces the website's white header on the portal; the choice of language carries over to the website's other pages.
* The dark header scrolls away; the person's bar and the main tabs stay at the top.

= 0.5.96 =
* One look across the Portal, Tournaments and Committees: the same fonts, colours and buttons in all three.
* A thin dark "BOXING CANADA" bar at the top links to the other Boxing Canada apps you can use (shown only when you can use more than one), with the app you are in underlined in red.
* Each page now starts with a "You are here" line (main tab › section) and the page title, and the sub-tabs show as a grey switch with the current one in white.

= 0.5.95 =
* Fewer main tabs for administrators: NSO Administrators go from 16 main tabs to 5, and PTSO Administrators from 13 to 5. The main tabs are now National (or Provincial) Overview, Participants (Registered Participants, Approvals, Screening), Competition (Competition Events, Sanction Approvals, International Travel Passes, Calendar), Programs (Coach Programs, Officials Programs, Safe Sport Programs, NSO Uploads, My Evaluation Assignments) and Resources (Safe Sport, Document Library, Clubs, Boxing Canada & PTSOs, Club Manager).
* The sections in a main tab show as a row of buttons under the main tabs, with each section's own sub-tabs below that. Each main tab reopens on the section you last used in it, and its badge adds up the items waiting in its sections.
* On phones the menu lists the five main tabs, and the row of sections scrolls sideways under it.
* Other types of access keep one main tab per section. Sections by type of access works as before.

= 0.5.94 =
* Portal header: a new user bar at the top shows the signed-in person's name, participant ID and province, the type of access they're using (or a switch, if they have more than one), then the notification bell, Scan card, My card, My profile and Sign Out. The main tabs sit right under it and the sub-tabs under those. The separate line with the name and ID that scrolled away is gone.
* On phones the user bar stays on one line: the bell plus an account menu holding Scan card, My card, My profile, the language and Sign Out (and the access switch for people with more than one).
* Warning banners (screening, print queue, weekly uploads, storage) now sit under the sub-tabs and have a "Dismiss warning" button. A dismissed warning stays hidden until the next day or the next sign-in.
* Notifications: "Mark all read" now closes the dropdown.

= 0.5.93 =
* WordPress admin menu: the plugin's menu is now called "Boxing Canada Portal" (was "Boxing Canada") and sits at the very top of the side menu, above Dashboard, followed by Boxing Canada Tournaments and Boxing Canada Committees.

= 0.5.92 =
* Sign-in and Forgot password: a hint under the email / participant ID box explains that the participant ID is the second-last set of digits in the full membership number (PE-2027-CH-M-**XXXXX**-12345). The example in the box is now "you@example.com or 24049" instead of the old BC-2025-8821 format.
* Participant cards: the "PARTICIPANT # / N° DE PARTICIPANT" and "PROVINCE / CLUB" (or "CLUB") labels are now bold, slightly larger and darker, so they read well on cards from the card printer.

= 0.5.91 =
* Faster portal: the notification bell, Mark all read and other buttons respond at once. The page used to rebuild all its data every 5 seconds even when nothing had changed, which froze it for up to a second or more each time at the live site's size; it now does that only when something really changed. Marking notifications read no longer copies all the data, and the "Saving…" indicator no longer redraws the whole page.

= 0.5.90 =
* The "Evaluation Assignments" tab is now "My Evaluation Assignments" (French: "Mes évaluations assignées"), since it only lists the evaluations assigned to the person signed in. The tab-visibility settings and the note sent to new evaluators use the new name too.

= 0.5.89 =
* Section headers: the grey description under a heading now runs across the full width of the card, below the heading and its controls, instead of being squeezed into a narrow column beside them (most visible on Registered Participants and Registrations).

= 0.5.88 =
* Membership cards: the label under the QR code now reads "Scan Membership Info" and, in French, "Numériser les infos d’adhésion", both in the same size.
* Membership cards: the heading shows only the two names, Boxing Canada and the PTSO (no province line and no French "Boxe Canada" line). Cards for Québec say "Boxe Canada" in place of "Boxing Canada". Same on the phone card.

= 0.5.87 =
* "Members" is now "Registered Participants" throughout the portal. Boxing Canada's members are the PTSOs: people buy a membership with their PTSO, which carries an affiliation to Boxing Canada, so Boxing Canada counts them as registered participants (each can hold several registrations a year). The Members tab is now Registered Participants, the National Member Directory is the National Registered Participant Directory, member numbers are participant numbers (Participant #, Participant ID), and membership cards are participant cards, in English and French. Printed cards and Record Book ID stickers say "Registered Participant / Participant inscrit". Emails and error messages use the new wording too.
* Unchanged on purpose: PTSOs are still "a member of Boxing Canada", and board, committee, family and member-club wording, Trackie's own column names (MEMBER #, MEMBERSHIP TYPE) and "membership" where it means the membership people buy from their PTSO stay as they were.

= 0.5.86 =
* Quebec's PTSO is now called Boxe Québec everywhere in the portal, including on membership cards (it was "FQBO / Boxing Québec").

= 0.5.85 =
* Membership cards now show the member's PTSO beside Boxing Canada, with equal space: Boxing Canada and its logo on the left, the PTSO's name and its provincial or territorial flag on the right. This applies to the printed card (all sheet layouts and the card printer PDF), the saved image, My card and the phone card. A member with no province on file gets the Boxing Canada heading across the whole card, as before.

= 0.5.84 =
* The row of sub-tabs no longer scrolls up and down by a pixel or two. It still scrolls sideways on narrow screens when the tabs don't fit.

= 0.5.83 =
* Record Book: Concussion Screenings (SCAT6) now open on the Bout History sub-tab, under Bout History, instead of moving to a sub-tab of their own, so Bout History stays on screen. Bout History has its own Show / Hide button, like the screenings.

= 0.5.82 =
* Possible duplicate accounts no longer lists a parent and child who share a name and email. Two people with the same name and different dates of birth are listed only when the dates look like one date typed wrong (one part differs, or the day and month are swapped); dates years apart are different people.
* A record that holds another person's Trackie registration (an earlier import put a child's registration on the parent's record, for example Oscar's on his father's) is no longer paired with the parent's own record as a duplicate. Merged records has a new "Left as it is" group listing the records left as they were, so each can still be given to the person on the registration.

= 0.5.81 =
* Administrators can activate a member's portal account for them, without the portal sending any email (useful while emails are held). In Members, search for the member and choose Activate (also "Activate for them" on a coach's evaluation). Either get a fresh activation link and code to pass on yourself by text, phone or your own email, so the member still chooses their own password, or activate the account at once with a password you choose (a "Suggest one" button makes a strong one) and give them the sign-in details. NSO Administrators can do it for anyone; PTSO Administrators for members of their own province.

= 0.5.80 =
* Screening Policy online. NSO Administrators add staff, coaches, board and committee members to screening (new Screening tab). Each person answers a few questions about their role (My Screening), which place them at Level 1, 2 or 3 of the policy; the level sets the documents they need: Application, Disclosure and Orientation forms, CAC Safe Sport Training, MED for coaches, E-PIC, VSC, letters of reference, the extra references for people under 18, the yearly Renewal Form and a driver's abstract when asked. Each requirement has its own upload box and links (the order page for the E-PIC, viaSport in BC, the training sites, and printable forms filled in with the member's name). Members see what is still outstanding each time they sign in.
* NSO Administrators see everyone by risk level with progress bars, a grid of every requirement per person, and a review queue: open each file, approve it (with the date on the document, so E-PIC and disclosure forms expire after 3 years) or return it with a note. They can approve training straight from The Locker record, mark a requirement not required, change a person's level, ask for a driver's abstract and record the Screening Committee's decision. Links can be changed under Screening › Settings.
* Screening records and files are seen only by the member and NSO Administrators (not PTSOs). Members can change only their answers and send files; files Boxing Canada has reviewed stay on record.

= 0.5.79 =
* NSO Uploads: fixed uploads that were silently ignored, mostly in Safari. The upload buttons were rebuilt every few seconds as new data arrived, so a file picked while the file window was open never reached the page. Each upload now shows "Reading…" right away, the result says "Saving to the portal…" and then "Saved", and a "Saved" notice confirms the file is in Upload history.

= 0.5.78 =
* Automatic Trackie import: NSO Administrators set how often the portal fetches the Trackie member export and imports it (Members › Automatic import: hourly, every 6 hours, twice a day, daily or weekly at a chosen time, or off). It imports on the server with the same rules as Import from Trackie, saves only members whose record changed, keeps a log of recent runs, and notifies NSO Administrators when it starts failing. It needs a private export address (and key) from Trackie; the key is stored encrypted.

= 0.5.77 =
* Clubs: each club can be placed on an OpenStreetMap map. "Find on the map" looks up the address (or the postal code or city), and the pin can be dragged or clicked into place. Administrators see which of their clubs aren't on the map yet and can find them all at once.
* A public club list (/wp-json/bcp/v1/clubs) for the new Boxing Canada Club Finder plugin, which PTSO websites install to show a map and search of clubs.

= 0.5.76 =
* Clubs: "Unattached" and similar entries on member records are no longer suggested as clubs.

= 0.5.75 =
* New Clubs section: a directory of boxing clubs everyone can browse, by province or territory, searchable by name, city or coach, and filterable by programs offered (children, teens, adults, masters, recreational, fitness, non-competitive sparring, competition, women only, para, adaptive, coach development). Each club has its location, contacts, head coach, programs and notes.
* PTSO Administrators add, edit and remove their province's clubs; Boxing Canada can edit every club. Administrators also see the clubs members name on their records that aren't listed yet, to add them in one click.
* The Clubs section appears in the "Sections by type of access" grid.

= 0.5.74 =
* Officials certificates: the Executive Director's signature, name and title are centred on the signature line, with the English title, the French title and Boxing Canada / Boxe Canada on their own lines.

= 0.5.73 =
* Officials certificates: French and English at the same size. "Certificate / Certificat" and "Boxing Canada / Boxe Canada" are equal; the French level names are badges the same size as the English ones (shrinking together only when a long pair doesn't fit, instead of being left off); the member number and the signature line show both languages.

= 0.5.72 =
* Non-members (officials courses and coach evaluations): an optional "Last Trackie membership number" for people who were members before. The full number or just the person number; the person number becomes their Boxing Canada number, which links their past seasons and joins a future Trackie registration to the same account. A number someone in the portal already has is refused.

= 0.5.71 =
* Officials courses: add someone who isn't a member ("The official isn't a member"). They get a Boxing Canada number and an account (not a membership: no card, not counted as a member), an activation email about their officials qualifications, and are added to the course. Recording gives them their qualifications and a certificate like everyone else.

= 0.5.70 =
* Officials courses: each official has a "Qualification earned" choice, set to the course's qualification by default and changeable one by one. Recording gives each official the qualification chosen for them, and their certificate shows it.

= 0.5.69 =
* Registrations by week now counts registrations by default (a member who registers as a Senior and a Coach counts twice), with a switch to count members instead.
* NSO Uploads > Weekly counts: paste Boxing Canada's manual weekly registration totals (the "Historical Registrations by week" sheet). Past seasons with weekly counts are drawn from them as dashed lines on the national chart; seasons with only a final total are listed under the chart.

= 0.5.68 =
* National Overview > Registrations by week: members registered week by week through the season (week 1 = September 1–7, the last week ends August 31), this season against last season and, optionally, earlier seasons. All PTSOs combined or one province at a time; total so far or new each week; hover for each week's figures; table view.
* National Overview > Weekly, by province: a card per province and territory comparing this season so far with the same weeks of last season.
* Provincial Overview: the same chart for the PTSO's own province.
* Trackie imports now keep each member's first registration date of the season in the season history, so past seasons can be charted once their export is imported.

= 0.5.67 =
* NSO Uploads > Merged records: records that hold another person's Trackie registration (merged by earlier imports through a shared email), grouped into "Ready to fix", "Has certifications" and "Needs a decision". Fixing gives the record to the person on the Trackie registration (name, date of birth, gender, roles, member number; the old number still works for sign-in). "Fix all" for the ready ones; "Leave as it is" for the rest.
* Trackie import: faster matching when many members share a name and birth date or an email.

= 0.5.66 =
* Trackie import: people who share an email (a parent and child, a club address) are no longer merged into one record. A shared email links a Trackie row to a member only when the first name or date of birth also agrees.
* After an import, a report lists records that hold another person's Trackie registration (merged by earlier imports) and the new records created for people who share an email, with a CSV download.
* Rows for an earlier season whose membership is still in force can now create the member's account.

= 0.5.65 =
* Limited email testing: a new "Copy testers' emails to" setting. Every email sent to a tester also goes to these addresses as a hidden copy.
* Coach evaluations: when the coach hasn't activated their portal account, the evaluator (and Boxing Canada) see a notice with a "Send activation email" button.

= 0.5.64 =
* Limited email testing: a new "Testers" list in the Email settings. Emails addressed to testers are sent to them for real while emails are held or sent to the test addresses; everyone else stays held or redirected. Copies go only to other testers or administrators. Each one is recorded in the email log as "Sent to tester".

= 0.5.63 =
* Evaluators who haven't activated their portal account yet now appear when assigning an evaluation, marked "Not activated yet" (also shown in the Evaluators list).
* Their assignment email includes an activation link and code (a fresh one if theirs has expired), so they can activate and open the evaluation.

= 0.5.62 =
* Coaches who order an evaluation but aren't members: in Coach Programs > Square orders > Match to member, "Not a member: give them a number" creates an account with a Boxing Canada number, creates the evaluation request and emails the coach their number and an activation link (English or French). They can sign in and do the evaluation without a membership: no membership card, not counted as members, marked "No membership" in Members. A later Trackie membership with the same email joins the account.

= 0.5.61 =
* Coach evaluators who aren't members of Boxing Canada: Coach Programs > Evaluators > Add evaluator > "Add someone who isn't a member". They get a Guest Evaluator account and a bilingual activation email. They see only their evaluation assignments (plus Calendar, Safe Sport, Documents and Boxing Canada & PTSOs), have no membership card and aren't counted as members.
* Guests can be assigned evaluations before they activate, and are labelled "Guest" in the assignment list and the Evaluators list.

= 0.5.60 =
* WordPress > Boxing Canada > Settings has a new grid, "Sections by type of access": one row for each type of access (Boxer, Coach, Official, Medical Official, PTSO Administrator, NSO Administrator), one column for each section of the portal, and a checkbox to show or hide that section for that type of member.
* The grid replaces the "Hidden sections" page on NSO Uploads and starts from what was hidden there.

= 0.5.59 =
* NSO Administrators can hide sections Boxing Canada isn't ready to use (NSO Uploads > Hidden sections): Competition Events, sanction requests and approvals, Safe Sport, the Document Library, International Travel Passes and the Calendar. Hidden sections disappear for everyone except NSO Administrators.

= 0.5.58 =
* Sign-in boxes on other parts of the site (the Ring's judging practice, sanctions, tournament and app pages, the Committees sign-in) now show one "Sign in with Boxing Canada" button that opens the portal sign-in and comes back to the page afterwards. In French when the page is in French.
* Sign-in boxes meant for the dashboard are left alone.

= 0.5.57 =
* Members are no longer dropped onto WordPress's login page. Sign-in links from other parts of the site (the Ring's judging practice, sanctions and app pages, the Committees site) open the portal sign-in and return to the page afterwards.
* A wrong password in another plugin's sign-in box now lands on the portal sign-in with the error shown and the name filled in.
* Every "Forgot your password?" link on the site opens the portal's own password reset, and the reset email brings the member back to where they started.
* Website accounts without a membership (for example committee-only accounts) can sign in through the portal and go on to their page.
* The plain WordPress login page and the dashboard login are unchanged for site administrators.

= 0.5.56 =
* Sub-tabs: every tab now shows its sections one at a time behind a row of sub-tabs, instead of one long page (for example Members: Member directory, Print queue, Membership cards...). The chosen sub-tab is kept while you move between tabs, and arrow keys move between sub-tabs. Competition Events splits into current, recent and archive; Safe Sport Programs and the National Overview split into shorter pages.
* Judging practice (from the Ring) opens inside the portal, with the portal's header, tabs, fonts and colours, instead of jumping to a different-looking page.
* Forgot your password? now stays in the portal: enter your email, then choose the new password from the link in the email, which opens the portal. No WordPress login pages on the way.
* A member who signs in on a WordPress login page with nowhere particular to go lands in the portal.
* Signing in with a password before activating now offers "Email me a new activation link".

= 0.5.55 =
* Sign in with a card: a member whose account isn't activated yet gets "Email me a new activation link" (to the address on their membership, shown masked) instead of a dead end. The email follows the email settings.
* "Forgot your password?" from the portal now comes back to the portal: once the new password is set, the member is signed in and taken to the portal, not to another page on the website.

= 0.5.54 =
* Phone card: a "My membership" box under the status with the expiry date, the current membership categories and the membership history by season (from the imported Trackie seasons).
* Phone card: step-by-step instructions for Android (Chrome and Samsung Internet) as well as iPhone. The steps for the phone in hand come first; the other phone's steps are folded underneath.

= 0.5.53 =
* NSO Uploads > Executive Director's signature: upload a scan or phone photo of the Executive Director / CEO's signature with their name and title (English and French). The paper is removed and the signature cropped in the browser. Only NSO administrators can change it; members can't see it.
* Officials certificates: the Boxing Canada signature line uses that signature, name and title. The instructor is now listed with the course details instead of on a signature line. The logo sits fully inside its circle.

= 0.5.52 =
* Officials certificates redesigned: dark side panel with the logo in a gold medallion and a red and gold sash, the official's name in script, the levels as red badges, course details, signature lines and a gold seal. Includes the Great Vibes font (SIL Open Font License).
* Fixed: a change could briefly undo itself on screen when several changes were saved quickly (for example adding people and then changing one of them), and an action taken in that moment used the old value.

= 0.5.51 =
* Sign in with your membership card: on the sign-in screen, scan your card (camera, USB scanner or pasted link), then confirm it's you with your password or a 6-digit code emailed to you. A card alone never signs anyone in. Scanning your own card with a phone camera offers "Sign in to the portal with it". Replaced cards can't be used; each sign-in appears in the card's scan history.

= 0.5.50 =
* Officials certificates: once an officials course is recorded, print a bilingual certificate (Letter, landscape) for every official who completed it, or for one official. It shows the Boxing Canada logo, the official's name, the level(s) the course gave, the course date, and signature lines for the instructor and Boxing Canada.

= 0.5.49 =
* Officials Programs > Officials courses: record who completed an officiating course. Choose the instructor (looked up in the portal, or typed if they aren't a member), the course (Judge 1, Referee 2, Referee 2 / Judge 2 ... Referee 4 / Judge 4, from the officials pathway), the date and province, then add the officials by name, member # or email. Courses save as you go; "Record qualifications" gives each official who completed it the course's levels.
* Officials hold referee and judge levels separately; their membership record shows each level with its date, course and instructor. Members can't change their own qualifications.

= 0.5.48 =
* Course Completion Emails moved from NSO Uploads to the Coach Programs tab. The prompt after a Locker upload is unchanged.

= 0.5.47 =
* After any upload of Locker reports, the result window offers the congratulations emails when coaches completed Instruction Beginner or Competition Introduction in the last 60 days and haven't been emailed yet, including ones from earlier uploads. "Choose who gets the email" opens the list to preview, send, or mark as already contacted.

= 0.5.46 =
* Members > Print queue: every unprinted card, Record Book sticker and mailing label, grouped by province, with how long the oldest membership has waited. Print a province when it's worth it: in packing order (Batch Shipping Report on Letter paper, then cards, then stickers and labels), then Mark as printed.
* Alerts for NSO administrators anywhere in the portal: a warning once a province has waited 7 days, a red alert at 14 days.
* Tracking starts from a date Boxing Canada chooses, so memberships shipped before the portal took over don't fill the queue.
* The date-range printing is now "Print by purchase date", for reprints and catch-ups.

= 0.5.45 =
* Members > Batch printing > Batch Shipping Report: a Letter page per province listing every member in the batch by membership category (with a count per category), name, full Trackie member #, what goes in the envelope (card, stickers, label) and a tick box. Three columns fit 200+ members on a page, with Packed by / Checked by / Shipped on lines.

= 0.5.44 =
* My card › Put your card on your phone: a private link (different from the card's QR code) that opens the member's card on their phone. Saved to the home screen it opens like an app and still works with no connection. Step-by-step help for iPhone and Android, English and French. Replacing a card turns the old phone link off.

= 0.5.43 =
* Members > Batch printing: cards, Record Book stickers and mailing labels for many members at once. Choose everyone not printed yet, or the memberships bought in Trackie between two dates (REGISTRATION DATE). Province filter, counts and member list first; labels grouped per member; cards in PDFs of 100; a separate "Mark as printed" step once printing worked.

= 0.5.26 =
* Fix: importing a large older season from Trackie (for example 2022, about 9,000 members) said "A file was too large" and didn't save that season's history. Records up to the server's 2 MB limit are now saved whole.
* Fix: rows in an older season's export never create portal accounts (before, a row with no member # or email and a current expiry date could).
* Season history now also counts members with no member # or email (matched by name and date of birth), and keeps every membership of a member listed on several rows.

= 0.5.25 =
* Gender Balance graphs: a dashed goal line at 35% marks Boxing Canada's goal of 35% women by 2035 on every bar (Canada, each membership type and each province), with a legend entry. A women's share at or above the goal is shown in green.

= 0.5.24 =
* National Overview: choose which members the membership graphs show: all current members, or one season (2027, 2026, 2025 … back to 2015), with each season's member count in the list. The gender balance graph follows the same choice. "All current members" now leaves out memberships that have expired.
* Every Trackie import keeps a season history (who held which membership, in which province, each season), so past seasons can still be counted after members renew. Older seasons' Trackie exports can be imported to fill in past years: those rows are kept for the history only, never overwrite a member's current record, and don't create accounts for lapsed memberships.

= 0.5.23 =
* New NSO Uploads tab (NSO Administrators only): upload The Locker reports (Events, Multi-Sport, Certification, Non-NCCP External PD) and the Sport Integrity Canada Safe Sport report in one place, see when each was last imported, the weekly reminder, a history of uploads, and Imported records to match (moved here from Coach Programs). The weekly reminder now points here.
* New Safe Sport Programs tab (NSO Administrators only): an upload button for the Sport Integrity Canada report, and Safe Sport education across current members (completed, in The Locker only, in progress, not on record) for coaches, officials and boxers and by province, with the members behind each number.
* Officiating levels given a Locker context now take certifications from The Locker's Certification report, like coaching levels.

= 0.5.22 =
* Large imports save about 8 times faster: changes now go to the server up to 200 at a time instead of about 4 (a 3,000-member Trackie import saves in about 15 seconds instead of 2 minutes). The "Saving N changes… keep this page open" notice clears much sooner.

= 0.5.21 =
* NCCP coaching summary: new "Records by year completed" column chart of NCCP boxing workshops, NCCP Multi-Sport modules and non-NCCP PD courses in the portal, from the first year with data to this year. Years with no records are shaded and listed for each type, to show where Locker data is missing. A provincial view counts its province's coaches.

= 0.5.20 =
* Trackie imports no longer replace membership fields Boxing Canada changed in the portal. When Trackie has a different value, the portal value is kept and the difference is listed in the Member Directory (Review) to keep the portal's value or use Trackie's. A kept value isn't raised again for the same Trackie value; when Trackie catches up, the difference clears by itself. Blank Trackie cells still never clear anything.
* The membership record shows which fields were changed in the portal and any Trackie value waiting for review.

= 0.5.19 =
* New in Coach Programs: Imported records to match. People in the Sport Integrity Canada Safe Sport report who couldn't be matched to a member, and Locker records whose NCCP # isn't on any member, can be searched and matched to a member by hand, or marked as not a member, without editing the report file. Matches are remembered for the next import and can be undone.
* A Locker record matched by hand becomes the member's NCCP # in the portal (their transcript, pathway, cards and evaluations); Trackie isn't changed, and the profile notes the link.

= 0.5.18 =
* Import the weekly Sport Integrity Canada Safe Sport report ("Online Course Activities", .xlsx or .csv) with Import Locker reports. People are matched to members by email, then name; each member's Safe Sport status (completed with date, or in progress) is kept on their record and shown on their profile. Anyone who couldn't be matched is listed.
* New requirement source "Safe Sport course (Sport Integrity Canada report)", added as an "or" on the Safe Sport requirements. Event staff checks, the NCCP summary's Safe Sport tile and club coach lists count it too.
* The weekly upload reminder now includes the Sport Integrity Canada report along with the Locker reports.
* Import Locker reports now reads Excel (.xlsx) files.

= 0.5.17 =
* Import Locker reports now recognises The Locker's "Non-NCCP External PD - Detail" report (Respect in Sport, Keeping Girls in Sport, Commit to Kids, HIGH FIVE and other courses outside the NCCP). Its rows go into each coach's professional development courses, not their NCCP Multi-Sport modules, and count for the Safe Sport requirement's Respect in Sport alternative. The summary shows how many of the coaches are Boxing Canada members.

= 0.5.16 =
* Readiness requirements can have "or" alternatives: a requirement is met when it, or any alternative, is met. Add them in Coach Programs › Edit level › Readiness requirements with "Add an 'or'". The pathway chart shows the alternatives and which one was met.
* New: import lists of non-NCCP professional development courses (for example Respect in Sport) with Import Locker reports. Any CSV with a course column and an NCCP #, email or name column works; rows are matched to coaches by NCCP #, then email, then name, and rows that can't be matched are listed. The courses show on the NCCP transcript and count for Safe Sport.
* The Safe Sport requirements (Instruction Beginner and Competition Introduction) now also accept a Respect in Sport course from the professional development list.

= 0.5.15 =
* Temporary: Create a test request, under Square evaluation orders in Coach Programs. Choose a real coach and a level; the request uses the coach's real member and NCCP (The Locker) records, shows their record before you create it, and is marked Test everywhere. Nothing is paid. Unless you tick that the coach agreed to help, the coach doesn't see it or get notifications, and emails the evaluator sends them go back to the sender marked TEST. Certifying on a test request doesn't change the coach's certification or create a card or Locker task. Test requests can be removed at any stage.

= 0.5.14 =
* Boxing Canada administrators can remove an evaluation request that has no evaluator yet (a duplicate, a test, or an order matched to the wrong member), from the waiting list or All evaluations. A request from a Square order can put the order back on the list to be matched again. Removing doesn't refund Square; Decline still does that.

= 0.5.13 =
* Add an Evaluator now lists every member, whether or not they've activated their portal account and whatever their membership role. Certified members come first (highest level first), then coaches or officials and administrators, then everyone else. Each row shows the member's roles and whether they haven't activated yet.

= 0.5.12 =
* Gender Balance graph: a small group that rounds to 0% now shows as <1%.

= 0.5.11 =
* National Overview: new Gender Balance by Membership Type graph. It shows the share of women, men and non-binary members in each membership type for Canada, and you can pick any province or territory (from the list or the women's-share bars) to see its own balance. It uses the gender from Trackie, which includes Non-binary, and falls back to the portal profile.

= 0.5.10 =
* Age-group membership types are renamed: Youth is now U19 (Youth), Junior C is U17 (Junior C), Junior B is U15 (Junior B) and Junior A is U13 (Junior A). They're listed from oldest to youngest. Trackie values in either form (for example "Junior B", "U15" or "U15 (Junior B)") are recognised.

= 0.5.9 =
* Membership by Type no longer shows a stray "member" category. It was left over from Trackie types such as "Lifetime member", which are now counted as Lifetime.

= 0.5.8 =
* National Overview › Membership by Type: every province lists the membership types in the same order. A type a province has no members in is shown as a blank line, not left out, so provinces line up for comparison.

= 0.5.7 =
* Fixes "Can't reach the portal server" and "There has been a critical error on this website" once real member data is loaded. An administrator's data load needed about 460 MB of memory at the live site's size, so PHP stopped at its 256 MB limit. It now needs under 50 MB.
* The data load is written record by record to a temporary stream instead of being built in memory.
* Member records are scanned a few hundred at a time where only a few fields are needed (who a coach coaches, club lists, the coach list on the sign-up page).
* Single members are looked up directly instead of loading the whole membership.
* Field names and short values shared by every Trackie record are stored once in memory.
* New memory test at the live site's size (tests/memory_test.py).

= 0.5.6 =
* Fixes server timeouts with real-size data, especially during Trackie and Locker imports. Saving a batch of 200 member records took about 10 seconds with 10,000 members and now takes under a second. Every save used to reload and decode all member records, and permissions were worked out again for each record in a batch.
* Club managers' data loading and regular checks for changes took about 10 seconds with 4,400 Locker records and now take under half a second.
* New speed test at real size (tests/scale_test.py).

= 0.5.5 =
* The Locker's "Certification – Detail" report can be imported alongside Multi-Sport – Detail and Events – Detail (Coach Programs › NCCP coaching summary). It is treated as the official NCCP status.
* Where it lists a coach for a context (Instruction – Beginners, Competition – Introduction, Competition – Development), its status decides whether they show as in training, trained or certified, instead of the status worked out from courses and modules.
* A coach the report lists as Certified is recorded as certified at that level on their membership, with a note in their certification history. A level is never lowered.
* The report lists each stage a coach reached (In Training, Trained, Certified); the highest is used. "(Transferred)" statuses are recognised. Postal codes, gender and municipality from the report are not kept.

= 0.5.4 =
* Members can hold more than one role, for example a Senior boxer who is also a coach. The Trackie import gives each member every role their memberships carry: Coach gives coach, Official gives official, and Senior, Youth, Junior, Masters, Non-Competitive Sparring or Recreational give boxer. Their main role is coach, then official, then boxer. Re-importing adds roles and never removes them.
* A member with several roles switches between them at the top of the portal (for example Coach | Boxer). Each view has that role's pages and permissions.
* Such members appear wherever their roles count: in their coach's My Boxers and club lists as a boxer, and in coach pickers as a coach. Their membership card shows eligibility to compete.
* Administrators set extra roles under Edit account › Also holds. Members can't change their own roles.

= 0.5.3 =
* Membership by Type now counts each membership separately. Trackie lists all of a person's memberships in one field (for example "Senior  Coach" or "Non-Competitive Sparring  Recreational"). These are now split, so each is counted under Senior, Coach, Non-Competitive Sparring and so on, instead of appearing as extra combined categories. The panel shows how many members hold more than one type.
* Membership cards and the card API show combined memberships as "Senior + Coach", and the API also lists them separately (membershipTypes).

= 0.5.2 =
* Email safety switch (Settings › Email): Hold all emails (the default), Send to test addresses instead, or Live. Hold and Test can cover every email this website sends, including WordPress and other plugins. Held and redirected emails are kept in a new Email log.
* Sites upgrading from 0.5.1: if portal emails were off, they are now held. If they were on, they stay live.
* The Trackie import and the email outbox show whether emails are being held.
* While a large change such as a Trackie import is still saving, the portal shows how many changes are left and warns before the page is closed.

= 0.5.1 =
* When the website shows its own header above the portal (the `bcp_site_header` action, Boxing Canada Ring 1.265.0 and later), the portal leaves out its own Boxing Canada brand bar and EN / FR buttons: the website's logo, menu and English / Français link are on top of every portal page, including the membership card check.
* The portal follows the language chosen on the website (the `bcp_site_lang` filter) when there is one.

= 0.5.0 =
* Membership cards with a QR code. Members get theirs under My card (print, or save as an image). Scanning shows whether the card belongs to a current member and their membership type. Signed-in officials, medical officials and administrators also see the details their role allows.
* The same card keeps working after renewal. Lost cards are replaced, and the old code stops working immediately.
* Administrators issue and print cards (Letter sheets or a CR80 card printer) under Members & Approvals › Membership cards, and see each card's scan history.
* Officials, medical officials and administrators have Scan card, using the camera or a pasted link.
* Other plugins fill in their forms from a scanned card with bcp_card_lookup(). Apps on other websites use /wp-json/bcp/v1/cards/verify with a key from Tools › Boxing Canada Portal › Connected apps.
* Every scan is logged, and anonymous checks are rate-limited.

= 0.4.3 =
* The portal page shows the website's own header (logo, Events, Home, Portal) when the site provides one through the `bcp_site_header` action (Boxing Canada Ring 1.233.0 and later), so members can always get back to Home.

= 0.4.2 =
* Coach evaluations: a certified evaluation creates a “Membership cards to mail” task for every NSO administrator (National Overview, Coach Programs and the bell), with the coach’s new level and mailing address. Marking it mailed clears it for all administrators and notifies the coach.

= 0.4.1 =
* Coach evaluations: “What’s been sent in” overview, task by task, with links, files, dates and review status. Videos from YouTube, Vimeo, Google Drive and uploaded files play inside the portal. Evaluators can request specific material on a task; the coach is notified and emailed.

= 0.4.0 =
* Coach evaluations: the evaluator tools from the IB and CI Evaluation Packages as forms on each task, in English and French. Achievement rubrics with evidence (Appendix D), the performance-analysis checklist (Appendix E), and the competency checklist, intervention-frequency tally and time-management grid (Appendix F). Drafts are private to the evaluator; once completed and shared, the coach sees them read-only.

= 0.3.1 =
* Readiness emails show dates in the email's language (14 mars 2026 in French), in both the HTML and plain-text versions.

= 0.3.0 =
* Coach evaluations: one-click readiness email from the evaluator. It shows where the coach stands in the NCCP, what is missing and where to take it in their province (provincial coaching centres for multi-sport modules, The Locker for eLearning, the provincial boxing association for the boxing course), the evaluation tasks with how each is judged, and the tools and reference documents. HTML email with a plain-text copy, in English or French; the evaluator can add notes and a personal message.
* NCCP readiness overview at the top of each evaluation for evaluators.
* Task cards show what the evaluator looks for. CI tasks get their templates and criteria documents.
* Make Ethical Decisions eLearning taken from April 1, 2026 counts for the online evaluation too.
* Coaching pathway › Where coaches take courses: edit the provincial coaching centres.

= 0.2.9 =
* Square evaluation orders: drag order emails into the portal (Outlook .msg or .eml, several at once, forwarded attachments included), with a check-only mode for testing. A backup if the automatic forwarding stops; the same order is never added twice.

= 0.2.8 =
* Assigning an evaluator: evaluators from the coach's province come first and are pre-selected; the waiting list names them.
* Times written by the server are marked as UTC, so they show in local time.
* Developer copies (a linked git checkout) are never self-updated.

= 0.2.7 =
* Members' menu: other plugins on the same website can add a section for a member (filter `bcp_member_links`), shown as a link in the section menu. The Boxing Canada Tournament App uses it to show "Judging practice" (French: "Pratique du jugement") to officials only.

= 0.2.6 =
* Sanction application: new "Tournament software" question (with rings and the last day of a multi-day event). When an approved request asked for it, the Boxing Canada Tournament App (same website) creates the event from the request and makes the applicant its organizer; the request then shows "Open in the Tournament App".

= 0.2.5 =
* Square order emails: tuned to Square's real layout (French and English). Reads the chosen level instead of the levels named in the product description, takes the buyer's name from the subject, and ignores orders for other products (new "Evaluation product name" setting).

= 0.2.4 =
* "Boxing Canada" in the WordPress sidebar, with a boxing glove icon: Settings (moved from Tools) and Open the portal. Old Tools links redirect.
* The Coach evaluations settings (Square inbound email address, allowed senders, evaluation From and Cc addresses) now appear on the settings page.

= 0.2.3 =
* Same as 0.2.2 (installs its own updates on managed hosting; Plugins-screen update links). The v0.2.2 release on GitHub was created before those changes were merged, so they ship as 0.2.3.

= 0.2.2 =
* Automatic updates also work on managed hosting that switches WordPress's background updater off: the portal installs its own releases twice a day. New "Update now" button and a list of what affects updates on the site.
* Plugins screen: "Check for updates" and "Auto-update: on (Turn off)" links on the portal's row.

= 0.2.1 =
* Updates from GitHub: new releases of BoxingCanadaAdmin/boxing_canada_portal appear as WordPress updates and install automatically (can be turned off; optional pre-release channel for test sites).

= 0.2.0 =
* Coach evaluations: Square order emails become evaluation requests; evaluators check readiness against The Locker and Trackie, email the coach, and share a task screen with uploads, online forms, feedback and outcomes.
* Coaching pathway with the current NCCP levels (IB, CI, CD), the 2027 names scheduled, and editable requirements and tasks.

= 0.1.0 =
* First WordPress version of the portal.
