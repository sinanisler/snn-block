<?php
/**
 * SNN Mail. Run: SNN_WP_LOAD=/path/to/wp-load.php php mail-test.php
 * Starts mail servers of its own (smtp-sink.php) and answers for the APIs itself: nothing leaves the machine.
 * It empties the mail log, so run it on a test site only. Settings are put back at the end.
 */

$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require getenv( 'SNN_WP_LOAD' );

$pass = 0;
$fail = 0;
$ok   = function ( $label, $cond, $show = null ) use ( &$pass, &$fail ) {
	$cond ? ++$pass : ++$fail;
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . ( $cond || null === $show ? '' : ' => ' . wp_json_encode( $show, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) ) . "\n";
};
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );

$keep = array();
foreach ( array( 'snn_mail', 'custom_smtp_settings', 'snn_mail_logging_enabled', 'snn_mail_log_size_limit', 'snn_mail_alert', 'snn_mail_customizer_settings' ) as $o ) {
	$keep[ $o ] = get_option( $o, null );
}
$file  = tempnam( sys_get_temp_dir(), 'snnmail' );
$procs = array();
$ports = array( 'ok' => 2601, 'nologin' => 2602, 'plain' => 2603, 'tls' => 2604, 'badlogin' => 2605, 'busy' => 2606, 'refuse' => 2607, 'partly' => 2608 );
foreach ( $ports as $mode => $port ) {
	$procs[] = proc_open( array( PHP_BINARY, __DIR__ . '/smtp-sink.php', (string) $port, $file, $mode ), array( array( 'file', '/dev/null', 'r' ), array( 'file', '/dev/null', 'w' ), array( 'file', '/dev/null', 'w' ) ), $pipes );
}
register_shutdown_function( function () use ( &$keep, &$procs, &$pass, &$fail, $file ) {
	foreach ( $procs as $p ) {
		proc_terminate( $p );
	}
	@unlink( $file );
	SNN_Mail_Log::clear();
	SNN_Mail_Send::forget_faults();
	foreach ( $keep as $o => $v ) {
		null === $v ? delete_option( $o ) : update_option( $o, $v );
	}
	echo "\n$pass passed, $fail failed\n";
} );
sleep( 2 );

/* Help */

$mails = function () use ( $file ) {
	clearstatcache();
	return array_values( array_map( fn( $l ) => json_decode( $l, true ), array_filter( explode( "\n", (string) file_get_contents( $file ) ) ) ) );
};
$last  = function () use ( $mails ) {
	$all = $mails();
	return end( $all ) ?: array( 'data' => '', 'to' => array() );
};
$head  = fn( $mail, $name ) => preg_match( "/^$name: (.*(?:\r?\n[ \t].*)*)/mi", $mail['data'] ?? '', $m ) ? trim( iconv_mime_decode( $m[1], 2, 'UTF-8' ) ) : '';
$smtp  = fn( $mode, $more = array(), $fields = array() ) => $more + array( 'provider' => 'smtp', 'from_email' => 'info@site.test', 'from_name' => '', 'force_email' => true, 'force_name' => false, 'reply_to' => '', 'f' => $fields + array( 'host' => '127.0.0.1', 'port' => (string) ( $ports[ $mode ] ?? 2699 ), 'enc' => 'auto', 'user' => 'info@site.test', 'pass' => 'geheim' ) );
$set   = function ( $in ) use ( $ok ) {
	$r = SNN_Mail_Settings::save( $in + array( 'enabled' => true, 'retry' => true, 'backup' => array( 'provider' => '' ) ) );
	if ( is_wp_error( $r ) ) {
		$ok( 'settings can be saved', false, $r->get_error_message() );
	}
	return $r;
};
$rows  = function () {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', SNN_Mail_Log::table() ), ARRAY_A );
};
$events = array();
add_action( 'wp_mail_succeeded', function () use ( &$events ) {
	$events[] = 'ok';
} );
add_action( 'wp_mail_failed', function ( $e ) use ( &$events ) {
	$events[] = 'failed: ' . $e->get_error_message();
} );
$http  = array();
$reply = array( 200, '{}' );
add_filter( 'pre_http_request', function ( $x, $args, $url ) use ( &$http, &$reply ) {
	$http[] = array( 'url' => $url, 'headers' => array_change_key_case( (array) $args['headers'] ), 'body' => $args['body'] );
	$r      = is_callable( $reply ) ? $reply( $url, $args, count( $http ) ) : $reply;
	return is_wp_error( $r ) ? $r : array( 'response' => array( 'code' => $r[0], 'message' => '' ), 'body' => $r[1], 'headers' => array(), 'cookies' => array(), 'filename' => null );
}, 10, 3 );

/* 1. The older settings */

delete_option( 'snn_mail_customizer_settings' );
delete_option( 'snn_mail' );
delete_option( 'snn_mail_logging_enabled' );
update_option( 'snn_mail_log_size_limit', 250 );
$old = array( 'enable_smtp' => true, 'smtp_host' => '127.0.0.1', 'smtp_encryption' => 'none', 'smtp_port' => 2601, 'smtp_username' => 'info@site.test', 'smtp_password' => "Pa%41ss<w0rd>x  y\"'\\", 'smtp_use_custom_from' => false, 'smtp_from_email' => '' );
update_option( 'custom_smtp_settings', $old );
SNN_Mail_Settings::flush();
$s = SNN_Mail_Settings::get();
$c = SNN_Mail_Settings::connection( 'main' );
$ok( 'older settings: provider, server and port', 'smtp' === $c['provider'] && '127.0.0.1' === $c['f']['host'] && '2601' === $c['f']['port'], $c );
$ok( 'older settings: None becomes Automatic, as it worked', 'auto' === $c['f']['enc'] );
$ok( 'older settings: the password is the same', $old['smtp_password'] === $c['f']['pass'], $c['f']['pass'] );
$ok( 'older settings: the user name becomes the sender', 'info@site.test' === $c['from_email'] && $c['force_email'] );
$ok( 'older settings: the log size stays, the log is on', 250 === $s['keep'] && true === $s['log'], $s );
$ok( 'older settings are removed after the move', false === get_option( 'custom_smtp_settings' ) && false === get_option( 'snn_mail_log_size_limit' ) );
$ok( 'the password is not readable in the database', ! str_contains( serialize( get_option( 'snn_mail' ) ), 'w0rd' ) );
$ok( 'a mail goes out with the moved settings', wp_mail( 'a@example.test', 'Moved', 'x' ) && $old['smtp_password'] === $last()['pass'], $last() );
foreach ( array( array( array( 'smtp_encryption' => 'ssl', 'smtp_port' => 465 ), 'ssl' ), array( array( 'smtp_encryption' => 'tls', 'smtp_port' => 2525 ), 'tls' ) ) as $case ) {
	delete_option( 'snn_mail' );
	update_option( 'custom_smtp_settings', $case[0] + array( 'enable_smtp' => false, 'smtp_username' => 'emailit', 'smtp_use_custom_from' => true, 'smtp_from_email' => 'shop@site.test' ) + $old );
	SNN_Mail_Settings::flush();
	$c = SNN_Mail_Settings::get( 'main' );
	$ok( "older settings with $case[1] and port {$case[0]['smtp_port']}, off, own sender", $case[1] === $c['f']['enc'] && (string) $case[0]['smtp_port'] === $c['f']['port'] && 'shop@site.test' === $c['from_email'] && ! SNN_Mail_Settings::get( 'enabled' ), $c );
}
delete_option( 'snn_mail' );
update_option( 'snn_mail_logging_enabled', '0' );
SNN_Mail_Settings::flush();
$ok( 'a log that was switched off stays off', false === SNN_Mail_Settings::get( 'log' ) );
delete_option( 'snn_mail' );
delete_option( 'snn_mail_logging_enabled' );
SNN_Mail_Settings::flush();
$s = SNN_Mail_Settings::get();
$ok( 'new site: log on, last 100 mails, retry on, no provider', true === $s['log'] && 100 === $s['keep'] && true === $s['retry'] && false === $s['enabled'] );

