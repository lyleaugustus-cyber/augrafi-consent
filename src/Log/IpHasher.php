<?php
namespace Augrafi\Consent\Log;

defined( 'ABSPATH' ) || exit;

/**
 * One-way, salted IP hashing. Raw IPs are never stored.
 */
class IpHasher {

	public static function hash( string $ip ): string {
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) . 'agc' ), 0, 16 );
	}
}
