import '../scss/duplicate-editor.scss';

( function ( wp ) {
	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.components || ! window.smrkDuplicate ) {
		return;
	}

	var el = wp.element.createElement;
	var registerPlugin = wp.plugins.registerPlugin;
	var Button = wp.components.Button;

	// PluginPostStatusInfo žije v @wordpress/editor (novější WP) i @wordpress/edit-post
	// (starší/kompatibilní alias) — bereme cokoliv je dostupné.
	var PluginPostStatusInfo =
		( wp.editor && wp.editor.PluginPostStatusInfo ) ||
		( wp.editPost && wp.editPost.PluginPostStatusInfo );

	if ( ! PluginPostStatusInfo ) {
		return;
	}

	var config = window.smrkDuplicate;

	function DuplicateButton() {
		return el(
			PluginPostStatusInfo,
			{ className: 'smrk-duplicate-status-info' },
			el(
				Button,
				{
					variant: 'secondary',
					href: config.url,
					className: 'smrk-duplicate-button',
				},
				config.label
			)
		);
	}

	registerPlugin( 'smrk-duplicate', { render: DuplicateButton } );
} )( window.wp );