/* The older log */

SNN_Mail_Log::clear();
register_post_type( 'snn_mail_logs', array( 'public' => false ) );
$id = wp_insert_post( array( 'post_type' => 'snn_mail_logs', 'post_status' => 'private', 'post_title' => 'x' ) );
foreach ( array( 'from' => 'Old <old@site.test>', 'to' => 'b@example.test', 'subject' => 'From the older log', 'message' => '<b>Hi</b>' ) as $k => $v ) {
	update_post_meta( $id, $k, $v );
}
delete_option( 'snn_mail_log_version' );
SNN_Mail_Log::install();
$r = $rows();
$ok( 'mails of the older log are kept, without a result', 1 === count( $r ) && 'From the older log' === $r[0]['subject'] && 'unknown' === $r[0]['status'] && null === get_post( $id ), $r );

/* 2. Encryption */

$ok( 'encryption: there and back', 'äöü "x"' === SNN_Mail_Crypt::open( SNN_Mail_Crypt::close( 'äöü "x"' ) ) );
$ok( 'encryption: never the same twice', SNN_Mail_Crypt::close( 'a' ) !== SNN_Mail_Crypt::close( 'a' ) );
$ok( 'encryption: broken text is not readable, no error', null === SNN_Mail_Crypt::open( 'snn1:' . base64_encode( str_repeat( 'x', 60 ) ) ) && null === SNN_Mail_Crypt::open( 'snn1:%%' ) && null === SNN_Mail_Crypt::open( 'plain' ) );

/* 3. Saving */

$set( array( 'main' => $smtp( 'ok', array(), array( 'pass' => " Pa%41ss<w0rd>x  y'\"\\ " ) ) ) );
$c = SNN_Mail_Settings::connection( 'main' );
$ok( 'a password with %, <>, quotes and spaces is kept', " Pa%41ss<w0rd>x  y'\"\\ " === $c['f']['pass'], $c['f']['pass'] );
$ok( 'any port is kept', '2601' === $c['f']['port'] );
$safe = wp_json_encode( SNN_Mail_Settings::safe() );
$ok( 'the browser never gets the password', ! str_contains( $safe, 'w0rd' ) && ! str_contains( $safe, 'snn1:' ), $safe );
$set( array( 'main' => $smtp( 'ok', array( 'from_name' => 'New' ), array( 'pass' => '' ) ) ) );
$ok( 'an empty password keeps the saved one', " Pa%41ss<w0rd>x  y'\"\\ " === SNN_Mail_Settings::connection( 'main' )['f']['pass'] );
$bad = fn( $in ) => is_wp_error( $r = SNN_Mail_Settings::save( $in ) ) ? $r->get_error_message() : 'saved';
$ok( 'wrong sender is refused', str_contains( $bad( array( 'main' => $smtp( 'ok', array( 'from_email' => 'nope' ) ) ) ), 'nope' ) );
$ok( 'missing sender is refused', 'saved' !== $bad( array( 'main' => $smtp( 'ok', array( 'from_email' => '' ) ) ) ) );
$ok( 'wrong port is refused', 'saved' !== $bad( array( 'main' => $smtp( 'ok', array(), array( 'port' => '99999' ) ) ) ) );
$ok( 'wrong server name is refused', 'saved' !== $bad( array( 'main' => $smtp( 'ok', array(), array( 'host' => 'mail example;rm' ) ) ) ) );
$ok( 'https:// in the server name is taken off', 'saved' === $bad( array( 'main' => $smtp( 'ok', array(), array( 'host' => 'https://Mail.Example.com/' ) ) ) ) && 'mail.example.com' === SNN_Mail_Settings::connection( 'main' )['f']['host'] );
$ok( 'a missing API key is refused', 'saved' !== $bad( array( 'main' => array( 'provider' => 'brevo', 'from_email' => 'a@site.test', 'f' => array() ) ) ) );
$ok( 'on without a provider is refused', 'saved' !== $bad( array( 'enabled' => true, 'main' => array( 'provider' => '' ) ) ) );
$ok( 'an unknown region becomes the usual one', 'saved' === $bad( array( 'main' => array( 'provider' => 'ses', 'from_email' => 'a@site.test', 'f' => array( 'access' => 'A', 'secret' => 'B', 'region' => 'evil.example' ) ) ) ) && 'eu-central-1' === SNN_Mail_Settings::connection( 'main' )['f']['region'] );
$ok( 'webhook: only https', 'saved' !== $bad( array( 'webhook' => 'http://x.test' ) ) && 'saved' !== $bad( array( 'webhook' => 'nope' ) ) );
$ok( 'another provider does not take over the old key', 'saved' !== $bad( array( 'main' => array( 'provider' => 'sendgrid', 'from_email' => 'a@site.test', 'f' => array() ) ) ) );

/* 4. SMTP */

SNN_Mail_Log::clear();
$set( array( 'main' => $smtp( 'ok' ) ) );
$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
$ok( 'plain mail', wp_mail( 'a@example.test', 'Größe ✓', 'Hallo' ) && array( 'a@example.test' ) === $last()['to'] && 'Größe ✓' === $head( $last(), 'Subject' ), $last() );
$ok( 'sender: our address, the name of the site without &amp;', $name . ' <info@site.test>' === str_replace( '"', '', $head( $last(), 'From' ) ), $head( $last(), 'From' ) );
wp_mail( 'a@example.test', 'S', 'x', array( 'From: Shop Orders <orders@site.test>', 'Reply-To: Kunde <k@example.test>', 'Cc: c@example.test', 'Bcc: hidden@example.test', 'X-Own: 1' ) );
$m = $last();
$ok( 'the name a form or shop sets is kept', 'Shop Orders <info@site.test>' === $head( $m, 'From' ), $head( $m, 'From' ) );
$ok( 'reply address, copy and own header', 'Kunde <k@example.test>' === $head( $m, 'Reply-To' ) && 'c@example.test' === $head( $m, 'Cc' ) && '1' === $head( $m, 'X-Own' ), $m );
$ok( 'the hidden copy goes out and is not named', in_array( 'hidden@example.test', $m['to'], true ) && ! str_contains( $m['data'], 'hidden@' ) );
$set( array( 'main' => $smtp( 'ok', array( 'force_email' => false, 'force_name' => true, 'from_name' => 'Müller & Co', 'reply_to' => 'office@site.test' ) ) ) );
wp_mail( 'a@example.test', 'S', 'x', 'From: Shop <orders@site.test>' );
$ok( 'sender not forced, name forced', 'Müller & Co <orders@site.test>' === $head( $last(), 'From' ), $head( $last(), 'From' ) );
$ok( 'own reply address when the mail has none', 'office@site.test' === $head( $last(), 'Reply-To' ) );
wp_mail( 'a@example.test', 'S', 'x', 'Reply-To: k@example.test' );
$ok( 'the reply address of the mail wins', 'k@example.test' === $head( $last(), 'Reply-To' ) );
$ok( 'without a sender of its own the mail gets our address', str_contains( $head( $last(), 'From' ), 'info@site.test' ), $head( $last(), 'From' ) );
$tmp = sys_get_temp_dir() . '/snn-rechnung.txt';
file_put_contents( $tmp, 'Inhalt der Datei' );
wp_mail( array( 'a@example.test', 'b@example.test' ), 'Datei', '<b>x</b>', 'Content-Type: text/html', array( 'Rechnung Müller.txt' => $tmp ) );
$ok( 'attachment and two recipients', 2 === count( $last()['to'] ) && str_contains( $last()['data'], base64_encode( 'Inhalt der Datei' ) ) );
$set( array( 'main' => $smtp( 'nologin', array(), array( 'user' => '', 'pass' => '' ) + array() ) + array( 'clear' => true ) ) );
$ok( 'server without a login', wp_mail( 'a@example.test', 'No login', 'x' ) && null === $last()['user'] && $ports['nologin'] === $last()['port'], $events );
$set( array( 'main' => $smtp( 'plain' ) ) );
$ok( 'server that knows only PLAIN', wp_mail( 'a@example.test', 'P', 'x' ) && 'geheim' === $last()['pass'] && $ports['plain'] === $last()['port'] );
$set( array( 'main' => $smtp( 'tls', array(), array( 'enc' => 'none' ) ) ) );
$ok( 'None really means none', wp_mail( 'a@example.test', 'N', 'x' ) && $ports['tls'] === $last()['port'], $events );
$events = array();
$set( array( 'main' => $smtp( 'tls', array(), array( 'enc' => 'tls' ) ) ) );
$ok( 'a wrong certificate stops the mail and is not tried again', ! wp_mail( 'a@example.test', 'TLS', 'x' ) && 'failed' === $rows()[0]['status'], $rows()[0] );
$ok( 'and the hint names the certificate', str_contains( SNN_Mail_Providers::hint( 'smtp', $rows()[0]['error'] ), 'ertifi' ), $rows()[0]['error'] );
$set( array( 'main' => $smtp( 'badlogin' ) ) );
$ok( 'wrong login: failed at once, with the words of the server', ! wp_mail( 'a@example.test', 'L', 'x' ) && 'failed' === $rows()[0]['status'] && str_contains( $rows()[0]['error'], '535' ), $rows()[0] );
$ok( 'hint for a Microsoft server', str_contains( SNN_Mail_Providers::hint( 'smtp', $rows()[0]['error'], array( 'f' => array( 'host' => 'smtp.office365.com' ) ) ), 'Microsoft 365' ) );
$ok( 'hint for Gmail', '' !== SNN_Mail_Providers::hint( 'gmail', $rows()[0]['error'] ) );

