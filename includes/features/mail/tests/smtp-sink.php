<?php
/**
 * A mail server for tests: takes mails and writes them to a file, one JSON line each. php smtp-sink.php PORT FILE MODE
 * MODE: ok, nologin (offers no login), plain (login by PLAIN only), tls (certificate of another name), badlogin,
 * busy (451 for every recipient), refuse (550 for every recipient), partly (550 for addresses with "bad").
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
list( , $port, $file, $mode ) = $argv;
$context = stream_context_create();
if ( 'tls' === $mode ) {
	$key  = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
	$cert = openssl_csr_sign( openssl_csr_new( array( 'commonName' => 'wrong.example' ), $key ), null, $key, 1 );
	openssl_x509_export( $cert, $a );
	openssl_pkey_export( $key, $b );
	$pem = tempnam( sys_get_temp_dir(), 'snn' );
	file_put_contents( $pem, $a . $b );
	stream_context_set_option( $context, 'ssl', 'local_cert', $pem );
}
$server = stream_socket_server( "tcp://127.0.0.1:$port", $no, $text, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context );
if ( ! $server ) {
	exit( 1 );
}
while ( true ) {
	$c = @stream_socket_accept( $server, 600 );
	if ( ! $c ) {
		exit;
	}
	stream_set_timeout( $c, 5 );
	$say  = static fn( $line ) => @fwrite( $c, $line . "\r\n" );
	$mail = array( 'port' => (int) $port, 'to' => array(), 'from' => '', 'user' => null, 'pass' => null );
	$say( '220-Welcome' );
	$say( '220 test server' );
	while ( false !== ( $line = fgets( $c ) ) ) {
		$line = rtrim( $line );
		$cmd  = strtoupper( strtok( $line, ' ' ) );
		if ( 'EHLO' === $cmd || 'HELO' === $cmd ) {
			$say( '250-test' );
			if ( 'tls' === $mode ) {
				$say( '250-STARTTLS' );
			}
			if ( 'nologin' !== $mode ) {
				$say( 'plain' === $mode ? '250-AUTH PLAIN' : '250-AUTH LOGIN PLAIN' );
			}
			$say( '250 8BITMIME' );
		} elseif ( 'STARTTLS' === $cmd ) {
			$say( '220 go' );
			if ( ! @stream_socket_enable_crypto( $c, true, STREAM_CRYPTO_METHOD_TLS_SERVER ) ) {
				break;
			}
		} elseif ( 'AUTH' === $cmd ) {
			if ( 'badlogin' === $mode ) {
				$say( '535 5.7.8 Wrong user name or password' );
			} elseif ( 'nologin' === $mode ) {
				$say( '503 no login here' );
			} elseif ( str_starts_with( $line, 'AUTH LOGIN' ) && 'plain' !== $mode ) {
				$say( '334 VXNlcm5hbWU6' );
				$mail['user'] = base64_decode( fgets( $c ) );
				$say( '334 UGFzc3dvcmQ6' );
				$mail['pass'] = base64_decode( fgets( $c ) );
				$say( '235 ok' );
			} elseif ( str_starts_with( $line, 'AUTH PLAIN' ) ) {
				$text = substr( $line, 11 );
				if ( '' === $text ) {
					$say( '334 ' );
					$text = fgets( $c );
				}
				list( , $mail['user'], $mail['pass'] ) = explode( "\0", base64_decode( $text ) );
				$say( '235 ok' );
			} else {
				$say( '504 unknown login' );
			}
		} elseif ( 'MAIL' === $cmd ) {
			$mail['from'] = $line;
			$say( '250 ok' );
		} elseif ( 'RCPT' === $cmd ) {
			if ( 'busy' === $mode ) {
				$say( '451 4.7.1 Try again later' );
			} elseif ( 'refuse' === $mode || ( 'partly' === $mode && str_contains( $line, 'bad' ) ) ) {
				$say( '550 5.1.1 No such user' );
			} else {
				$mail['to'][] = preg_replace( '/^.*<|>.*$/', '', $line );
				$say( '250 ok' );
			}
		} elseif ( 'DATA' === $cmd ) {
			$say( '354 go' );
			$mail['data'] = '';
			while ( false !== ( $line = fgets( $c ) ) && '.' !== rtrim( $line, "\r\n" ) ) {
				$mail['data'] .= str_starts_with( $line, '..' ) ? substr( $line, 1 ) : $line;
			}
			file_put_contents( $file, json_encode( $mail, JSON_INVALID_UTF8_SUBSTITUTE ) . "\n", FILE_APPEND );
			$say( '250 taken' );
		} elseif ( 'QUIT' === $cmd ) {
			$say( '221 bye' );
			break;
		} else {
			$say( '250 ok' );
		}
	}
	@fclose( $c );
}
