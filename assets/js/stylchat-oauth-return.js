( function () {
	var cfg = window.stylchatOauthReturn || {};
	if ( window.opener ) {
		window.opener.postMessage( { type: 'stylchat_auth_success' }, window.location.origin );
		window.close();
	} else if ( cfg.redirect ) {
		window.location.href = cfg.redirect;
	}
} )();