/* 5. All ready SMTP settings */

foreach ( SNN_Mail_Providers::all() as $id => $p ) {
	$f = array();
	foreach ( $p['fields'] as $k => $x ) {
		$f[ $k ] = isset( $x['options'] ) ? array_key_last( $x['options'] ) : 'v-' . $k . '.test';
	}
	if ( 'smtp' === $id ) {
		continue;
	}
	$set( array( 'main' => array( 'provider' => $id, 'from_email' => 'info@site.test', 'f' => $f ) ) );
	$m = SNN_Mail::new_mailer();
	$m->setFrom( 'x@site.test', 'X' );
	$m->snn_from = array( 'x@site.test', 'X' );
	SNN_Mail_Send::apply( $m, 'main', SNN_Mail_Settings::connection( 'main' ) );
	$good = 'api' === $p['kind'] ? 'snn' === $m->Mailer : 'smtp' === $m->Mailer && str_contains( $m->Host, '.' ) && $m->SMTPAuth && '' !== $m->Username && 'v-pass.test' === $m->Password && in_array( $m->Port, array( 465, 587, 2525 ), true ) && ( 465 === $m->Port ) === ( 'ssl' === $m->SMTPSecure );
	$ok( "provider {$p['name']}: " . ( 'smtp' === $p['kind'] ? "$m->Host:$m->Port as $m->Username" : 'API' ), $good && $p['guide'] );
}

/* 6. The APIs */

$api  = function ( $id, $f ) use ( $set ) {
	$set( array( 'main' => array( 'provider' => $id, 'from_email' => 'info@site.test', 'f' => $f ) ) );
};
$full = function () use ( $tmp ) {
	return wp_mail( 'Anna Ä <a@example.test>', 'Größe', '<p>Grüße <img src="cid:logo"></p>', array( 'From: Shop <orders@site.test>', 'Content-Type: text/html; charset=UTF-8', 'Cc: c@example.test', 'Bcc: hidden@example.test', 'Reply-To: k@example.test', 'X-Own: 1' ), array( 'Rechnung.txt' => $tmp ), array( 'logo' => $tmp ) );
};
$reply = array( 201, '{"messageId":"1"}' );
$api( 'brevo', array( 'key' => 'xkeysib-123' ) );
$http = array();
$ok( 'Brevo: sent', $full(), $events );
$b = json_decode( $http[0]['body'], true );
$ok( 'Brevo: address and key', 'https://api.brevo.com/v3/smtp/email' === $http[0]['url'] && 'xkeysib-123' === $http[0]['headers']['api-key'], $http[0]['url'] );
$ok( 'Brevo: sender, recipients, reply', array( 'email' => 'info@site.test', 'name' => 'Shop' ) == $b['sender'] && 'Anna Ä' === $b['to'][0]['name'] && 'c@example.test' === $b['cc'][0]['email'] && 'hidden@example.test' === $b['bcc'][0]['email'] && 'k@example.test' === $b['replyTo']['email'], $b );
$ok( 'Brevo: text, header, file', 'Größe' === $b['subject'] && str_contains( $b['htmlContent'], 'Grüße' ) && ! isset( $b['textContent'] ) && '1' === $b['headers']['X-Own'] && 'Rechnung.txt' === $b['attachment'][0]['name'] && 'Inhalt der Datei' === base64_decode( $b['attachment'][0]['content'] ), $b );
$ok( 'Brevo: the picture in the mail points to its file', str_contains( $b['htmlContent'], 'cid:' . $b['attachment'][1]['name'] ), $b['htmlContent'] );
$http = array();
wp_mail( 'a@example.test', 'Plain', "Zeile 1\nZeile 2" );
$b = json_decode( $http[0]['body'], true );
$ok( 'Brevo: plain text stays plain', "Zeile 1\nZeile 2" === $b['textContent'] && ! isset( $b['htmlContent'] ), $b );
$http = array();
wp_mail( 'a@example.test', 'Multi', "--BB\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nreiner Text\r\n--BB\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n<b>f=C3=BCr</b>\r\n--BB--", 'Content-Type: multipart/alternative; boundary="BB"' );
$b = json_decode( $http[0]['body'], true );
$ok( 'Brevo: a mail put together by a plugin is taken apart', 'reiner Text' === ( $b['textContent'] ?? '' ) && '<b>für</b>' === ( $b['htmlContent'] ?? '' ), $b );

$reply = array( 202, '' );
$api( 'sendgrid', array( 'key' => 'SG.x', 'region' => 'eu' ) );
$http = array();
$ok( 'SendGrid: sent', $full(), $events );
$b = json_decode( $http[0]['body'], true );
$ok( 'SendGrid: EU address and key', 'https://api.eu.sendgrid.com/v3/mail/send' === $http[0]['url'] && 'Bearer SG.x' === $http[0]['headers']['authorization'], $http[0]['url'] );
$ok( 'SendGrid: recipients, sender, reply', 'a@example.test' === $b['personalizations'][0]['to'][0]['email'] && 'c@example.test' === $b['personalizations'][0]['cc'][0]['email'] && 'hidden@example.test' === $b['personalizations'][0]['bcc'][0]['email'] && 'info@site.test' === $b['from']['email'] && 'k@example.test' === $b['reply_to_list'][0]['email'], $b );
$ok( 'SendGrid: content, files, picture', 'text/html' === $b['content'][0]['type'] && 'attachment' === $b['attachments'][0]['disposition'] && 'logo' === $b['attachments'][1]['content_id'] && 'inline' === $b['attachments'][1]['disposition'], $b );

$reply = array( 200, '{"id":"1"}' );
$api( 'mailgun', array( 'key' => 'k1', 'domain' => 'https://MG.site.test/', 'region' => 'eu' ) );
$http = array();
$ok( 'Mailgun: sent', $full(), $events );
$b = $http[0]['body'];
$ok( 'Mailgun: address, domain, login', 'https://api.eu.mailgun.net/v3/mg.site.test/messages.mime' === $http[0]['url'] && 'Basic ' . base64_encode( 'api:k1' ) === $http[0]['headers']['authorization'], $http[0]['url'] );
$ok( 'Mailgun: everyone gets it, the hidden one is not named in the mail', 3 === substr_count( $b, 'name="to"' ) && 1 === substr_count( $b, 'hidden@example.test' ) && str_contains( $b, base64_encode( 'Inhalt der Datei' ) ) );

