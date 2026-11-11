<?php

namespace Smrk\Admin;

use Smrk\Plugin;
use Smrk\Support\Vite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueuje admin CSS/JS jen na obrazovkách SMRK (ne na každém admin page loadu).
 */
class Assets {

	public function __construct( Plugin $plugin ) {
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
	}

	public function maybe_enqueue( string $hook ): void {
		if ( ! isset( $_GET['page'] ) || 0 !== strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'smrk' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		Vite::enqueue( 'resources/js/admin.js', 'smrk-admin' );
	}
}
