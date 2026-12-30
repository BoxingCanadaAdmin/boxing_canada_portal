# Boxing Canada Hall of Fame

Public pages: `/hall-of-fame/` and `/hall-of-fame/<name>/`. Management: `/hall-of-fame/manage/`.

## National champions

`/hall-of-fame/champions/` (Elite), `/hall-of-fame/champions-u23/`, `/hall-of-fame/champions-u19/` and `/hall-of-fame/champions-u17/`; add `#y1988` for one year. They show wherever a
profile can: use `champions`, `champions-u23`, `champions-u19` or `champions-u17` as the member in the shortcode or in `data-member`.

`#timeline` opens the timeline, `#timeline=m50,w48,m+90` with these weight classes. hof.js draws it from the list on the page. The classes to choose
from are those of the latest championships of the age group. A class that existed in a year but had no champion stays empty. Only when
it didn't exist (`CLASSES` in hof.js lists the classes of each period), the closest lighter class of that year stands in, or its lightest when nothing was lighter; an open class (+90) follows the open class of each year.

`#decorated` opens the most decorated, `#decorated=m66.7,w51` with these weight classes (`m`, `w` = all classes). `SAME` in hof.js says which classes
replaced one another and so share a list; add a new class there.

`content/champions-details.php` holds clubs and missing provinces of the Elite champions. It is read once per website (option `bchof_champions_details`) and fills
only what is empty. Management > Champions > Load clubs and provinces from a file does the same with a JSON file:
`[{"level":"u19","year":2026,"sex":"m","kg":"50","name":"…","club":"…","prov":"ON"}]`. Clubs of U23, U19 and U17 are not in this public repository.

`results` is the web address of a year's published results, shown under the year. `BCHOF_Champions::add_results()` filled in the ones known in December 2026, once per
website (option `bchof_champions_results`).

U23, U19 and U17 are hidden from visitors until an administrator shows them (Management > Champions; setting `hidden_levels`).

`content/champions.php` holds the published results and is read once per website (options `bchof_champions_loaded` and, for U23, `bchof_champions_u23`). After that the website is the
source: Management > Champions. A `check` note only shows to the people who manage the Hall of Fame, but this repository is public: write nothing private in the file.
A champion with the same name as a member links to the profile (Elite only); `member` names the profile when the names differ.

## Awards

`/hall-of-fame/awards/` shows the annual awards: a main picture, more pictures, what the award is given for, and the winners year by year. Use `awards`
as the member in the shortcode or in `data-member`. Management > Awards adds, hides, orders and deletes awards. A new award is hidden, with its pictures,
until someone shows it. A winner without a name reads "Not awarded". A winner with the same name as a member links to the profile.

`content/awards.php` holds the published winners and is read once per website (option `bchof_awards_loaded`). After that the website is the source.
The pictures are not in this repository, which is public; write nothing private in the file.

In the Portal, Awards is a section of its own (`BCHOF_Page::awards_link()`, column AWARDS, Portal 0.32.0). It follows the Hall of Fame in a grid saved before.

## In the Member Portal

A section of its own, for the types of access ticked in wp-admin > Boxing Canada > Settings > Sections by type of access. The people who manage
the Hall of Fame find the management screens there too. The Portal gets the address from `BCHOF_Page::portal_link()`.

National champions is a section next to it with its own column (`BCHOF_Page::champions_link()`, Portal 0.24.0). In the Portal the Hall of Fame then
has no switch to the champions, and each section only manages its own part.

## In a page

```
[boxing_canada_hall_of_fame]
[boxing_canada_hall_of_fame category="coach"]      athlete, coach, official, builder or administrator
[boxing_canada_hall_of_fame year="2023"]
[boxing_canada_hall_of_fame member="lennox-lewis" lang="fr"]
```

Without `lang` it follows the language of the website.

## On another website

```html
<script async src="https://SITE/wp-content/plugins/boxing-canada-hall-of-fame/assets/embed.js"
        data-src="https://SITE/hall-of-fame/?embed=1" data-lang="en"></script>
```

It puts the Hall of Fame in a frame that takes the height of its content. Optional: `data-member`, `data-category`, `data-year`.
Where scripts are not accepted: `<iframe src="https://SITE/hall-of-fame/?embed=1&lang=en" style="width:100%;height:1200px;border:0"></iframe>`.
Management > Share makes both codes. Settings can switch this off.

## Data for programs

`GET /wp-json/bchof/v1/members` and `/members/<name>` give what the public pages show; `/champions` gives the national champions and `/awards` the awards.

## Suggestions from a file

Management > Suggestions > Load suggestions from a file takes a JSON file. Each entry becomes a suggestion that waits for approval; nothing
goes on a profile by itself. The same part is never loaded twice.

```json
{ "hall_of_fame": "suggestions", "from": "Who prepared it",
  "suggestions": [ { "member": "test-boxer",
    "fields": { "bio": "…", "bio_fr": "…", "born": "May 1, 1950", "born_fr": "1er mai 1950", "cats": ["athlete"] },
    "links": [ { "url": "https://…", "title": "…", "title_fr": "…" } ],
    "photos": [ { "data": "<the picture as base64>", "slot": "head", "caption": "…", "caption_fr": "…", "credit": "…", "check": "…" } ],
    "sources": ["https://…"], "check": "A note for the person who approves; it is not published." } ] }
```

`member` is the last part of the profile's address. An entry with `"new": true` and a `"year"` adds the member when there is no profile at that address (`fields` needs the name). The profile is hidden until
its texts are approved. `slot` is head, boxing or more; pictures are JPG, PNG or WebP. `fields` may hold first, last, cats, clubs, born, died, bio and record (the last four also with `_fr`).

## Profiles and photos

They live in the website's database and in `uploads/boxing-canada-hall-of-fame/`, not in this public repository. A zip may carry a `data/`
folder (`members.php`: a first line `<?php exit; ?>`, then JSON; and `photos/`): it is read once, on activation, when the Hall of Fame is empty. Never commit that folder.
Photos of hidden profiles and of waiting suggestions are kept in a private folder and only open for the people who manage the Hall of Fame.