$reply = array( 200, '{"MessageId":"1"}' );
$api( 'ses', array( 'access' => 'AKID', 'secret' => 'S3', 'region' => 'eu-central-1' ) );
$http = array();
$ok( 'Amazon SES: sent', $full(), $events );
$b = json_decode( $http[0]['body'], true );
$ok( 'Amazon SES: address and signature', 'https://email.eu-central-1.amazonaws.com/v2/email/outbound-emails' === $http[0]['url'] && preg_match( '#^AWS4-HMAC-SHA256 Credential=AKID/\d{8}/eu-central-1/ses/aws4_request, SignedHeaders=content-type;host;x-amz-date, Signature=[0-9a-f]{64}$#', $http[0]['headers']['authorization'] ), $http[0]['headers'] );
$mime = base64_decode( $b['Content']['Raw']['Data'] );
$ok( 'Amazon SES: recipients and mail', array( 'a@example.test' ) === $b['Destination']['ToAddresses'] && array( 'hidden@example.test' ) === $b['Destination']['BccAddresses'] && ! str_contains( $mime, 'hidden@' ) && str_contains( $mime, 'Shop <info@site.test>' ), substr( $mime, 0, 400 ) );
$ok( 'the finished mail has the right line ends', ! preg_match( '/(?<!\r)\n/', $mime ) );
$sign = SNN_Mail_Api::sign( 'GET', 'example.amazonaws.com', '/', '', array(), 'AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY', 'us-east-1', 'service', '20150830T123600Z' );
$ok( 'Amazon signature: the example of the AWS test suite (get-vanilla)', str_ends_with( $sign['authorization'], 'Signature=5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31' ), $sign );

$tokens = 0;
$reply  = function ( $url, $args ) use ( &$tokens ) {
	if ( str_contains( $url, 'login.microsoftonline.com' ) ) {
		++$tokens;
		return array( 200, '{"access_token":"T' . $tokens . '","expires_in":3600}' );
	}
	return array( 202, '' );
};
$api( 'microsoft', array( 'tenant' => 'ten-1', 'client' => 'cli-1', 'secret' => 'sec~1' . wp_rand() ) );
$http = array();
$ok( 'Microsoft 365: sent', $full(), $events );
$ok( 'Microsoft 365: signs in as an app', 'https://login.microsoftonline.com/ten-1/oauth2/v2.0/token' === $http[0]['url'] && 'client_credentials' === $http[0]['body']['grant_type'], $http[0] );
$ok( 'Microsoft 365: sends from the mailbox', 'https://graph.microsoft.com/v1.0/users/info%40site.test/sendMail' === $http[1]['url'] && 'Bearer T1' === $http[1]['headers']['authorization'] && 'text/plain' === $http[1]['headers']['content-type'], $http[1]['url'] );
$mime = base64_decode( $http[1]['body'] );
$ok( 'Microsoft 365: hidden recipients are in the mail, for Microsoft to take out', preg_match( '/^Bcc: hidden@example\.test\r\n/', $mime ), substr( $mime, 0, 200 ) );
$ok( 'Microsoft 365: always from the mailbox', str_contains( $mime, 'info@site.test' ) && ! str_contains( $mime, 'orders@' ) );
wp_mail( 'a@example.test', 'Second', 'x' );
$ok( 'Microsoft 365: the token is used again', 1 === $tokens );
$ok( 'Microsoft 365: the token is stored encrypted', ! str_contains( serialize( $GLOBALS['wpdb']->get_col( "SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '%snn_mail_ms_%'" ) ), '"T1"' ) );
$reply = function ( $url, $args ) use ( &$tokens ) {
	if ( str_contains( $url, 'login.' ) ) {
		++$tokens;
		return array( 200, '{"access_token":"T' . $tokens . '","expires_in":3600}' );
	}
	return 'Bearer T1' === $args['headers']['Authorization'] ? array( 401, '{"error":{"code":"InvalidAuthenticationToken","message":"ended"}}' ) : array( 202, '' );
};
$ok( 'Microsoft 365: a token that ended early is replaced at once', wp_mail( 'a@example.test', 'Third', 'x' ) && 2 === $tokens );
$big = str_repeat( 'x', 4 * MB_IN_BYTES );
$ok( 'Microsoft 365: a mail that is too large says so', ! wp_mail( 'a@example.test', 'Big', $big ) && str_contains( $rows()[0]['error'], '3 MB' ), $rows()[0]['error'] );
unset( $big );

/* Answers of the APIs */

SNN_Mail_Alerts::forget();
$api( 'brevo', array( 'key' => 'k' ) );
foreach ( array(
	array( 401, '{"message":"Key not found","code":"unauthorized"}', 'failed', 'Key not found' ),
	array( 400, '{"errors":[{"message":"bad sender"}]}', 'failed', 'bad sender' ),
	array( 403, '{"error":{"code":"ErrorAccessDenied","message":"Access is denied"}}', 'failed', 'ErrorAccessDenied: Access is denied' ),
	array( 429, '{"message":"too many"}', 'waiting', 'too many' ),
	array( 503, '<html>busy</html>', 'waiting', 'busy' ),
	array( 500, '', 'waiting', '500' ),
) as $case ) {
	$reply = array( $case[0], $case[1] );
	SNN_Mail_Send::forget_faults();
	$sent = wp_mail( 'a@example.test', "Answer $case[0]", 'x' );
	$ok( "answer $case[0]: $case[2], with the reason", $case[2] === $rows()[0]['status'] && str_contains( $rows()[0]['error'], $case[3] ) && ( 'waiting' === $case[2] ) === $sent, $rows()[0] );
}
$ok( 'only lost mails raise the alert', 3 === ( get_option( 'snn_mail_alert' )['count'] ?? 0 ), get_option( 'snn_mail_alert' ) );

/* 7. Retry */

