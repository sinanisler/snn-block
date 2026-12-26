<?php
/**
 * Example content for the patterns and the setup: six trades in English and German. The texts are data, not interface
 * strings: they become the customer's own texts. Pictures: assets/photos (CC0, LICENSES.txt).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Patterns_Content {

	/** Set while pages are made: gives the media library's own picture for a photo of ours. */
	public static $import = null;

	public static function photos() {
		$de = self::german();
		return array(
			'bakery-1'      => $de ? 'Hände halten einen geflochtenen Brotlaib' : 'Hands holding a braided loaf of bread',
			'bakery-2'      => $de ? 'Frische Croissants auf einem Blech' : 'Fresh croissants on a tray',
			'bakery-3'      => $de ? 'Brot und Brötchen auf einem bemehlten Tisch' : 'Bread and rolls on a floured table',
			'electrician-1' => $de ? 'Elektriker montiert eine Steckdose' : 'Electrician fitting a wall socket',
			'electrician-2' => $de ? 'Elektriker vor einem Schaltschrank' : 'Electrician in front of a switch cabinet',
			'law-1'         => $de ? 'Ein Schreiben auf einem Klemmbrett mit Stift' : 'A letter on a clipboard with a pen',
			'law-2'         => $de ? 'Eine Reihe Bücher' : 'A row of books',
			'studio-1'      => $de ? 'Schreibtisch mit Notizbüchern, Stiften und Kaffee' : 'Desk with notebooks, pencils and coffee',
			'studio-2'      => $de ? 'Notizbuch mit Skizzen' : 'Notebook with sketches',
			'software-1'    => $de ? 'Laptop auf einem Holztisch neben einer Pflanze' : 'Laptop on a wooden table beside a plant',
			'software-2'    => $de ? 'Skizze einer Website in einem Notizbuch' : 'Sketch of a website in a notebook',
			'business-1'    => $de ? 'Eingang eines hellen Büros' : 'Entrance of a bright office',
			'business-2'    => $de ? 'Besprechungstisch mit gelben Stühlen' : 'Meeting table with yellow chairs',
			'person'        => $de ? 'Platzhalter für ein Porträt' : 'Placeholder for a portrait',
		);
	}

	/** A picture as settings of the image block: array( set, alt ), or null. */
	public static function picture( $picture ) {
		if ( is_numeric( $picture ) && $picture > 0 ) {
			return array( 'set' => array( 'imageId' => (int) $picture ), 'alt' => (string) get_post_meta( (int) $picture, '_wp_attachment_image_alt', true ) );
		}
		if ( isset( self::photos()[ $picture ] ) ) {
			$id = self::$import ? call_user_func( self::$import, $picture ) : 0;
			return array( 'set' => $id ? array( 'imageId' => $id ) : array( 'imageCustomUrl' => SNN_URL . 'includes/features/design-library/assets/photos/' . $picture . '.webp' ), 'alt' => self::photos()[ $picture ] );
		}
		return is_string( $picture ) && preg_match( '#^https?://#', $picture ) ? array( 'set' => array( 'imageCustomUrl' => $picture ), 'alt' => '' ) : null;
	}

	public static function german() {
		return 0 === strpos( get_locale(), 'de' );
	}

	/** Trades: name, business name, opener (title, text, second button), services, story, numbers, pictures, designs. */
	public static function trades() {
		$all = self::german() ? self::trades_de() : self::trades_en();
		$fit = array(
			'bakery'      => array( 'warm', 'elegant', 'plain', 'bold', 'classic', 'poster' ),
			'electrician' => array( 'compact', 'plain', 'classic', 'bold', 'poster', 'warm' ),
			'law'         => array( 'classic', 'plain', 'bold', 'elegant', 'warm', 'poster' ),
			'studio'      => array( 'bold', 'poster', 'modern', 'plain', 'technical', 'elegant' ),
			'software'    => array( 'modern', 'plain', 'technical', 'bold', 'poster', 'classic' ),
			'business'    => array( 'plain', 'classic', 'bold', 'warm', 'elegant', 'modern' ),
		);
		foreach ( $all as $id => $t ) {
			$all[ $id ]['designs']  = $fit[ $id ];
			$all[ $id ]['pictures'] = 'bakery' === $id ? array( 'bakery-1', 'bakery-2', 'bakery-3' ) : array( $id . '-1', $id . '-2' );
		}
		return $all;
	}

	private static function trades_en() {
		return array(
			'bakery'      => array(
				'name'     => 'Bakery or café', 'business' => 'Lindner Bakery',
				'hero'     => array( 'Bread that takes its time', 'Our dough rests for a whole day. You taste it in every slice.' ),
				'services' => array( 'What we bake', array( array( 'Bread and rolls', 'Baked fresh every morning, with flour from the region.' ), array( 'Cakes to order', 'For birthdays, weddings and the office.' ), array( 'Breakfast', 'From seven, with coffee and fresh croissants.' ) ) ),
				'story'    => array( 'Four in the morning is the best time', 'We knead by hand and bake in a stone oven. That is slower, and it is why people come back.' ),
				'numbers'  => array( array( '24 h', 'of rest for our dough' ), array( '12', 'kinds of bread' ), array( '1968', 'the year we opened' ) ),
				'prices'   => array( array( 'Rye bread, 1 kg', '€ 5.80', 'Sourdough, dark crust' ), array( 'Baguette', '€ 2.60', 'With a long rest' ), array( 'Butter croissant', '€ 2.20', 'Fresh from seven' ), array( 'Birthday cake', 'from € 38', 'Order three days before' ) ),
			),
			'electrician' => array(
				'name'     => 'Trade or craft', 'business' => 'Voss Electric',
				'hero'     => array( 'The electrician who calls back', 'Repairs, new wiring and solar power for homes and small businesses.' ),
				'services' => array( 'What we do', array( array( 'Repairs', 'Fault found, explained and fixed, usually in one visit.' ), array( 'New wiring', 'Clean work in old and new buildings.' ), array( 'Solar and charging', 'Planning, installation and registration.' ) ) ),
				'story'    => array( 'One contact from call to invoice', 'You get a fixed price before we start, and a phone number that a person answers.' ),
				'numbers'  => array( array( '2 h', 'usual time until we call back' ), array( '9', 'people in our team' ), array( '1', 'fixed price before we start' ) ),
				'prices'   => array( array( 'First visit', '€ 65', 'With a written offer' ), array( 'Working hour', '€ 72', 'Without VAT' ), array( 'Safety check', 'from € 180', 'With a report' ), array( 'Charging point', 'from € 1,250', 'With installation' ) ),
			),
			'law'         => array(
				'name'     => 'Law, tax or consulting', 'business' => 'Hartmann Law',
				'hero'     => array( 'Clear advice when it matters', 'Employment, tenancy and family law, with every step explained in plain words.' ),
				'services' => array( 'Our fields of law', array( array( 'Employment law', 'Dismissal, contracts and references.' ), array( 'Tenancy law', 'For tenants and for landlords.' ), array( 'Family law', 'Separation, custody and support.' ) ) ),
				'story'    => array( 'You always know where you stand', 'After the first talk you know your chances, the next steps and what it will cost.' ),
				'numbers'  => array( array( '3', 'lawyers' ), array( '20 min', 'first talk by phone' ), array( '2', 'languages' ) ),
				'prices'   => array( array( 'First talk', '€ 90', '20 minutes by phone' ), array( 'Contract check', 'from € 240', 'With a written summary' ), array( 'Letter to the other side', 'from € 320', '' ), array( 'Representation in court', 'by law', 'We tell you the amount before' ) ),
			),
			'studio'      => array(
				'name'     => 'Design or creative work', 'business' => 'Studio Nord',
				'hero'     => array( 'We make brands easy to recognise', 'Identity, packaging and websites for companies that have something to say.' ),
				'services' => array( 'What we make', array( array( 'Identity', 'Name, logo and the rules around them.' ), array( 'Packaging', 'From the first sketch to the print file.' ), array( 'Websites', 'Designed and built by the same people.' ) ) ),
				'story'    => array( 'Small team, no layers', 'You talk to the people who do the work. That keeps projects short and results sharp.' ),
				'numbers'  => array( array( '60', 'projects' ), array( '5', 'designers' ), array( '11', 'years' ) ),
				'prices'   => array( array( 'Workshop', '€ 1,800', 'One day, with a summary' ), array( 'Identity', 'from € 6,500', '' ), array( 'Website', 'from € 9,000', '' ), array( 'Care for your brand', '€ 600 a month', '' ) ),
			),
			'software'    => array(
				'name'     => 'Software or app', 'business' => 'Tallyroom',
				'hero'     => array( 'Close the month in one morning', 'Collects receipts, checks them and prepares everything for your tax adviser.' ),
				'services' => array( 'How it helps', array( array( 'Collect', 'Receipts by email, app or upload.' ), array( 'Check', 'Missing papers are found for you.' ), array( 'Hand over', 'One export that your adviser can read.' ) ) ),
				'story'    => array( 'Made with bookkeepers', 'We sat beside bookkeepers for a year. Every screen comes from that time.' ),
				'numbers'  => array( array( '4 h', 'saved each month' ), array( '2 min', 'to set up' ), array( '0', 'paper folders' ) ),
				'prices'   => array( array( 'Starter', '€ 9 a month', 'One person' ), array( 'Team', '€ 29 a month', 'Up to ten people' ), array( 'Company', 'on request', '' ) ),
			),
			'business'    => array(
				'name'     => 'Another business', 'business' => 'Your business',
				'hero'     => array( 'Say in one sentence what you do', 'Then explain in a second sentence who it is for and what gets better.' ),
				'services' => array( 'What we offer', array( array( 'First service', 'What it is and who needs it.' ), array( 'Second service', 'What it is and who needs it.' ), array( 'Third service', 'What it is and who needs it.' ) ) ),
				'story'    => array( 'Why people come to us', 'Tell how it began, or what you do differently. Two or three sentences are enough.' ),
				'numbers'  => array( array( '10', 'years of experience' ), array( '4', 'people in our team' ), array( '24 h', 'until you get an answer' ) ),
				'prices'   => array( array( 'First service', '€ 100', 'What is included' ), array( 'Second service', '€ 200', 'What is included' ), array( 'Third service', 'on request', '' ) ),
			),
		);
	}

	private static function trades_de() {
		return array(
			'bakery'      => array(
				'name'     => 'Bäckerei oder Café', 'business' => 'Bäckerei Lindner',
				'hero'     => array( 'Brot, das sich Zeit nimmt', 'Unser Teig ruht einen ganzen Tag. Das schmecken Sie in jeder Scheibe.' ),
				'services' => array( 'Was wir backen', array( array( 'Brot und Brötchen', 'Jeden Morgen frisch, mit Mehl aus der Region.' ), array( 'Kuchen auf Bestellung', 'Für Geburtstage, Hochzeiten und das Büro.' ), array( 'Frühstück', 'Ab sieben Uhr, mit Kaffee und frischen Croissants.' ) ) ),
				'story'    => array( 'Vier Uhr morgens ist die beste Zeit', 'Wir kneten von Hand und backen im Steinofen. Das dauert länger, und genau deshalb kommen die Leute wieder.' ),
				'numbers'  => array( array( '24 h', 'ruht unser Teig' ), array( '12', 'Brotsorten' ), array( '1968', 'haben wir eröffnet' ) ),
				'prices'   => array( array( 'Roggenbrot, 1 kg', '5,80 €', 'Sauerteig, dunkle Kruste' ), array( 'Baguette', '2,60 €', 'Mit langer Ruhezeit' ), array( 'Buttercroissant', '2,20 €', 'Frisch ab sieben Uhr' ), array( 'Geburtstagstorte', 'ab 38 €', 'Bitte drei Tage vorher bestellen' ) ),
			),
			'electrician' => array(
				'name'     => 'Handwerk', 'business' => 'Elektro Voss',
				'hero'     => array( 'Der Elektriker, der zurückruft', 'Reparaturen, neue Leitungen und Solarstrom für Häuser und kleine Betriebe.' ),
				'services' => array( 'Was wir machen', array( array( 'Reparaturen', 'Fehler gefunden, erklärt und behoben, meist bei einem Termin.' ), array( 'Neue Leitungen', 'Saubere Arbeit in Altbau und Neubau.' ), array( 'Solar und Ladestation', 'Planung, Einbau und Anmeldung.' ) ) ),
				'story'    => array( 'Ein Ansprechpartner vom Anruf bis zur Rechnung', 'Sie bekommen vor dem Start einen festen Preis und eine Nummer, unter der ein Mensch abhebt.' ),
				'numbers'  => array( array( '2 h', 'bis zum Rückruf, meistens' ), array( '9', 'Leute im Team' ), array( '1', 'fester Preis vor dem Start' ) ),
				'prices'   => array( array( 'Erster Termin', '65 €', 'Mit schriftlichem Angebot' ), array( 'Arbeitsstunde', '72 €', 'Ohne MwSt.' ), array( 'Sicherheitsprüfung', 'ab 180 €', 'Mit Protokoll' ), array( 'Ladestation', 'ab 1.250 €', 'Mit Einbau' ) ),
			),
			'law'         => array(
				'name'     => 'Kanzlei oder Beratung', 'business' => 'Kanzlei Hartmann',
				'hero'     => array( 'Klarer Rat, wenn es darauf ankommt', 'Arbeitsrecht, Mietrecht und Familienrecht. Jeder Schritt in verständlichen Worten.' ),
				'services' => array( 'Unsere Rechtsgebiete', array( array( 'Arbeitsrecht', 'Kündigung, Verträge und Zeugnisse.' ), array( 'Mietrecht', 'Für Mieter und Vermieter.' ), array( 'Familienrecht', 'Trennung, Sorgerecht und Unterhalt.' ) ) ),
				'story'    => array( 'Sie wissen immer, woran Sie sind', 'Nach dem ersten Gespräch kennen Sie Ihre Chancen, die nächsten Schritte und die Kosten.' ),
				'numbers'  => array( array( '3', 'Anwältinnen und Anwälte' ), array( '20 min', 'erstes Gespräch am Telefon' ), array( '2', 'Sprachen' ) ),
				'prices'   => array( array( 'Erstes Gespräch', '90 €', '20 Minuten am Telefon' ), array( 'Vertragsprüfung', 'ab 240 €', 'Mit schriftlicher Zusammenfassung' ), array( 'Schreiben an die Gegenseite', 'ab 320 €', '' ), array( 'Vertretung vor Gericht', 'nach Gesetz', 'Den Betrag nennen wir vorher' ) ),
			),
			'studio'      => array(
				'name'     => 'Design oder Kreatives', 'business' => 'Studio Nord',
				'hero'     => array( 'Wir machen Marken unverwechselbar', 'Erscheinungsbild, Verpackung und Websites für Firmen, die etwas zu sagen haben.' ),
				'services' => array( 'Was wir gestalten', array( array( 'Erscheinungsbild', 'Name, Logo und die Regeln dazu.' ), array( 'Verpackung', 'Von der ersten Skizze bis zur Druckdatei.' ), array( 'Websites', 'Gestaltet und gebaut von denselben Leuten.' ) ) ),
				'story'    => array( 'Kleines Team, kurze Wege', 'Sie sprechen mit denen, die die Arbeit machen. Das hält Projekte kurz und Ergebnisse klar.' ),
				'numbers'  => array( array( '60', 'Projekte' ), array( '5', 'Leute im Team' ), array( '11', 'Jahre' ) ),
				'prices'   => array( array( 'Workshop', '1.800 €', 'Ein Tag, mit Zusammenfassung' ), array( 'Erscheinungsbild', 'ab 6.500 €', '' ), array( 'Website', 'ab 9.000 €', '' ), array( 'Laufende Betreuung', '600 € im Monat', '' ) ),
			),
			'software'    => array(
				'name'     => 'Software oder App', 'business' => 'Tallyroom',
				'hero'     => array( 'Der Monatsabschluss an einem Vormittag', 'Sammelt Belege, prüft sie und bereitet alles für Ihre Steuerberatung vor.' ),
				'services' => array( 'So hilft es', array( array( 'Sammeln', 'Belege per E-Mail, App oder Upload.' ), array( 'Prüfen', 'Fehlende Belege werden gefunden.' ), array( 'Übergeben', 'Ein Export, den Ihre Steuerberatung lesen kann.' ) ) ),
				'story'    => array( 'Mit der Buchhaltung entwickelt', 'Wir saßen ein Jahr lang neben Menschen aus der Buchhaltung. Daraus ist jede Ansicht entstanden.' ),
				'numbers'  => array( array( '4 h', 'im Monat gespart' ), array( '2 min', 'zum Einrichten' ), array( '0', 'Papierordner' ) ),
				'prices'   => array( array( 'Start', '9 € im Monat', 'Eine Person' ), array( 'Team', '29 € im Monat', 'Bis zehn Personen' ), array( 'Firma', 'auf Anfrage', '' ) ),
			),
			'business'    => array(
				'name'     => 'Anderes Geschäft', 'business' => 'Ihr Unternehmen',
				'hero'     => array( 'Sagen Sie in einem Satz, was Sie tun', 'Erklären Sie im zweiten Satz, für wen es ist und was dadurch besser wird.' ),
				'services' => array( 'Unser Angebot', array( array( 'Erste Leistung', 'Was es ist und wer es braucht.' ), array( 'Zweite Leistung', 'Was es ist und wer es braucht.' ), array( 'Dritte Leistung', 'Was es ist und wer es braucht.' ) ) ),
				'story'    => array( 'Warum die Leute zu uns kommen', 'Erzählen Sie, wie es begann oder was Sie anders machen. Zwei oder drei Sätze genügen.' ),
				'numbers'  => array( array( '10', 'Jahre Erfahrung' ), array( '4', 'Leute im Team' ), array( '24 h', 'bis zur Antwort' ) ),
				'prices'   => array( array( 'Erste Leistung', '100 €', 'Was enthalten ist' ), array( 'Zweite Leistung', '200 €', 'Was enthalten ist' ), array( 'Dritte Leistung', 'auf Anfrage', '' ) ),
			),
		);
	}

	/** Texts that every trade shares. */
	public static function common() {
		return self::german() ? array(
			'goals'  => array( 'enquiries' => 'Anfrage senden', 'sell' => 'Zum Angebot', 'bookings' => 'Termin vereinbaren', 'publish' => 'Zum Blog', 'work' => 'Projekte ansehen' ),
			'more'   => 'Mehr über uns',
			'quote'  => array( 'Hier steht ein Satz von einem Kunden. Kurz und echt wirkt am besten.', 'Name, Ort' ),
			'cta'    => array( 'Sprechen wir darüber', 'Sagen Sie uns, was Sie brauchen. Wir antworten innerhalb eines Werktags.' ),
			'steps'  => array( 'So läuft es ab', array( array( 'Melden', 'Rufen Sie an oder schreiben Sie uns.' ), array( 'Besprechen', 'Wir klären, was Sie brauchen und was es kostet.' ), array( 'Erledigen', 'Wir machen die Arbeit und halten Sie auf dem Laufenden.' ) ) ),
			'faq'    => array( 'Fragen und Antworten', array( array( 'Wie schnell bekomme ich eine Antwort?', 'Meist am selben Tag, spätestens am nächsten Werktag.' ), array( 'Was kostet das erste Gespräch?', 'Schreiben Sie hier, ob es kostenlos ist oder was es kostet.' ), array( 'Wo arbeiten Sie?', 'Nennen Sie hier Ihren Ort und die Umgebung.' ), array( 'Wie kann ich bezahlen?', 'Nennen Sie hier die Zahlungsarten.' ) ) ),
			'team'   => array( 'Unser Team', 'Diese Leute treffen Sie bei uns.', array( array( 'Vorname Name', 'Leitung', 'person' ), array( 'Vorname Name', 'Beratung', 'person' ), array( 'Vorname Name', 'Organisation', 'person' ) ) ),
			'plans'  => array( 'Preise', array( array( 'Klein', '100 €', array( 'Erster Punkt', 'Zweiter Punkt' ) ), array( 'Mittel', '200 €', array( 'Alles aus Klein', 'Dritter Punkt', 'Vierter Punkt' ) ), array( 'Groß', '300 €', array( 'Alles aus Mittel', 'Fünfter Punkt' ) ) ) ),
			'labels' => array( 'phone' => 'Telefon', 'email' => 'E-Mail', 'address' => 'Adresse', 'hours' => 'Öffnungszeiten' ),
			'sample' => array( 'phone' => '040 123456', 'email' => 'hallo@example.com', 'address' => 'Hauptstraße 12, 20095 Hamburg', 'hours' => 'Mo bis Fr, 8 bis 17 Uhr' ),
			'pages'  => array( 'about' => array( 'Über uns', 'ueber-uns' ), 'services' => array( 'Leistungen', 'leistungen' ), 'work' => array( 'Projekte', 'projekte' ), 'prices' => array( 'Preise', 'preise' ), 'team' => array( 'Team', 'team' ), 'faq' => array( 'Fragen', 'fragen' ), 'blog' => array( 'Blog', 'blog' ), 'contact' => array( 'Kontakt', 'kontakt' ), 'imprint' => array( 'Impressum', 'impressum' ), 'privacy' => array( 'Datenschutz', 'datenschutz' ), 'home' => array( 'Startseite', 'startseite' ) ),
			'intros' => array( 'about' => 'Wer wir sind und wie wir arbeiten.', 'services' => 'Was wir für Sie tun können.', 'work' => 'Eine Auswahl unserer Arbeiten.', 'prices' => 'Alle Preise auf einen Blick.', 'team' => '', 'faq' => 'Was die Leute am häufigsten wissen möchten.', 'contact' => 'So erreichen Sie uns.' ),
			'imprint' => array( 'Angaben gemäß § 5 DDG', 'Kontakt', 'Vertreten durch', 'Bitte Name der verantwortlichen Person eintragen.', 'Umsatzsteuer-ID', 'Bitte eintragen, falls vorhanden.' ),
			'privacy' => array( 'Diese Seite braucht Ihren eigenen Text. Sie bleibt ein Entwurf, bis Sie sie veröffentlichen.', array( array( 'Verantwortlicher', 'Bitte Name und Anschrift eintragen.' ), array( 'Welche Daten wir verarbeiten', 'Bitte ergänzen.' ), array( 'Ihre Rechte', 'Bitte ergänzen.' ) ) ),
		) : array(
			'goals'  => array( 'enquiries' => 'Send an enquiry', 'sell' => 'See what we offer', 'bookings' => 'Book a date', 'publish' => 'Read the blog', 'work' => 'See our work' ),
			'more'   => 'More about us',
			'quote'  => array( 'A sentence from a customer goes here. Short and real works best.', 'Name, town' ),
			'cta'    => array( 'Let’s talk about it', 'Tell us what you need. We answer within one working day.' ),
			'steps'  => array( 'How it works', array( array( 'Get in touch', 'Call us or write a message.' ), array( 'Talk it over', 'We find out what you need and what it costs.' ), array( 'Done', 'We do the work and keep you informed.' ) ) ),
			'faq'    => array( 'Questions and answers', array( array( 'How soon do I get an answer?', 'Mostly on the same day, at the latest on the next working day.' ), array( 'What does the first talk cost?', 'Say here if it is free, or what it costs.' ), array( 'Where do you work?', 'Name your town and the area around it.' ), array( 'How can I pay?', 'Name the ways to pay here.' ) ) ),
			'team'   => array( 'Our team', 'These are the people you meet here.', array( array( 'First and last name', 'Management', 'person' ), array( 'First and last name', 'Advice', 'person' ), array( 'First and last name', 'Office', 'person' ) ) ),
			'plans'  => array( 'Prices', array( array( 'Small', '€ 100', array( 'First point', 'Second point' ) ), array( 'Medium', '€ 200', array( 'Everything in Small', 'Third point', 'Fourth point' ) ), array( 'Large', '€ 300', array( 'Everything in Medium', 'Fifth point' ) ) ) ),
			'labels' => array( 'phone' => 'Phone', 'email' => 'Email', 'address' => 'Address', 'hours' => 'Opening hours' ),
			'sample' => array( 'phone' => '020 123456', 'email' => 'hello@example.com', 'address' => '12 Main Street, Hamburg', 'hours' => 'Mon to Fri, 8 am to 5 pm' ),
			'pages'  => array( 'about' => array( 'About us', 'about-us' ), 'services' => array( 'Services', 'services' ), 'work' => array( 'Projects', 'projects' ), 'prices' => array( 'Prices', 'prices' ), 'team' => array( 'Team', 'team' ), 'faq' => array( 'Questions', 'questions' ), 'blog' => array( 'Blog', 'blog' ), 'contact' => array( 'Contact', 'contact' ), 'imprint' => array( 'Imprint', 'imprint' ), 'privacy' => array( 'Privacy', 'privacy' ), 'home' => array( 'Home', 'home' ) ),
			'intros' => array( 'about' => 'Who we are and how we work.', 'services' => 'What we can do for you.', 'work' => 'A selection of our work.', 'prices' => 'All prices at a glance.', 'team' => '', 'faq' => 'What people ask most often.', 'contact' => 'How to reach us.' ),
			'imprint' => array( 'Information about the provider', 'Contact', 'Represented by', 'Please add the name of the responsible person.', 'VAT ID', 'Please add it if you have one.' ),
			'privacy' => array( 'This page needs your own text. It stays a draft until you publish it.', array( array( 'Who is responsible', 'Please add name and address.' ), array( 'Which data we use', 'Please add.' ), array( 'Your rights', 'Please add.' ) ) ),
		);
	}

	/** Content for one kind of section. $x: buttons, contact and menu entries of the website; examples when missing. */
	public static function section( $kind, $trade, array $x = array() ) {
		$t   = self::trades()[ $trade ] ?? self::trades()['business'];
		$k   = self::common();
		$go  = $x['go'] ?? array( $k['goals']['enquiries'], '#' );
		$pic = fn( $n ) => $t['pictures'][ $n % count( $t['pictures'] ) ];
		$two = array_values( array_filter( array( $go, $x['more'] ?? array( $k['more'], '#' ) ) ) );
		$contact = $x['contact'] ?? self::contact( array() );
		switch ( $kind ) {
			case 'hero':
				return array( 'title' => $t['hero'][0], 'text' => $t['hero'][1], 'buttons' => $two, 'picture' => $pic( 0 ) );
			case 'services':
				return array( 'title' => $t['services'][0], 'items' => $t['services'][1] );
			case 'story':
				return array( 'title' => $t['story'][0], 'text' => $t['story'][1], 'picture' => $pic( 1 ) );
			case 'numbers':
				return array( 'items' => $t['numbers'] );
			case 'steps':
			case 'faq':
				return array( 'title' => $k[ $kind ][0], 'items' => $k[ $kind ][1] );
			case 'quote':
				return array( 'title' => $k['quote'][0], 'text' => $k['quote'][1] );
			case 'team':
				return array( 'title' => $k['team'][0], 'text' => $k['team'][1], 'items' => $k['team'][2] );
			case 'pricing':
				return array( 'title' => $k['plans'][0], 'items' => array_map( fn( $i ) => array_merge( $i, array( $go ) ), $k['plans'][1] ) );
			case 'prices':
				return array( 'title' => $k['plans'][0], 'items' => $t['prices'] );
			case 'gallery':
				return array( 'items' => array_map( fn( $p ) => array( $p ), $t['pictures'] ) );
			case 'contact':
				return array( 'title' => $k['pages']['contact'][0], 'items' => $contact, 'picture' => $pic( 1 ) );
			case 'cta':
				return array( 'title' => $k['cta'][0], 'text' => $k['cta'][1], 'buttons' => array_filter( array( $go ) ) );
			case 'title':
				return array( 'title' => $t['services'][0], 'text' => $k['intros']['services'] );
			case 'plain':
				return array( 'title' => $k['faq'][0], 'items' => $k['faq'][1] );
			case 'header':
			case 'footer':
				$menu = $x['menu'] ?? array_map( fn( $p ) => array( $k['pages'][ $p ][0], '#' ), array( 'about', 'services', 'contact' ) );
				return array( 'items' => 'footer' === $kind ? array_merge( $menu, $x['legal'] ?? array() ) : $menu, 'contact' => $contact );
		}
		return array();
	}

	public static function example( $kind ) {
		return self::section( $kind, 'business' );
	}

	/** Ways to reach the business: label, text, address of the link. Examples only when nothing at all is known. */
	public static function contact( array $details, $examples = true ) {
		$k    = self::common();
		$some = array_filter( $details );
		$out  = array();
		foreach ( array( 'phone', 'email', 'address', 'hours' ) as $key ) {
			$text = $some[ $key ] ?? ( $examples && ! $some ? $k['sample'][ $key ] : '' );
			if ( '' !== $text ) {
				$out[] = array( $k['labels'][ $key ], $text, 'phone' === $key ? 'tel:' . preg_replace( '/[^0-9+]/', '', $text ) : ( 'email' === $key ? 'mailto:' . $text : '' ) );
			}
		}
		return $out;
	}
}
