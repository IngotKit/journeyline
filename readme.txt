=== Journeyline ===
Contributors: ingotkit
Tags: travel, tours, trips, departures, itinerary
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 0.15.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Trips, departures, destinations and trip styles for small travel companies. Works with any modern WordPress theme.

== Description ==

Journeyline gives small travel companies everything they need to show their trips:

* Trips with a story, highlights, a day-by-day itinerary, what's included and what isn't, questions and answers, a photo gallery and a map.
* Departures with dates, price per person, seats and book-by dates. Statuses update on their own: Booking open, Guaranteed, Sold out and Booking closed.
* Destinations (countries and regions) and trip styles (the kinds of journey you offer).
* Settings for your own words: Trip, Tour or Journey; your currency, chosen from 158; your group sizes.
* Blocks for trips, departures, itineraries, trip facts and an enquiry form, in any block theme.
* Trip search: where, when, budget and length, with choices built from your own trips and departures.
* A printable itinerary for every trip, which guests can save as a PDF.
* Sample trips at the press of a button, to see everything working before your own trips are in, and removed with another.
* A ready-made trip page: on a block theme without its own, Journeyline supplies one you can change in the Site Editor; on a classic theme, the trip's details follow its story.
* Widgets for Elementor and Beaver Builder, and classic WordPress widgets: every Journeyline block, add-ons' blocks included, in a Journeyline group with its settings.
* Shortcodes for every block, for other page builders such as Divi and Bricks.
* Multilingual with WPML or Polylang: translate trips, destinations and trip styles; dates and prices are entered once.
* Enquiries saved in WordPress and emailed to you, with a copy and your own message for the guest.
* Privacy built in: guests' details work with WordPress's export and erase tools, and you get suggested privacy policy text.

Journeyline is accessible, translation-ready and collects no data about your visitors.

== Frequently Asked Questions ==

= Does it work with Elementor, Divi or another page builder? =

Elementor and Beaver Builder: yes, with widgets in a Journeyline group. Other builders, such as Divi and Bricks: with shortcodes. Add a Shortcode widget or module and type, for example, [journeyline_trips limit="6" show_filters="yes"] or [journeyline_departures scope="all"]. Each shortcode takes the same settings as its block.

= My theme already has its own trip page. =

Your theme's page is used. Journeyline's own trip page only appears when the theme has none. To stop trip details being added on a classic theme, use the journeyline_add_trip_details filter.

== External service ==

Interactive maps: if you add a map link to a trip, the map service you chose (Google Maps or OpenStreetMap) receives the visit only when a visitor presses "Show the map". Before that, nothing is sent.