SNN_Mail_Log::clear();
SNN_Mail_Alerts::forget();
$reply  = new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
$events = array();
$ok( 'provider not reachable: the mail waits, the form gets no error', wp_mail( 'a@example.test', 'Order 1', 'Text', 'Bcc: hidden@example.test', array( 'Rechnung.txt' => $tmp ) ) && array( 'ok' ) === $events, $events );
$r = $rows()[0];
$ok( 'it is planned in one minute', 'waiting' === $r['status'] && abs( wp_next_scheduled( SNN_Mail_Queue::HOOK, array( (int) $r['id'] ) ) - time() - 60 ) <= 2, $r );
$n = count( $http );
wp_mail( 'a@example.test', 'Order 2', 'x' );
$ok( 'the next visitor does not wait for the provider', count( $http ) === $n && 'waiting' === $rows()[0]['status'] );
unlink( $tmp );
SNN_Mail_Queue::run( (int) $r['id'] );
$x = SNN_Mail_Log::row( $r['id'] );
$ok( 'second try after five minutes', 'waiting' === $x['status'] && 1 === (int) $x['tries'] && abs( strtotime( $x['next_try'] . ' UTC' ) - time() - 300 ) <= 2, array( $x['status'], $x['tries'], $x['next_try'] ) );
$reply = array( 201, '{}' );
$http  = array();
SNN_Mail_Queue::run( (int) $r['id'] );
$x = SNN_Mail_Log::row( $r['id'] );
$b = json_decode( $http[0]['body'] ?? '{}', true );
$ok( 'then it goes out, complete, though the file is gone from the disk', 'sent' === $x['status'] && 'Brevo' === $x['provider'] && 'Inhalt der Datei' === base64_decode( $b['attachment'][0]['content'] ?? '' ) && 'hidden@example.test' === $b['bcc'][0]['email'], array( $x['status'], $x['error'], $b ) );
$ok( 'a sent mail keeps no files', ! isset( $x['data']['files'][0]['content'] ) );
$http = array();
SNN_Mail_Queue::run( (int) $r['id'] );
$ok( 'it is never sent twice', array() === $http );
$reply = array( 503, 'busy' );
$id    = (int) $rows()[0]['id'];
SNN_Mail_Queue::run( $id );
SNN_Mail_Queue::run( $id );
SNN_Mail_Queue::run( $id );
$x = SNN_Mail_Log::row( $id );
$ok( 'after three tries it is failed and the alert is raised', 'failed' === $x['status'] && 3 === (int) $x['tries'] && 1 === get_option( 'snn_mail_alert' )['count'], array( $x['status'], $x['tries'] ) );
$set( array( 'main' => array( 'provider' => 'brevo', 'from_email' => 'info@site.test', 'f' => array() ), 'retry' => false ) );
$events = array();
$ok( 'retry off: the mail fails at once', ! wp_mail( 'a@example.test', 'No retry', 'x' ) && 'failed' === $rows()[0]['status'] );
$set( array( 'main' => $smtp( 'busy' ) ) );
$ok( 'mail server says 451: waits', wp_mail( 'a@example.test', 'Busy', 'x' ) && 'waiting' === $rows()[0]['status'], $rows()[0] );
$set( array( 'main' => $smtp( 'refuse' ) ) );
$ok( 'mail server says 550: failed', ! wp_mail( 'a@example.test', 'Refused', 'x' ) && 'failed' === $rows()[0]['status'], $rows()[0] );
$set( array( 'main' => $smtp( 'off' ) ) );
$t = microtime( true );
$ok( 'mail server is off: waits', wp_mail( 'a@example.test', 'Off', 'x' ) && 'waiting' === $rows()[0]['status'], $rows()[0] );

/* 8. Backup */

$set( array( 'main' => $smtp( 'badlogin' ), 'backup' => $smtp( 'ok', array( 'from_email' => 'backup@site.test' ) ) ) );
$n = count( $mails() );
$ok( 'the backup sends when the first login is wrong', wp_mail( 'a@example.test', 'B', 'x', 'From: Shop <orders@site.test>' ) && count( $mails() ) === $n + 1 && $ports['ok'] === $last()['port'], $rows()[0] );
$ok( 'with its own sender and the name of the mail', 'Shop <backup@site.test>' === $head( $last(), 'From' ), $head( $last(), 'From' ) );
$ok( 'the log names the backup and why', 'sent' === $rows()[0]['status'] && str_contains( $rows()[0]['provider'], 'backup' ) && str_contains( $rows()[0]['error'], '535' ), $rows()[0] );
$set( array( 'main' => array( 'provider' => 'brevo', 'from_email' => 'info@site.test', 'f' => array( 'key' => 'k' ) ), 'backup' => $smtp( 'ok' ) ) );
$reply = array( 500, '' );
$ok( 'from an API to SMTP', wp_mail( 'a@example.test', 'API down', 'Hällo' ) && 'API down' === $head( $last(), 'Subject' ) && 'a@example.test' === $head( $last(), 'To' ), $last() );
$set( array( 'main' => $smtp( 'badlogin' ), 'backup' => array( 'provider' => 'brevo', 'from_email' => 'info@site.test', 'f' => array( 'key' => 'k' ) ) ) );
$reply = array( 201, '{}' );
$http  = array();
$ok( 'from SMTP to an API', wp_mail( 'a@example.test', 'SMTP down', 'Hällo' ) && 'Hällo' === json_decode( $http[0]['body'], true )['textContent'] );
$set( array( 'main' => $smtp( 'partly' ), 'backup' => $smtp( 'ok' ) ) );
$n = count( $mails() );
$ok( 'one of two recipients is refused: nobody gets it twice', ! wp_mail( array( 'good@example.test', 'bad@example.test' ), 'Partly', 'x' ) && count( $mails() ) === $n + 1 && 'failed' === $rows()[0]['status'], $rows()[0] );
$set( array( 'main' => $smtp( 'off' ), 'backup' => $smtp( 'busy' ) ) );
$ok( 'both down: the mail waits', wp_mail( 'a@example.test', 'Both', 'x' ) && 'waiting' === $rows()[0]['status'] && 2 === count( explode( "\n", trim( $rows()[0]['error'] ) ) ), $rows()[0]['error'] );

/* 9. Log */

$set( array( 'main' => $smtp( 'ok' ), 'log' => true, 'keep' => 10 ) );
SNN_Mail_Log::clear();
for ( $i = 1; $i <= 13; $i++ ) {
	wp_mail( "nr$i@example.test", "Nr $i", 'x' );
}
$r = $rows();
$ok( 'only the last ones are kept', 10 === count( $r ) && 'Nr 13' === $r[0]['subject'] && 'Nr 4' === $r[9]['subject'], count( $r ) );
$ok( 'the log shows the real sender', $name . ' <info@site.test>' === $r[0]['sender'], $r[0]['sender'] );
$p = SNN_Mail_Log::page( array( 'find' => 'nr12@' ) );
$ok( 'search by address', 1 === count( $p['rows'] ) && 'Nr 12' === $p['rows'][0]['subject'] );
$p = SNN_Mail_Log::page( array( 'find' => "100%' OR 1=1 --" ) );
$ok( 'search takes any text', 0 === count( $p['rows'] ) );
$body = 'Set your password: ' . wp_login_url() . '?action=rp&key=SECRETKEY123&login=anna';
wp_mail( 'anna@example.test', 'Password Reset', $body );
$ok( 'the mail has the full link', str_contains( quoted_printable_decode( $last()['data'] ), 'SECRETKEY123' ) );
$ok( 'the log does not', ! str_contains( $rows()[0]['data'], 'SECRETKEY123' ) && '1' === $rows()[0]['private'], $rows()[0]['data'] );
$ok( 'so it cannot be sent again', is_wp_error( SNN_Mail_Queue::again( (int) $rows()[0]['id'] ) ) );
wp_mail( 'anna@example.test', 'Order', home_url( '/checkout/order-pay/12/?pay_for_order=true&key=wc_order_abc123' ) . ' ' . home_url( '/?utm_source=x&code=SALE' ) );
$ok( 'links of a shop order and vouchers stay', '0' === $rows()[0]['private'] && str_contains( $rows()[0]['data'], 'wc_order_abc123' ) && str_contains( $rows()[0]['data'], 'SALE' ) );
$set( array( 'main' => $smtp( 'off' ) ) );
wp_mail( 'anna@example.test', 'Password Reset', $body );
$id = (int) $rows()[0]['id'];
$ok( 'a waiting private mail keeps its link, the screen hides it', str_contains( $rows()[0]['data'], 'SECRETKEY123' ) && ! str_contains( wp_json_encode( SNN_Mail_Log::view( $id ) ), 'SECRETKEY123' ) );
$set( array( 'main' => $smtp( 'ok' ) ) );
SNN_Mail_Queue::run( $id );
$ok( 'and goes out with it', str_contains( quoted_printable_decode( $last()['data'] ), 'SECRETKEY123' ) && ! str_contains( SNN_Mail_Log::row( $id )['data']['body'], 'SECRETKEY123' ) );

