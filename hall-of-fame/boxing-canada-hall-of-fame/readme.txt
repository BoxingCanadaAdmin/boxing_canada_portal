=== Boxing Canada Hall of Fame ===
Contributors: boxingcanada
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 0.12.0
License: GPL-2.0-or-later

The members of the Boxing Canada Hall of Fame, in English and French.

== Description ==

* A list with search and filters, and a profile for every member: headshot, boxing photo, more photos, biography, boxing record, clubs and links to other websites.
* The national champions of every year in each weight class: Elite, U23, U19 and U17, with a search by name, year or weight class, a timeline of who was champion when, and the most decorated champions of each weight class.
* The annual awards, each with its pictures and its winners year by year. Awards are added and changed under Manage > Awards.
* Visitors suggest text, links and photos. Each part shows only after someone approves it.
* The whole Hall of Fame in any page with the shortcode [boxing_canada_hall_of_fame], and on other websites with one line of code (Manage > Share).
* Every change to a profile keeps the version before it.

The Hall of Fame is at /hall-of-fame/ on the website, its management at /hall-of-fame/manage/. NSO Administrators of the Member Portal and WordPress administrators manage it; others, such as the Hall of Fame Committee, are added by email address in Settings.

== Changelog ==

= 0.12.0 =
* On phones, one bar holds the menu, the name of the page, notifications and the account. Under it, at most one row of drop-down choices replaces the tabs and filters.
* Awards: the winners are in one line again (year, name, province).

= 0.11.1 =
* National champions: Domenic Filane, Willie DeWitt and Jackie Callura link to their Hall of Fame profile, which has a slightly different name.

= 0.11.0 =
* National champions: each year can have a link to its published results. Add or change it under Manage > Champions. The results that boxingcanada.org already publishes are filled in.

= 0.10.0 =
* National champions show their boxing club at the time of the title, where it is known, and many more have their province. An update fills in only what is empty.
* Most decorated: the champions with the most national titles first, with one list for each weight class and one for all classes together. Weight classes that replaced one another share a list.
* Manage > Champions has a field for the club, reads a club after the province in pasted rows, and loads clubs and provinces from a file.

= 0.9.0 =
* Awards: the annual awards of Boxing Canada, each with a main picture, more pictures and its winners year by year. Under Manage > Awards you add awards, winners and pictures, change the order, and hide an award. It starts with Performance of the Year, National Team Rookie of the Year (men, women) and U19 Nationals Most Courageous Boxer (men, women).
* In the Member Portal, Awards is a section of its own next to National champions (Portal 0.32.0 or later).

= 0.8.2 =
* Timeline of the national champions: a weight class that existed but had no competitors stays empty that year. The closest class only stands in for years when the weight class didn’t exist.

= 0.8.1 =
* Settings: clearer wording for the email addresses that receive new suggestions.

= 0.8.0 =
* A file with suggestions can also bring a new member. The profile stays hidden until it is approved.

= 0.7.0 =
* National champions has a timeline: choose one or more of the current weight classes and see who was champion when. In years without that class it shows the closest class, lighter where possible.
* U23 is a new age group, with the champions of 2024, 2025 and 2026. It is hidden from visitors until an administrator shows it under Manage > Champions.
* The age groups and Manage the champions are on one row.

= 0.6.0 =
* Manage > Suggestions > Load suggestions from a file also takes photos, with their caption and credit. Each photo waits for approval like the texts.
* The introduction above the list uses the full width of the page, and the filters are as tall as the search field in every browser.

= 0.5.0 =
* In the Member Portal, National champions is a section of its own next to the Hall of Fame, with its own management (Portal 0.24.0 or later). On the website and on other websites the switch between members and champions stays.
* A profile opened from the national champions leads back to them.

= 0.4.1 =
* The U19 and U17 champions are hidden from visitors until someone shows them under Manage > Champions. The people who manage the Hall of Fame can already read and correct them.
* Elias Siaca (QC) is the 2024 Elite champion, men 50 kg.

= 0.4.0 =
* National champions: a page for Elite, U19 and U17 with the champion of each weight class, one year at a time, or every year of a weight class or a name. Champions who are members of the Hall of Fame link to their profile.
* Manage > Champions adds and corrects a year, also by pasting rows from a spreadsheet. The published results come with this version and are read once.

= 0.3.0 =
* Manage > Suggestions can load prepared texts from a file. Each one shows with its sources, can be changed in both languages, and goes on the profile only after someone approves it.

= 0.2.0 =
* The Hall of Fame is a section of the Member Portal (Portal 0.16.0 or later) and no longer in the site header. Who sees it is set in Boxing Canada > Settings > Sections by type of access.

= 0.1.1 =
* On a phone, buttons are easier to tap and fields no longer make the page zoom in.

= 0.1.0 =
* First version.
