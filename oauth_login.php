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

// Facebook takes plain http only for localhost (see oauth_redirect_uri()), so on the testing server a login
// started on 127.0.0.1 starts again on localhost: the session it needs is there, and the person stays there.
if ($provider == 'facebook' && is_testing_server() && isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] == '127.0.0.1')
{
	$query = 'provider=facebook';
	if (isset($_REQUEST['ret']))
	{
		$query .= '&ret=' . urlencode($_REQUEST['ret']);
	}
	header('location: ' . str_replace('//127.0.0.1/', '//localhost/', get_server_url()) . '/oauth_login.php?' . $query);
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