file_put_contents( $tmp, 'Inhalt' );
wp_mail( 'a@example.test', 'Again', 'Text', array( 'Cc: c@example.test', 'From: Shop <orders@site.test>' ), array( $tmp ) );
$id = (int) $rows()[0]['id'];
$n  = count( $mails() );
$r  = SNN_Mail_Queue::again( $id );
$ok( 'send again: the same mail, a new row', is_array( $r ) && count( $mails() ) === $n + 1 && 2 === count( $last()['to'] ) && 'Shop <info@site.test>' === $head( $last(), 'From' ) && (int) $rows()[0]['id'] > $id, $r );
SNN_Mail_Queue::again( $id, 'other@example.test' );
$ok( 'send to another address: only there', array( 'other@example.test' ) === $last()['to'], $last()['to'] );
unlink( $tmp );
$r = SNN_Mail_Queue::again( $id );
$ok( 'a file that is gone is named', is_array( $r ) && array( basename( $tmp ) ) === $r['missing'], $r );
$ok( 'a wrong other address is refused', is_wp_error( SNN_Mail_Queue::again( $id, 'nope' ) ) );
$ok( 'a mail that is gone from the log', is_wp_error( SNN_Mail_Queue::again( 999999 ) ) );
$set( array( 'main' => $smtp( 'badlogin' ) ) );
wp_mail( 'a@example.test', 'Fix me', 'x' );
$id = (int) $rows()[0]['id'];
$ok( 'try now with the fault still there', is_wp_error( SNN_Mail_Queue::again( $id ) ) && 'failed' === SNN_Mail_Log::row( $id )['status'] );
$set( array( 'main' => $smtp( 'ok' ) ) );
$n = count( $rows() );
$ok( 'try now after the fix: the same row is sent', is_array( SNN_Mail_Queue::again( $id ) ) && 'sent' === SNN_Mail_Log::row( $id )['status'] && count( $rows() ) === $n );

