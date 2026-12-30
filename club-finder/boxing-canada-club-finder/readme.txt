=== Boxing Canada Club Finder ===
Contributors: boxingcanada
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later

A map and search of boxing clubs for PTSO and Boxing Canada websites, live from the club list on the Boxing Canada National Portal.

== Description ==

Add `[boxing_club_finder]` to a page. Visitors search by postal code, city or club name, or use their location, choose a distance, filter by programs (children, competition, women only, para and more) and see the clubs on an OpenStreetMap map, nearest first, with contacts and directions.

Clubs are kept on the Boxing Canada National Portal (Clubs) by PTSO administrators. This plugin reads them from the portal and refreshes every few minutes (Settings › Club Finder). If the portal can't be reached, the last copy is shown.

Shortcode options: `province="ON"`, `height="600"`, `lang="fr"`.

Maps: OpenStreetMap tiles and the Nominatim address search, used within their usage policies (cached, one address lookup a second). Leaflet 1.9.4 (BSD-2-Clause) is included.

== Changelog ==

= 1.2.0 =
* French: the map opens in French when French was chosen elsewhere on the site, with French province names and zoom buttons.

= 1.1.0 =
* Boxing Canada Certified Clubs (clubs whose club audit passed, from the portal) are marked in the list and on the map, with a "Certified clubs only" filter. Needs Boxing Canada Portal 0.10.0 or later on the portal's website.

= 1.0.0 =
* First release: map, search by place or current location, distance, program filters, English and French.
