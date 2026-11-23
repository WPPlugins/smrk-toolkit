import qrcode from 'qrcode-generator';
import '../scss/two-factor-profile.scss';

// QR kód pro spárování 2FA se kreslí lokálně v prohlížeči z otpauth:// adresy
// (klíč tak neodchází žádné cizí službě). Bez DOMContentLoaded — enqueue je ve footeru.
initQr();
initConfirm();

function initQr() {
	document.querySelectorAll( '[data-smrk-2fa-qr]' ).forEach( function ( box ) {
		var qr = qrcode( 0, 'M' );

		qr.addData( box.getAttribute( 'data-smrk-2fa-qr' ) );
		qr.make();

		box.innerHTML = qr.createSvgTag( { cellSize: 4, margin: 16, scalable: true } );
	} );
}

function initConfirm() {
	document.querySelectorAll( '[data-smrk-2fa-confirm]' ).forEach( function ( checkbox ) {
		checkbox.addEventListener( 'change', function () {
			if ( checkbox.checked && ! window.confirm( checkbox.getAttribute( 'data-smrk-2fa-confirm' ) ) ) {
				checkbox.checked = false;
			}
		} );
	} );
}
