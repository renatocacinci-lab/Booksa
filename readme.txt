=== Booksa ===
Plugin URI: https://github.com/renatocacinci-lab/Booksa
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPLv2 or later

Online rezervacija termina za salone, ordinacije, servise i slično.

== Opis ==

* Usluge (trajanje, pauza nakon usluge, cijena, boja).
* Zaposlenici s radnim vremenom po danima i pauzom.
* Neradni dani za pojedinog zaposlenika ili za sve (blagdani, godišnji).
* Izračun slobodnih termina koji pazi na postojeće rezervacije, pauze i rok unaprijed.
* Obrazac u 4 koraka: usluga → datum i vrijeme → podaci → potvrda.
* Shortcode `[rezervacije]` i Gutenberg blok "Rezervacija termina".
* Tjedni kalendar, popis termina s filterima, ručni unos i uređivanje, izvoz u CSV.
* E-mail obavijesti: klijentu (nova, potvrđena, otkazana, podsjetnik), administratoru i zaposleniku.
* Klijent može sam otkazati termin preko linka iz e-maila (do roka iz postavki).
* Zaštita od dvostrukih rezervacija (zaključavanje u bazi) i spama (honeypot, ograničenje po IP-u).

== Instalacija ==

1. Mapu `rezervacije-termina` učitajte u `wp-content/plugins/` (ili Dodaci → Dodaj novi → Učitaj dodatak → zip).
2. Aktivirajte plugin.
3. Rezervacije → Zaposlenici: dodajte zaposlenika i radno vrijeme.
4. Rezervacije → Usluge: dodajte uslugu i označite koji je zaposlenici pružaju.
5. Na stranicu dodajte blok "Rezervacija termina" ili shortcode `[rezervacije]`.
6. Rezervacije → Postavke: provjerite e-mail administratora i predloške.

== Shortcode ==

* `[rezervacije]` – klijent bira uslugu.
* `[rezervacije usluga="3"]` – unaprijed odabrana usluga (preskače prvi korak).
* `[rezervacije usluga="3" zaposlenik="2"]` – i unaprijed odabrani zaposlenik.

== Važno ==

* E-mailovi se šalju preko `wp_mail()`. Za pouzdanu dostavu preporučuje se SMTP plugin (npr. WP Mail SMTP).
* Podsjetnici koriste WP Cron, koji se pokreće posjetima stranici. Za točnije slanje postavite pravi cron na poslužitelju koji poziva `wp-cron.php`.
* Vremenska zona se uzima iz Postavke → Općenito. Provjerite da je postavljena na Zagreb.
* Ako stranica koristi cache plugin, izuzmite REST putanju `/wp-json/rzt/v1/` iz cachea.
* Brisanjem plugina podaci ostaju u bazi. Za potpuno brisanje dodajte u wp-config.php: `define( 'RZT_DELETE_DATA_ON_UNINSTALL', true );`

== Za developere ==

Akcije: `rzt_appointment_created( $id, $from_admin )`, `rzt_appointment_status_changed( $id, $new, $old )`, `rzt_customer_cancelled( $id )`.
REST: `GET /wp-json/rzt/v1/services`, `/days`, `/slots`, `POST /book`.
Boje obrasca mijenjaju se CSS varijablama na `.rzt-booking` (npr. `--rzt-accent`).

== Changelog ==

= 1.2.2 =
* Plugin je preimenovan u Booksa. Mapa, postavke i podaci su ostali isti, pa nadogradnja radi kao i do sada.

= 1.2.1 =
* Postavka "E-mail pošiljatelja": koristi se kao From i povratna adresa (bolja dostava, SPF/DMARC).
* Gumb za testni e-mail u postavkama i prikaz zadnje greške pri slanju.

= 1.2.0 =
* Godišnje razdoblje zatvaranja (npr. 1.11.–31.3.), kalendar se otvara na prvom slobodnom mjesecu.

= 1.1.0 =
* Grupni termini s kapacitetom, odrasli i djeca, korak po usluzi, privremeno zatvaranje rezervacija.

= 1.0.0 =
* Prvo izdanje.