$set( array( 'main' => $smtp( 'ok' ), 'log' => false ) );
SNN_Mail_Log::clear();
wp_mail( 'a@example.test', 'Not listed', 'x' );
$ok( 'log off: nothing is stored', array() === $rows() );
$set( array( 'main' => $smtp( 'off' ) ) );
wp_mail( 'a@example.test', 'Waits', 'x' );
$ok( 'log off: a waiting mail is stored', 1 === count( $rows() ) );
$set( array( 'main' => $smtp( 'ok' ) ) );
SNN_Mail_Queue::run( (int) $rows()[0]['id'] );
$ok( 'log off: and removed when it is sent', array() === $rows() && 'Waits' === $head( $last(), 'Subject' ) );
SNN_Mail_Settings::save( array( 'log' => true, 'keep' => 100, 'days' => 7 ) );
wp_mail( 'a@example.test', 'Old one', 'x' );
$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'UPDATE %i SET created = %s', SNN_Mail_Log::table(), gmdate( 'Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS ) ) );
wp_mail( 'a@example.test', 'New one', 'x' );
$ok( 'mails older than the limit are deleted', 1 === count( $rows() ) && 'New one' === $rows()[0]['subject'] );
SNN_Mail_Settings::save( array( 'days' => 0 ) );

/* 10. Without a provider, and with other plugins */

SNN_Mail_Log::clear();
SNN_Mail_Settings::save( array( 'enabled' => false ) );
add_action( 'phpmailer_init', $sendmail = function ( $m ) {
	$m->Mailer = 'nothing';
} );
$fake = new class( true ) extends SNN_Mailer {
	public $back = true;
	protected function nothingSend() {
		if ( ! $this->back ) {
			throw new PHPMailer\PHPMailer\Exception( 'PHP mail is off' );
		}
		return true;
	}
};
$GLOBALS['phpmailer'] = $fake;
$ok( 'no provider: WordPress sends as before and the log knows it', wp_mail( 'a@example.test', 'PHP', 'x' ) && 'sent' === $rows()[0]['status'] );
$fake->back = false;
$ok( 'and a failure too', ! wp_mail( 'a@example.test', 'PHP', 'x' ) && 'failed' === $rows()[0]['status'] && str_contains( $rows()[0]['error'], 'PHP mail is off' ) );
remove_action( 'phpmailer_init', $sendmail );
$other = new class( true ) extends WP_PHPMailer {
	public $took = 0;
	public function send() {
		++$this->took;
		return true;
	}
};
$GLOBALS['phpmailer'] = $other;
wp_mail( 'a@example.test', 'Foreign', 'Text' );
$ok( 'the mailer of another plugin stays, the mail is logged', 1 === $other->took && 'Foreign' === $rows()[0]['subject'] && 'sent' === $rows()[0]['status'] );
SNN_Mail_Settings::save( array( 'enabled' => true ) );
wp_mail( 'a@example.test', 'Foreign', 'Text' );
$ok( 'it gets our SMTP settings, as before', 2 === $other->took && 'smtp' === $other->Mailer && 2601 === (int) $other->Port );
$GLOBALS['phpmailer'] = null;
add_filter( 'pre_wp_mail', $grab = fn() => true, 99 );
wp_mail( array( 'a@example.test', 'b@example.test' ), 'Taken', 'Text', array( 'From: X <x@site.test>', 'Reply-To: r@example.test' ) );
remove_filter( 'pre_wp_mail', $grab, 99 );
SNN_Mail_Log::close();
$ok( 'a mail another plugin takes: listed without a result', 'Taken' === $rows()[0]['subject'] && 'unknown' === $rows()[0]['status'], $rows()[0] );
$ok( 'and can be sent again', is_array( SNN_Mail_Queue::again( (int) $rows()[0]['id'] ) ) && 2 === count( $last()['to'] ) && 'X <info@site.test>' === $head( $last(), 'From' ) && 'r@example.test' === $head( $last(), 'Reply-To' ), $last() );
$events = array();
wp_mail( 'not an address', 'Nobody', 'x' );
$ok( 'a mail without a valid recipient is a failure in the log', 'Nobody' === $rows()[0]['subject'] && 'failed' === $rows()[0]['status'], $rows()[0] );

/* 11. Key that cannot be read */

$raw                      = get_option( 'snn_mail' );
$raw['main']['f']['pass'] = 'snn1:' . base64_encode( random_bytes( 60 ) );
update_option( 'snn_mail', $raw );
SNN_Mail_Settings::flush();
$ok( 'other salts: noticed, nothing is overwritten', array( 'main' ) === SNN_Mail_Settings::unreadable() && get_option( 'snn_mail' ) === $raw && 'unreadable' === SNN_Mail_Settings::safe()['main']['has']['pass'] );
ob_start();
SNN_Mail_Alerts::notice();
$ok( 'and the dashboard says it', str_contains( (string) ob_get_clean(), 'snn-smtp-settings' ) );
$ok( 'saving without the key is refused', 'saved' !== $bad( array( 'main' => $smtp( 'ok', array(), array( 'pass' => '' ) ) ) ) );
$ok( 'with the key it works again', 'saved' === $bad( array( 'main' => $smtp( 'ok' ) ) ) && array() === SNN_Mail_Settings::unreadable() );

/* 12. Alerts */

SNN_Mail_Alerts::forget();
$http  = array();
$reply = array( 200, 'ok' );
SNN_Mail_Settings::save( array( 'webhook' => 'https://discord.com/api/webhooks/1/x' ) );
SNN_Mail_Alerts::add( 'Refused for anna@example.test: no' );
SNN_Mail_Alerts::add( 'Second' );
$ok( 'webhook: once an hour, Discord form, no address in it', 1 === count( $http ) && str_contains( json_decode( $http[0]['body'], true )['content'], 'Refused for …' ) && ! str_contains( $http[0]['body'], 'anna@' ), $http );
ob_start();
SNN_Mail_Alerts::notice();
$n = ob_get_clean();
$ok( 'notice with the number', str_contains( $n, '2 ' ) && str_contains( $n, 'snn-mail-logs' ), $n );
SNN_Mail_Settings::save( array( 'webhook' => 'https://hooks.slack.com/services/x' ) );
$http = array();
$ok( 'webhook test, Slack form', true === SNN_Mail_Alerts::test() && isset( json_decode( $http[0]['body'], true )['text'] ) );
$reply = array( 404, 'no_service' );
$ok( 'a wrong webhook is told', is_wp_error( SNN_Mail_Alerts::test() ) );
SNN_Mail_Settings::save( array( 'webhook' => '' ) );
SNN_Mail_Alerts::forget();

/* 13. Domain check */

$dns = array();
add_filter( 'snn_mail_dns', function ( $x, $name ) use ( &$dns ) {
	return $dns[ $name ] ?? array();
}, 10, 2 );
$look = function ( $provider, $from, $f = array( 'key' => 'k' ) ) use ( $set ) {
	$set( array( 'main' => array( 'provider' => $provider, 'from_email' => $from, 'f' => $f ) ) );
	return array_column( SNN_Mail_Domain::check()['rows'], null, 1 );
};
$ms = array( 'tenant' => 't', 'client' => 'c', 'secret' => 's' );
$r  = $look( 'microsoft', 'info@firma.de', $ms );
$ok( 'nothing there: SPF and DMARC to do, with the record to add', 'bad' === $r['SPF'][0] && array( 'firma.de', 'v=spf1 include:spf.protection.outlook.com ~all' ) === $r['SPF'][4] && array( '_dmarc.firma.de', 'v=DMARC1; p=none' ) === $r['DMARC'][4] && 'bad' === $r['DMARC'][0] && 'look' === $r['DKIM'][0], $r );
$dns = array( 'firma.de' => array( 'google-site-verification=1', 'v=spf1 include:_spf.kasserver.com ~all' ), '_spf.kasserver.com' => array( 'v=spf1 include:spf.protection.outlook.com -all' ), 'selector1._domainkey.firma.de' => array( 'v=DKIM1; k=rsa; p=MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQ' ), '_dmarc.firma.de' => array( 'v=DMARC1; p=quarantine' ) );
$r   = $look( 'microsoft', 'info@firma.de', $ms );
$ok( 'all good, SPF through another include', 'good' === $r['SPF'][0] && 'good' === $r['DKIM'][0] && 'good' === $r['DMARC'][0], $r );
$r = $look( 'microsoft', 'info@mail.firma.de', $ms );
$ok( 'a subdomain uses the DMARC record of its domain', 'good' === $r['DMARC'][0] );
$dns['firma.de'] = array( 'v=spf1 a -all', 'v=spf1 mx -all' );
$ok( 'two SPF records are a fault', 'bad' === $look( 'brevo', 'info@firma.de' )['SPF'][0] );
$dns['firma.de'] = array( 'v=spf1 -all' );
$ok( 'a record that allows nobody is a fault', 'bad' === $look( 'brevo', 'info@firma.de' )['SPF'][0] && 'bad' === $look( 'strato', 'info@firma.de', array( 'user' => 'u', 'pass' => 'p' ) )['SPF'][0] );
$dns['firma.de'] = array( 'v=spf1 mx -all' );
$ok( 'a record we cannot judge: please check', 'look' === $look( 'strato', 'info@firma.de', array( 'user' => 'u', 'pass' => 'p' ) )['SPF'][0] );
$dns['firma.de'] = array( 'v=spf1 include:a.test -all' );
$dns['a.test']   = array( 'v=spf1 include:firma.de -all' );
$ok( 'includes in a circle end', 'bad' === $look( 'microsoft', 'info@firma.de', $ms )['SPF'][0] );
$dns['firma.de'] = array( 'v=spf1 a mx include:_spf.x.test ~all' );
$ok( 'a record to replace: the new sender goes before the end', 'v=spf1 a mx include:_spf.x.test include:spf.protection.outlook.com ~all' === $look( 'microsoft', 'info@firma.de', $ms )['SPF'][4][1], $look( 'microsoft', 'info@firma.de', $ms )['SPF'] );
$dns['firma.de'] = array( 'v=spf1 redirect=_spf.x.test' );
$ok( 'also before a redirect', 'v=spf1 include:spf.protection.outlook.com redirect=_spf.x.test' === $look( 'microsoft', 'info@firma.de', $ms )['SPF'][4][1] );
$dns = array();
$ok( 'Brevo needs no SPF', 'info' === $look( 'brevo', 'info@firma.de' )['SPF'][0] );
$ok( 'gmail.com through Brevo is a fault', 'bad' === array_values( $look( 'brevo', 'x@gmail.com' ) )[0][0] );
$ok( 'gmail.com through Gmail is fine', 'good' === array_values( $look( 'gmail', 'x@gmail.com', array( 'user' => 'x@gmail.com', 'pass' => 'abcd efgh ijkl mnop' ) ) )[0][0] );
$ok( 'the spaces of a Gmail app password are taken out', 'abcdefghijklmnop' === SNN_Mail_Settings::connection( 'main' )['f']['pass'] );

/* 14. Template */

$set( array( 'main' => $smtp( 'ok' ) ) );
SNN_Mail_Template::save( array( 'enabled' => true, 'text_color' => '#112233', 'link_color' => '"><script>', 'body_content' => '<p>{content}</p><p>{site_name}</p><script>x</script>' ) );
wp_mail( 'a@example.test', 'T', "Hi <b>Anna</b>\n\nSee <https://example.test/?a=1&b=2>" );
$d = quoted_printable_decode( $last()['data'] );
$ok( 'plain mail gets the template and keeps its plain text', str_contains( $d, 'multipart/alternative' ) && str_contains( $d, '#112233' ) && str_contains( $d, 'Hi &lt;b&gt;Anna' ) && str_contains( $d, 'Hi <b>Anna' ) && str_contains( $d, 'href="https://example.test/?a=1&#038;b=2"' ), substr( $d, 0, 3000 ) );
$ok( 'no scripts, wrong colour becomes the standard', ! str_contains( $d, '<script' ) && '#0073aa' === SNN_Mail_Template::get()['link_color'] );
$ok( 'the name of the site is escaped once', ! str_contains( $d, '&amp;amp;' ) );
wp_mail( 'a@example.test', 'T', '<p>One</p><a href="https://x.test">L</a>', 'Content-Type: text/html' );
$d = quoted_printable_decode( $last()['data'] );
$ok( 'HTML without a frame gets it', str_contains( $d, '#112233' ) && str_contains( $d, '<p>One</p>' ) && ! str_contains( $d, '<p><p>' ) );
wp_mail( 'a@example.test', 'T', '<!DOCTYPE html><html><body>Woo</body></html>', 'Content-Type: text/html' );
$ok( 'a mail with its own design is left alone', ! str_contains( quoted_printable_decode( $last()['data'] ), '#112233' ) );
$ok( 'a template without {content} is refused', is_wp_error( SNN_Mail_Template::save( array( 'enabled' => true, 'body_content' => 'x' ) ) ) );
$ok( 'preview', str_contains( SNN_Mail_Template::preview( array( 'text_color' => '#445566' ) ), '#445566' ) );
require_once ABSPATH . 'wp-admin/includes/image.php';
$pic = wp_upload_bits( 'snn-logo-test.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ) );
$pid = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'x', 'post_status' => 'inherit' ), $pic['file'] );
wp_update_attachment_metadata( $pid, wp_generate_attachment_metadata( $pid, $pic['file'] ) );
SNN_Mail_Template::save( array( 'logo' => $pid, 'logo_width' => 9999, 'logo_align' => 'center' ) );
wp_mail( 'a@example.test', 'T', 'x' );
$d = quoted_printable_decode( $last()['data'] );
$ok( 'logo: in the mail, not wider than the mail, centred', str_contains( $d, 'snn-logo-test.png' ) && str_contains( $d, 'width="528"' ) && str_contains( $d, 'text-align:center' ), substr( $d, 0, 2500 ) );
$saved = SNN_Mail_Template::get();
$ok( 'send me this design: with settings that are not saved', true === SNN_Mail_Template::send( array( 'enabled' => false, 'text_color' => '#778899' ) + $saved, 'me@example.test' ) && array( 'me@example.test' ) === $last()['to'] && str_contains( quoted_printable_decode( $last()['data'] ), '#778899' ) && SNN_Mail_Template::get() === $saved );
$ok( 'send me this design: a wrong address and a missing tag are told', is_wp_error( SNN_Mail_Template::send( $saved, 'nope' ) ) && is_wp_error( SNN_Mail_Template::send( array( 'body_content' => 'x' ) + $saved, 'me@example.test' ) ) );
$set( array( 'main' => $smtp( 'badlogin' ) ) );
$ok( 'send me this design: a fault is told', is_wp_error( SNN_Mail_Template::send( $saved, 'me@example.test' ) ) );
$set( array( 'main' => $smtp( 'ok' ) ) );
wp_delete_attachment( $pid, true );
wp_mail( 'a@example.test', 'T', 'x' );
$ok( 'a logo that was deleted leaves no hole', ! str_contains( quoted_printable_decode( $last()['data'] ), '<img' ) );
SNN_Mail_Template::save( array( 'logo' => 999999 ) );
$ok( 'only a picture can be the logo', 0 === SNN_Mail_Template::get()['logo'] );
delete_option( 'snn_mail_customizer_settings' );
wp_mail( 'a@example.test', 'T', 'x' );
$ok( 'off: mails stay as they are', ! str_contains( $last()['data'], 'multipart' ) );

