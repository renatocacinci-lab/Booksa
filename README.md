# Booksa

WordPress plugin za online rezervaciju termina, sa sučeljem na hrvatskom. Namijenjen je salonima, ordinacijama, servisima, adrenalinskim parkovima i sličnim djelatnostima.

Autor: [Lynx digital](https://lynx-digital.net/)

> Plugin se ranije zvao **Rezervacije termina**. Mapa plugina (`rezervacije-termina`), shortcode `[rezervacije]` i sve postavke ostali su isti, pa se nadograđuje bez ikakvih promjena.

## Mogućnosti

- **Usluge:** trajanje, pauza nakon usluge, cijena, boja u kalendaru i razmak početaka termina.
- **Grupni termini:** kapacitet po terminu (npr. 25 osoba). Više rezervacija dijeli isti termin dok se ne popuni, a uz svaki termin prikazuje se broj slobodnih mjesta.
- **Odrasli i djeca:** posebna cijena za djecu i ukupna cijena izračunata u obrascu.
- **Zaposlenici:** radno vrijeme po danima s pauzom.
- **Neradni dani** za pojedinog zaposlenika ili za sve, npr. blagdane.
- **Sezona:**
  - godišnje razdoblje zatvaranja (npr. od 1.11. do 31.3.), tijekom kojeg obrazac ostaje vidljiv, ali se ti datumi ne mogu rezervirati;
  - datum od kojeg se primaju rezervacije;
  - privremeno zatvaranje rezervacija s porukom za posjetitelje.
- **Obrazac u 4 koraka:** usluga → datum i vrijeme → podaci → potvrda.
- **Prikaz na stranici:** shortcode `[rezervacije]` i Gutenberg blok „Rezervacija termina”.
- **Administracija:**
  - tjedni kalendar;
  - popis termina s filterima;
  - ručni unos i uređivanje termina;
  - izvoz u CSV.
- **E-mail obavijesti:**
  - klijentu: nova, potvrđena i otkazana rezervacija te podsjetnik;
  - administratoru i zaposleniku: nova rezervacija;
  - predlošci se mogu uređivati.
- **Otkazivanje:** klijent sam otkazuje termin preko linka iz e-maila, najkasnije do roka iz postavki.
- **Zaštita:** od dvostrukih rezervacija (zaključavanje u bazi) i od spama (skriveno polje i ograničenje broja pokušaja po IP adresi).

## Zahtjevi

- WordPress 6.2 ili noviji
- PHP 7.4 ili noviji (testirano na 8.2 i 8.4)
- MySQL ili MariaDB

## Instalacija

1. Preuzmite ZIP s [Releases](../../releases) ili zapakirajte mapu `rezervacije-termina`.
2. U WordPressu otvorite **Dodaci → Dodaj novi → Učitaj dodatak** i odaberite ZIP.
3. Aktivirajte plugin.
4. Pod **Rezervacije → Zaposlenici** dodajte zaposlenika i radno vrijeme.
5. Pod **Rezervacije → Usluge** dodajte uslugu i dodijelite je zaposleniku.
6. Na stranicu dodajte blok **Rezervacija termina** ili shortcode `[rezervacije]`.

## Shortcode

| Shortcode | Opis |
|---|---|
| `[rezervacije]` | Klijent bira uslugu |
| `[rezervacije usluga="3"]` | Unaprijed odabrana usluga |
| `[rezervacije usluga="3" zaposlenik="2"]` | Unaprijed odabrani usluga i zaposlenik |

## Napomene

- E-mailovi se šalju preko `wp_mail()`. U **Postavke → E-mail pošiljatelja** upišite adresu na domeni koja smije slati s vašeg servera (SPF/DMARC). Plugin je koristi i kao povratnu adresu. Ispravnost slanja provjerite gumbom **Pošalji testni e-mail**. Za najpouzdaniju dostavu preporučuje se SMTP plugin.
- Podsjetnici se šalju preko WP Crona. Za točno slanje postavite pravi cron na poslužitelju.
- Ako stranica koristi cache, izuzmite putanju `/wp-json/rzt/v1/`.
- Brisanjem plugina podaci ostaju u bazi. Za potpuno brisanje dodajte u `wp-config.php`:
  `define( 'RZT_DELETE_DATA_ON_UNINSTALL', true );`

## Za developere

- **Akcije:** `rzt_appointment_created( $id, $from_admin )`, `rzt_appointment_status_changed( $id, $new, $old )`, `rzt_customer_cancelled( $id )`
- **REST API:**
  - `GET /wp-json/rzt/v1/services`
  - `GET /days?service=&staff=&persons=&month=`
  - `GET /slots?service=&staff=&persons=&date=`
  - `POST /book`
- **Izgled obrasca:** boje se mijenjaju CSS varijablama na `.rzt-booking`, npr. `--rzt-accent`.

## Licenca

GPL-2.0-or-later. Puni tekst licence nalazi se u datoteci [LICENSE](LICENSE).
