<?php

// Logging in with a Google or a Facebook account (OAuth 2.0, authorization code flow).
//
// oauth_login.php sends the browser to the provider, the provider sends it back to oauth_callback.php
// with a code, and the code is exchanged here for the person's email. The account is found by that
// email - see oauth_callback.php and form/oauth_account.php. Nothing from the provider is stored: the email is the only link
// between their account and ours, and it is asked for anew on every login.
//
// The keys are in include/api_keys.php: GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET from the Google
// Cloud Console, FACEBOOK_APP_ID and FACEBOOK_APP_SECRET from Meta for Developers. A provider
// without its keys is not offered at all, so a server without them works as before.

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/api_keys.php';

define('OAUTH_GOOGLE', 'google');
define('OAUTH_FACEBOOK', 'facebook');

// How long the person has to finish logging in after the provider has told us who they are:
// choose an account or fill in the name and city of a new one.
define('OAUTH_IDENTITY_LIFETIME', 30 * 60);

function oauth_providers()
{
	$providers = array();
	if (defined('GOOGLE_CLIENT_ID') && GOOGLE_CLIENT_ID != '' && defined('GOOGLE_CLIENT_SECRET') && GOOGLE_CLIENT_SECRET != '')
	{
		$providers[] = OAUTH_GOOGLE;
	}
	if (defined('FACEBOOK_APP_ID') && FACEBOOK_APP_ID != '' && defined('FACEBOOK_APP_SECRET') && FACEBOOK_APP_SECRET != '')
	{
		$providers[] = OAUTH_FACEBOOK;
	}
	return $providers;
}

function oauth_provider_name($provider)
{
	switch ($provider)
	{
		case OAUTH_GOOGLE:
			return 'Google';
		case OAUTH_FACEBOOK:
			return 'Facebook';
	}
	return $provider;
}

// The logo of the provider for its button, as the providers' brand guidelines draw it.
function oauth_provider_icon($provider)
{
	switch ($provider)
	{
		case OAUTH_GOOGLE:
			return '<svg class="oauth-ic" viewBox="0 0 48 48" aria-hidden="true">' .
				'<path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>' .
				'<path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>' .
				'<path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>' .
				'<path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>' .
				'</svg>';
		case OAUTH_FACEBOOK:
			return '<svg class="oauth-ic" viewBox="0 0 24 24" aria-hidden="true">' .
				'<path fill="#1877F2" d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/>' .
				'</svg>';
	}
	return '';
}

// The address the provider returns the browser to. It has to be registered with the provider
// exactly as it is here - for the production site and for a testing one.
//
// The site answers both on www.mafiaratings.com and on mafiaratings.com, and some browsers keep
// going to the one without www whatever they are sent to. The browser has a separate cookie for
// each, so the request kept in the session is found on the way back only on the host the login
// started from: the provider returns to that host. Both addresses are registered with it.
function oauth_redirect_uri()
{
	$url = get_server_url();
	if (is_testing_server())
	{
		// Facebook takes plain http only for localhost, and 127.0.0.1 is not that to it. Coming back to the
		// host the login started on keeps the session cookie too, so a site opened as localhost works with both.
		if (isset($_SERVER['HTTP_HOST']) && strtolower($_SERVER['HTTP_HOST']) == 'localhost')
		{
			$url = str_replace('//127.0.0.1/', '//localhost/', $url);
		}
	}
	else if (isset($_SERVER['HTTP_HOST']))
	{
		$site_host = parse_url($url, PHP_URL_HOST);
		$host = strtolower($_SERVER['HTTP_HOST']);
		if ($host != $site_host && 'www.' . $host == $site_host)
		{
			$url = 'https://' . $host;
		}
	}
	return $url . '/oauth_callback.php';
}