/* Does it work? */

$state = fn() => SNN_Mail_Log::health()[0];
SNN_Mail_Log::clear();
$set( array( 'main' => $smtp( 'ok' ) ) );
$ok( 'status: set up, nothing sent yet', 'info' === $state() );
wp_mail( 'a@example.test', 'S', 'x' );
$ok( 'status: working, with time and provider', 'good' === $state() && str_contains( SNN_Mail_Log::health()[1], 'Other SMTP' ) && str_contains( SNN_Mail_Log::health()[1], 'just now' ), SNN_Mail_Log::health() );
$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'UPDATE %i SET created = %s', SNN_Mail_Log::table(), gmdate( 'Y-m-d H:i:s', time() - 300 ) ) );
$x = SNN_Mail_Log::page( array() )['rows'][0];
$ok( 'time in the log: 5 minutes ago, the full time beside it', '5 minutes ago' === $x['ago'] && str_contains( $x['time'], wp_date( 'Y' ) ), $x );
$set( array( 'main' => $smtp( 'badlogin' ) ) );
wp_mail( 'a@example.test', 'S', 'x' );
$ok( 'status: failed', 'bad' === $state() );
$set( array( 'main' => $smtp( 'off' ) ) );
wp_mail( 'a@example.test', 'S', 'x' );
$ok( 'status: waiting', 'look' === $state() );
SNN_Mail_Settings::save( array( 'enabled' => false ) );
$ok( 'status: switched off', 'info' === $state() );
SNN_Mail_Settings::save( array( 'main' => array( 'provider' => '' ) ) );
$ok( 'status: not set up', 'info' === $state() && str_contains( SNN_Mail_Log::health()[1], 'Not set up' ) );
add_filter( 'pre_wp_mail', $grab = fn() => true, 99 );
wp_mail( 'a@example.test', 'Taken', 'x' );
remove_filter( 'pre_wp_mail', $grab, 99 );
SNN_Mail_Log::close();
$x = SNN_Mail_Log::page( array( 'show' => 'unknown' ) );
$ok( 'filter: result unknown', 1 === $x['counts']['unknown'] && 1 === count( $x['rows'] ) && 'Taken' === $x['rows'][0]['subject'] );
$set( array( 'main' => $smtp( 'ok' ) ) );
foreach ( SNN_Mail_Providers::all() as $id => $p ) {
	if ( empty( $p['needs'] ) ) {
		$ok( "provider $id says what it needs", false );
	}
}

/* 15. Routes */

do_action( 'rest_api_init' );
$call = function ( $path, $body = null ) {
	$r = new WP_REST_Request( null === $body ? 'GET' : 'POST', '/snn/v1/' . $path );
	foreach ( (array) $body as $k => $v ) {
		$r->set_param( $k, $v );
	}
	return rest_do_request( $r );
};
$d = $call( 'mail' );
$ok( 'state for the screen, without the password', 200 === $d->get_status() && ! str_contains( wp_json_encode( $d->get_data() ), 'geheim' ) && ! str_contains( wp_json_encode( $d->get_data() ), 'snn1:' ) );
$d = $call( 'mail', array( 'do' => 'test', 'to' => 'test@example.test' ) )->get_data();
$ok( 'test mail: sent, with every step, without the password', $d['ok'] && count( $d['steps'] ) > 5 && ! str_contains( wp_json_encode( $d ), 'geheim' ) && ! str_contains( wp_json_encode( $d ), base64_encode( 'geheim' ) ), $d );
$set( array( 'main' => $smtp( 'badlogin' ), 'backup' => $smtp( 'ok' ) ) );
SNN_Mail_Alerts::forget();
$d = $call( 'mail', array( 'do' => 'test', 'to' => 'test@example.test' ) )->get_data();
$ok( 'test mail: the fault, a hint, no backup, no alert', ! $d['ok'] && str_contains( $d['error'], '535' ) && '' !== $d['hint'] && false === get_option( 'snn_mail_alert' ), $d );
$d = $call( 'mail', array( 'do' => 'test', 'to' => 'test@example.test', 'slot' => 'backup' ) )->get_data();
$ok( 'test mail through the backup', $d['ok'] );
$set( array( 'main' => array( 'provider' => 'brevo', 'from_email' => 'info@site.test', 'f' => array( 'key' => 'xkeysib-geheim-key-1234567890' ) ) ) );
$reply = array( 401, '{"message":"Key xkeysib-geheim-key-1234567890 not found"}' );
$d     = $call( 'mail', array( 'do' => 'test', 'to' => 'test@example.test' ) )->get_data();
$ok( 'test mail through an API: steps and answer', ! $d['ok'] && str_contains( implode( ' ', $d['steps'] ), 'api.brevo.com' ) && str_contains( $d['error'], '401' ), $d );
$d = $call( 'mail', array( 'do' => 'save', 'settings' => array( 'main' => array( 'provider' => 'brevo', 'from_email' => 'x' ) ) ) );
$ok( 'a wrong save gives a sentence', 400 === $d->get_status() && '' !== $d->get_data()['message'] );
$reply = array( 201, '{}' );
wp_mail( 'a@example.test', 'Route', 'x' );
$d = $call( 'mail-log' )->get_data();
$ok( 'log route', 'Route' === $d['rows'][0]['subject'] && ! isset( $d['rows'][0]['data'] ) );
$id = $d['rows'][0]['id'];
$ok( 'open, delete', 'x' === $call( 'mail-log', array( 'do' => 'view', 'id' => $id ) )->get_data()['body'] && 200 === $call( 'mail-log', array( 'do' => 'delete', 'id' => $id ) )->get_status() && null === SNN_Mail_Log::row( $id ) );
$d = $call( 'mail-log', array( 'do' => 'settings', 'settings' => array( 'keep' => 50, 'enabled' => false ) ) )->get_data();
$ok( 'log settings change only the log', 50 === $d['settings']['keep'] && true === SNN_Mail_Settings::get( 'enabled' ) );
$ok( 'empty the log', 0 === $call( 'mail-log', array( 'do' => 'clear' ) )->get_data()['counts']['all'] );
foreach ( array( 0, 'editor' ) as $who ) {
	$user = 0;
	if ( $who ) {
		$user = wp_insert_user( array( 'user_login' => 'snn-mail-test', 'user_pass' => wp_generate_password(), 'role' => $who ) );
	}
	wp_set_current_user( $user );
	$ok( ( $who ? $who : 'visitor' ) . ': no access to settings and log', in_array( $call( 'mail' )->get_status(), array( 401, 403 ), true ) && in_array( $call( 'mail-log', array( 'do' => 'clear' ) )->get_status(), array( 401, 403 ), true ) );
	if ( $user ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user );
	}
}
