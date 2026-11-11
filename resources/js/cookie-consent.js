import 'vanilla-cookieconsent/dist/cookieconsent.css';
import * as CookieConsent from 'vanilla-cookieconsent';

// Náš ESM import dá referenci jen tomuhle bundlu — theme/šablony ale volají
// CookieConsent.show()/showPreferences() z vlastního JS a čekají globální
// proměnnou (přesně jak by ji dala self-hosted UMD varianta knihovny).
window.CookieConsent = CookieConsent;

function applyThemeMode( mode ) {
	var root = document.documentElement;

	if ( 'dark' === mode ) {
		root.classList.add( 'cc--darkmode' );
		return;
	}

	if ( 'auto' === mode ) {
		var mq = window.matchMedia( '(prefers-color-scheme: dark)' );
		var sync = function () {
			root.classList.toggle( 'cc--darkmode', mq.matches );
		};

		sync();
		mq.addEventListener( 'change', sync );
	}

	// 'light' (nebo cokoliv neznámého): žádná třída navíc, výchozí vzhled knihovny.
}

var config = window.smrkCookieConsent;

if ( config ) {
	applyThemeMode( config.theme && config.theme.mode );

	CookieConsent.run( {
		cookie: config.cookie,
		categories: config.categories,
		language: config.language,
		guiOptions: config.guiOptions,
	} );
}