// Where to go after logging in: a page of this site only, never an address somebody put in a link.
function oauth_safe_return($url)
{
	if (!is_string($url) || $url == '' || strlen($url) > 2000)
	{
		return 'index.php';
	}
	if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) || substr($url, 0, 2) == '//' || substr($url, 0, 1) == '/' || strpos($url, '\\') !== false)
	{
		return 'index.php';
	}
	return $url;
}

function oauth_base64url($data)
{
	return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

// The address of the provider's login page.
// $state goes there and back and proves that the answer is for the request made from this session.
// $verifier is the PKCE secret: Google gets only its hash now, and the secret itself with the code.
function oauth_auth_url($provider, $state, $verifier)
{
	switch ($provider)
	{
		case OAUTH_GOOGLE:
			return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(array(
				'client_id' => GOOGLE_CLIENT_ID,
				'redirect_uri' => oauth_redirect_uri(),
				'response_type' => 'code',
				'scope' => 'openid email profile',
				'state' => $state,
				'code_challenge' => oauth_base64url(hash('sha256', $verifier, true)),
				'code_challenge_method' => 'S256',
				'prompt' => 'select_account'));

		case OAUTH_FACEBOOK:
			// Unversioned: Facebook uses the version the app is set to, so the address does not go
			// out of date when a version of the Graph API is retired.
			return 'https://www.facebook.com/dialog/oauth?' . http_build_query(array(
				'client_id' => FACEBOOK_APP_ID,
				'redirect_uri' => oauth_redirect_uri(),
				'response_type' => 'code',
				'scope' => 'email,public_profile',
				'state' => $state));
	}
	throw new Exc(get_label('Unknown [0]', get_label('login provider')));
}

function oauth_http($url, $post = NULL)
{
	$options = array(
		'timeout' => 15,
		'ignore_errors' => true, // the error the provider answers with is more useful than "failed to open stream"
		'header' => "Accept: application/json\r\n");
	if (!is_null($post))
	{
		$options['method'] = 'POST';
		$options['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
		$options['content'] = http_build_query($post);
	}
	$text = @file_get_contents($url, false, stream_context_create(array('http' => $options)));
	if ($text === false)
	{
		throw new Exc(get_label('[0] is not answering. Please try again later.', parse_url($url, PHP_URL_HOST)));
	}
	$result = json_decode($text);
	if (!is_object($result))
	{
		throw new Exc(get_label('[0] answered with something we do not understand.', parse_url($url, PHP_URL_HOST)), $text);
	}
	if (isset($result->error))
	{
		$details = is_string($result->error) ? $result->error : json_encode($result->error);
		if (isset($result->error_description))
		{
			$details .= ': ' . $result->error_description;
		}
		throw new Exc(get_label('Login attempt failed'), $details);
	}
	return $result;
}

// Exchanges the code for who the person is. Returns an object with email (in lower case) and name.
// Throws when the provider does not vouch for an email: then there is nothing to find the account by.
function oauth_identity($provider, $code, $verifier)
{
	$identity = new stdClass();
	$identity->provider = $provider;
	switch ($provider)
	{
		case OAUTH_GOOGLE:
			$token = oauth_http('https://oauth2.googleapis.com/token', array(
				'code' => $code,
				'client_id' => GOOGLE_CLIENT_ID,
				'client_secret' => GOOGLE_CLIENT_SECRET,
				'redirect_uri' => oauth_redirect_uri(),
				'grant_type' => 'authorization_code',
				'code_verifier' => $verifier));
			if (!isset($token->id_token))
			{
				throw new Exc(get_label('Login attempt failed'), 'no id_token');
			}
			// The token came straight from Google over https, in answer to our own secret, so its
			// signature does not have to be checked; its fields still are.
			$parts = explode('.', $token->id_token);
			$claims = count($parts) == 3 ? json_decode(base64_decode(strtr($parts[1], '-_', '+/'))) : NULL;
			if (!is_object($claims) ||
				!isset($claims->aud) || $claims->aud != GOOGLE_CLIENT_ID ||
				!isset($claims->iss) || ($claims->iss != 'https://accounts.google.com' && $claims->iss != 'accounts.google.com') ||
				!isset($claims->exp) || $claims->exp < time())
			{
				throw new Exc(get_label('Login attempt failed'), 'invalid id_token');
			}
			if (!isset($claims->email) || !isset($claims->email_verified) || ($claims->email_verified !== true && $claims->email_verified !== 'true'))
			{
				throw new Exc(get_label('Your [0] account has no confirmed email, so we cannot tell which account on our site is yours.', 'Google'));
			}
			$identity->email = $claims->email;
			$identity->name = isset($claims->name) ? $claims->name : '';
			break;

		case OAUTH_FACEBOOK:
			$token = oauth_http('https://graph.facebook.com/oauth/access_token?' . http_build_query(array(
				'client_id' => FACEBOOK_APP_ID,
				'client_secret' => FACEBOOK_APP_SECRET,
				'redirect_uri' => oauth_redirect_uri(),
				'code' => $code)));
			if (!isset($token->access_token))
			{
				throw new Exc(get_label('Login attempt failed'), 'no access_token');
			}
			$me = oauth_http('https://graph.facebook.com/me?' . http_build_query(array(
				'fields' => 'id,name,email',
				'access_token' => $token->access_token,
				'appsecret_proof' => hash_hmac('sha256', $token->access_token, FACEBOOK_APP_SECRET))));
			// Facebook gives only a confirmed email, and none at all when the person signed up with a
			// phone number or did not let us see it.
			if (!isset($me->email) || $me->email == '')
			{
				throw new Exc(get_label('Your [0] account has no confirmed email, so we cannot tell which account on our site is yours.', 'Facebook'));
			}
			$identity->email = $me->email;
			$identity->name = isset($me->name) ? $me->name : '';
			break;

		default:
			throw new Exc(get_label('Unknown [0]', get_label('login provider')));
	}

	$identity->email = strtolower(trim($identity->email));
	$identity->name = trim($identity->name);
	$identity->time = time();
	return $identity;
}

// Who the provider said the person is, while they are choosing an account or creating one.
function oauth_get_identity()
{
	if (!isset($_SESSION['oauth_identity']))
	{
		return NULL;
	}
	$identity = $_SESSION['oauth_identity'];
	if (!is_object($identity) || $identity->time + OAUTH_IDENTITY_LIFETIME < time())
	{
		unset($_SESSION['oauth_identity']);
		return NULL;
	}
	return $identity;
}

// The accounts the person may log in to: all those with their email.
function oauth_account_count($email)
{
	list ($count) = Db::record(get_label('user'), 'SELECT count(*) FROM users WHERE email = ?', $email);
	return (int)$count;
}

// The page being shown, as an address relative to the site, to come back to after logging in.
function oauth_current_page()
{
	$uri = get_page_url();
	$q = strpos($uri, '?');
	$path = ($q === false) ? $uri : substr($uri, 0, $q);
	// The site opened by its folder (https://www.mafiaratings.com/) is index.php: basename() would give
	// the name of the folder itself - "mafiaratings" on a testing server.
	$page = (substr($path, -1) == '/') ? 'index.php' : basename($path);
	if (substr($page, -4) != '.php' || strpos($page, 'oauth_') === 0)
	{
		return 'index.php';
	}
	return $page . (($q === false) ? '' : substr($uri, $q));
}

// The buttons for the login panel of the header and for the login dialog. Empty when no provider has its keys.
function oauth_buttons_html()
{
	$html = '';
	$ret = urlencode(oauth_current_page());
	foreach (oauth_providers() as $provider)
	{
		$html .= '<a class="oauth-btn oauth-' . $provider . '" href="oauth_login.php?provider=' . $provider . '&ret=' . $ret . '">' .
			oauth_provider_icon($provider) . '<span>' . get_label('Log in with [0]', oauth_provider_name($provider)) . '</span></a>';
	}
	return $html;
}

?>
