<?php

// Sends the browser to Google or Facebook to log in. They send it back to oauth_callback.php.

require_once 'include/oauth.php';

initiate_session();

$provider = isset($_REQUEST['provider']) ? $_REQUEST['provider'] : '';
if (!in_array($provider, oauth_providers(), true))
{
	header('location: index.php');
	exit;
}

$request = new stdClass();
$request->provider = $provider;
$request->state = bin2hex(random_bytes(16));
$request->verifier = oauth_base64url(random_bytes(32));
$request->ret = oauth_safe_return(isset($_REQUEST['ret']) ? $_REQUEST['ret'] : '');
$request->time = time();
$_SESSION['oauth_request'] = $request;

header('location: ' . oauth_auth_url($provider, $request->state, $request->verifier));

?>