Exchange rates: only when you change your currency with "Convert my prices" ticked, Journeyline asks the free ExchangeRate-API service (https://www.exchangerate-api.com) for today's rates against the US dollar, from your site's server. Nothing about your site, your team or your guests is sent. Terms: https://www.exchangerate-api.com/terms.

== Changelog ==

= 0.15.0 =
* Seats held by an add-on (such as guests paying for a booking) count as taken.
* The Booking form (Journeyline Bookings) is a page-builder widget too.
* Safer forms: length limits on every field, enquiries only name published trips and dates, and hourly limits that work behind Cloudflare.

= 0.14.0 =
* Works with WPML and Polylang: trips, destinations and trip styles are translated (wpml-config.xml says which fields are translated and which copied); departures, enquiries and reviews stay with the trip in your main language, so every translation shows the same dates and prices. Trip lists and search keep to the visitor's language, and your labels and guest message can be translated.
* Requires PHP 8.2.

= 0.13.0 =
* Trip search block: where, when, budget per person and length. The choices come from your trips and departures, budget bands are set from your prices, and the search is in the address so it can be shared. Works without JavaScript.
* Printable itinerary for every trip, with your logo, every day, the map, dates and prices, and questions. The Itinerary download block (also part of Trip details) links to it; guests choose "Save as PDF" to keep a copy. Search engines are asked not to list it.
* Sample content: Trips > Settings > "Add sample trips" adds three clearly marked example trips with departures, destinations, trip styles, questions and placeholder images; "Remove sample content" removes exactly those.

= 0.12.0 =
* Ready for translation: a translation file with every phrase, currency names included, and translations for the block editor's settings.

= 0.11.0 =
* Privacy: guests' enquiries are included in WordPress's "Export personal data" and "Erase personal data" tools (Tools menu), and Settings > Privacy suggests text for your privacy policy.
* Settings: "When the plugin is deleted" can remove all Journeyline data. It's off by default, so deleting the plugin keeps your trips; switching it off never deletes anything.

= 0.10.0 =
* Settings: the web address for trip style pages is yours to choose (new sites: trip-styles). Sites that already had Journeyline keep their addresses.
* The GitHub updater and its key box move into a shared file that IngotKit's paid add-ons carry, so this plugin can also be published without it.

= 0.9.0 =
* Questions and answers for each trip, and a Trip questions block.
* A photo gallery for each trip, chosen from the media library, and a Trip gallery block: photos open in a viewer with previous, next and their captions (for photo credits).
* A map for each trip: a map image, an interactive map from Google Maps, Google My Maps or OpenStreetMap, or both. The interactive map loads only when the visitor presses "Show the map".
* The Trip details block and every page builder now include them.

= 0.8.1 =
* Trip cards aren't underlined on themes that underline every link, such as Astra.

= 0.8.0 =
* Elementor widgets and Beaver Builder modules for every Journeyline block, add-ons' blocks included, with destinations and trip styles chosen from a list.
* Classic WordPress widgets for every block, for sites that use the classic widget screen.

= 0.7.0 =
* Changing your currency can convert every trip and departure price at today's rate ("Convert my prices", ticked by default). Add-ons convert their own amounts too.
* Trip details box: fields have visible borders in WordPress 7.1's editor.
* Trip styles are a tick list in the editor, like Destinations.
* Email: each enquiry shows whether its email was sent; a warning on the Enquiries screen when emails fail; a "Send a test email" button in Settings.

= 0.6.0 =
* Guests get a copy of their enquiry, starting with your own message (Settings: "Email guests a copy"). Replies come to you. Each address gets at most two copies a day.
* The enquiry email's subject no longer starts the guest's name with "Private:".

= 0.5.0 =
* Trip details block: facts, highlights, day by day, included and not, dates and prices, and an enquiry form, each with its heading. Empty parts are left out.
* A ready-made trip page for block themes that have none, and trip details on classic themes.
* Shortcodes: [journeyline_trips], [journeyline_departures], [journeyline_itinerary], [journeyline_trip_facts], [journeyline_trip_list], [journeyline_enquiry_form] and [journeyline_trip_details]. Settings as on the blocks, for example [journeyline_trips limit="6" show_filters="yes"].

= 0.4.0 =
* Choose your site's currency from a list of 158, with its usual symbol filled in for you.
* Prices shown with a currency code, such as PKR, get a space before the number.
* A shared currency list for add-ons.

= 0.3.1 =
* Departures block: show only one destination (or let the theme choose it for a page).

= 0.3.0 =
* A photo for each destination and trip style, chosen from the media library.

= 0.2.2 =
* Departures: the action link sits in its own group, and add-ons can add another way to ask beside it.

= 0.2.1 =
* Add-ons can add their own blocks, with their own setting names, beside Journeyline's.

= 0.2.0 =
* Trip details box: hook, length, price from, activity level, highlights, included and not included, and a day-by-day itinerary you can reorder.
* Enquiry form: saved privately in WordPress and emailed to you; spam protection with no puzzles or paid services.
* Blocks: Trips (with filters), Departures (with month groups and filters), Itinerary, Trip facts, Trip list and Enquiry form. Themes can replace any block template.
* Search engine data (TouristTrip) on trip pages.
* Updates from GitHub releases, with an optional read-only key for private add-ons.

= 0.1.0 =
* First development version: trips, departures with status rules, destinations, trip styles, settings.
